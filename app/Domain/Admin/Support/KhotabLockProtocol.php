<?php

namespace App\Domain\Admin\Support;

use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Phase 1 of the Material Family design (docs/reports/khotab-material-family-design.md §8, owner decisions D9, D17,
 * D19 — 2026-11-28): the one lock acquisition order every Khotab administration write on `main` follows, so two
 * operations can never wait on each other in a cycle.
 *
 * Canonical order — an operation takes the subset it needs, each level at most once, ids ascending within a level:
 *
 *   L0 existing mirror rows → L1 existing material rows → L2 series → L3 groups → L4 authors
 *   → L5 Material Family (member rows by `khotab_id`, then their family rows by id — {@see familyMembers()})
 *   (L6 location-count rows: written only after their owner row is locked, never locked through this class)
 *
 * Read view: InnoDB REPEATABLE READ (production MariaDB 10.11.19, local MySQL 5.7) creates a transaction's snapshot at
 * its first NON-locking read. Every lock is taken here, through locking reads, before the caller's first plain read,
 * so the caller's checks (duplicate links, location counts) see every transaction that committed before the locks
 * were granted. Callers must not run a plain read on `main` before their last call to this class.
 *
 * A call out of order is a programming error and throws immediately — a wrong order must fail in tests, not deadlock
 * in production. Rows that do not exist are simply absent from the result (no row lock on them).
 *
 * **Set-based targets (Phase 1B, D20).** An operation on «every material of this group / series / author» cannot lock
 * its targets by a locking range read: `nuke_islamic_khotab`, `_series` and `_groups` have no index on `group_id` /
 * `ser_id` / `author_id` (except the author listing index), so such a read — and the old `UPDATE … WHERE group_id = ?`
 * — locks every scanned row of the table, and its gap locks block every concurrent insert. Instead
 * ({@see withStableTargets()}):
 *   1. discover the candidate ids with a plain read OUTSIDE the transaction (no lock, no snapshot kept);
 *   2. in the transaction, lock them by primary key in the canonical order (record locks only), then the container;
 *   3. re-read the real target set (the first plain read, after every lock) and require it to be covered by the locked
 *      set — every protocol writer that adds a material to a group / series / author holds that container's lock, so
 *      while we hold it the set cannot change; anything that changed before is seen by this read;
 *   4. if not covered (a material joined meanwhile), roll back and start again from 1 (bounded: {@see ROUNDS}).
 * Writes then address the verified rows by primary key. Writers outside this protocol (OLD AdminCP, external SQL) are
 * not covered.
 */
final class KhotabLockProtocol
{
    /** Attempts of a whole Khotab administration transaction on a deadlock / lock wait / snapshot conflict (D17). */
    public const ATTEMPTS = 3;

    public const MIRRORS = 0;

    public const ITEMS = 1;

    public const SERIES = 2;

    public const GROUPS = 3;

    public const AUTHORS = 4;

    /** Material Family (Phase 3, design §8.1 rules 1 and 6): member rows, then family rows — point locks only. */
    public const FAMILIES = 5;

    /** Discovery rounds of a set-based operation before it gives up (each round = one complete transaction). */
    public const ROUNDS = 3;

    /**
     * Ids per statement that addresses materials by primary key (locks and writes). Kept well below MariaDB's
     * `in_predicate_conversion_threshold` (1000 by default): from 1000 values on, MariaDB turns the IN list into a
     * materialized table joined on the primary key, so rows are no longer locked in ascending id order (EXPLAIN on
     * 10.11.19, Phase 1B report §19.4). Below it both engines use an ascending PRIMARY range.
     */
    public const CHUNK = 500;

    /**
     * Up to this many ids a level is locked with one single-value statement per id (ascending) — always a constant
     * primary-key lookup. A multi-value IN on a small table (MySQL 5.7, a few hundred rows: groups 328, authors 736
     * locally) can be planned as a full index scan, which under REPEATABLE READ locks every row it reads (Phase 1B
     * report §19.4). Longer lists (materials of a group / series) use ascending IN chunks of CHUNK ids, a PRIMARY range
     * on the large material table.
     */
    private const POINT_LOCKS = 50;

    private const TABLES = [
        self::MIRRORS => 'nuke_islamic_mirror',
        self::ITEMS => 'nuke_islamic_khotab',
        self::SERIES => 'nuke_islamic_series',
        self::GROUPS => 'nuke_islamic_groups',
        self::AUTHORS => 'nuke_islamic_authors',
        self::FAMILIES => 'khotab_material_family_members',
    ];

    private const NAMES = [
        self::MIRRORS => 'mirrors',
        self::ITEMS => 'materials',
        self::SERIES => 'series',
        self::GROUPS => 'groups',
        self::AUTHORS => 'authors',
        self::FAMILIES => 'families',
    ];

    private int $level = -1;

    private function __construct(private readonly ConnectionInterface $main) {}

    /** Starts the lock sequence of the current `main` transaction. */
    public static function begin(): self
    {
        $main = DB::connection('main');
        if ($main->transactionLevel() < 1) {
            throw new LogicException('KhotabLockProtocol: locks must be taken inside a transaction on `main`.');
        }

        return new self($main);
    }

    /**
     * @param  iterable<int|string|null>  $ids
     * @param  list<string>  $columns
     * @return array<int, object> locked rows by id
     */
    public function items(iterable $ids, array $columns = ['id']): array
    {
        return $this->lock(self::ITEMS, $ids, $columns);
    }

    /**
     * @param  iterable<int|string|null>  $ids
     * @param  list<string>  $columns
     * @return array<int, object>
     */
    public function series(iterable $ids, array $columns = ['id']): array
    {
        return $this->lock(self::SERIES, $ids, $columns);
    }

    /**
     * @param  iterable<int|string|null>  $ids
     * @param  list<string>  $columns
     * @return array<int, object>
     */
    public function groups(iterable $ids, array $columns = ['id']): array
    {
        return $this->lock(self::GROUPS, $ids, $columns);
    }

    /**
     * @param  iterable<int|string|null>  $ids
     * @param  list<string>  $columns
     * @return array<int, object>
     */
    public function authors(iterable $ids, array $columns = ['id']): array
    {
        return $this->lock(self::AUTHORS, $ids, $columns);
    }

    /**
     * L5 — the Material Family rows of the given materials (design §8.1 rule 6): first each material's member row by
     * `khotab_id` (one unique-equality statement per id, ascending — a record lock on the existing row, no gap), then
     * the family rows of the members found, by primary key, ascending. A `family_id` range is never locked (next-key
     * locks up to the supremum would block a concurrent creation's new family, finding A16). While a family row is
     * held, its member set cannot change: every Laravel writer of a family's members holds that row (creation by
     * inserting it). The complete member set is then read as a consistent read, after this call.
     *
     * Pass only materials whose membership was discovered (outside the transaction): a unique-equality locking read
     * that finds no row takes a gap lock under REPEATABLE READ.
     *
     * @param  iterable<int|string|null>  $khotabIds
     * @return array{0: array<int, object>, 1: array<int, object>} [member rows by khotab_id, family rows by id]
     */
    public function familyMembers(iterable $khotabIds): array
    {
        $this->enter(self::FAMILIES);

        $members = [];
        foreach (self::ids($khotabIds) as $khotabId) {
            $row = $this->main->table('khotab_material_family_members')->where('khotab_id', $khotabId)->lockForUpdate()
                ->first(['id', 'family_id', 'khotab_id', 'position', 'material_time', 'author_id_at_creation']);
            if ($row !== null) {
                $members[$khotabId] = $row;
            }
        }

        $families = [];
        foreach (self::ids(array_map(fn ($m) => $m->family_id, $members)) as $familyId) {
            $row = $this->main->table('khotab_material_families')->where('id', $familyId)->lockForUpdate()
                ->first(['id', 'primary_khotab_id', 'created_by_admin_id', 'created_at']);
            if ($row !== null) {
                $families[$familyId] = $row;
            }
        }

        return [$members, $families];
    }

    /**
     * A level whose lock needs its own query (an Eloquent model to save afterwards, e.g. the mirror row).
     *
     * @template T
     *
     * @param  Closure(): T  $lock  must run a locking read on that level's table
     * @return T
     */
    public function acquire(int $level, Closure $lock): mixed
    {
        $this->enter($level);

        return $lock();
    }

    /**
     * Runs a set-based operation (see the class docblock): $discover reads the candidate targets outside any
     * transaction; $attempt receives them inside a fresh `main` transaction (retried on deadlocks, D17), locks them
     * through the protocol and calls {@see assertCovered()}. A changed target set restarts the round.
     *
     * @template T
     *
     * @param  Closure(): array<string, mixed>  $discover
     * @param  Closure(array<string, mixed>): T  $attempt
     * @return T
     */
    public static function withStableTargets(Closure $discover, Closure $attempt): mixed
    {
        $main = DB::connection('main');
        if ($main->transactionLevel() > 0) {
            throw new LogicException('KhotabLockProtocol: a set-based operation must not run inside an open transaction on `main`.');
        }

        for ($round = 1; ; $round++) {
            $targets = $discover();
            try {
                return $main->transaction(fn () => $attempt($targets), self::ATTEMPTS);
            } catch (KhotabTargetsChanged $changed) {
                if ($round >= self::ROUNDS) {
                    throw new HttpException(409, 'تعذّر إكمال العملية لأن المواد المعنية تتغيّر بتعديلات متزامنة — لم يُحفظ أي تغيير، أعد المحاولة بعد قليل.', $changed);
                }
            }
        }
    }

    /**
     * Ascending id batches for statements that address rows by primary key (locks and writes): one id per statement
     * up to POINT_LOCKS ids, else CHUNK ids per statement — the same plan-independent rule as the locks.
     *
     * @param  iterable<int|string|null>  $ids
     * @return list<list<int>>
     */
    public static function batches(iterable $ids): array
    {
        $ids = self::ids($ids);

        return $ids === [] ? [] : array_chunk($ids, count($ids) <= self::POINT_LOCKS ? 1 : self::CHUNK);
    }

    /**
     * The verified target set must be covered by what was locked, else the round is restarted (nothing written yet).
     *
     * @param  iterable<int|string>  $actual  the targets read after every lock
     * @param  iterable<int|string>  $locked
     */
    public static function assertCovered(iterable $actual, iterable $locked): void
    {
        $have = array_flip(self::ids($locked));
        foreach (self::ids($actual) as $id) {
            if (! isset($have[$id])) {
                throw new KhotabTargetsChanged;
            }
        }
    }

    /**
     * @param  iterable<int|string|null>  $ids
     * @param  list<string>  $columns
     * @return array<int, object>
     */
    private function lock(int $level, iterable $ids, array $columns): array
    {
        $this->enter($level);

        $ids = self::ids($ids);
        if ($ids === []) {
            return [];
        }
        if (! in_array('*', $columns, true) && ! in_array('id', $columns, true)) {
            $columns[] = 'id';
        }

        // Ascending primary key, in bounded statements: InnoDB locks the rows in this order (record locks only).
        $rows = [];
        foreach (self::batches($ids) as $chunk) {
            foreach ($this->main->table(self::TABLES[$level])->whereIn('id', $chunk)->orderBy('id')->lockForUpdate()->get($columns) as $row) {
                $rows[(int) $row->id] = $row;
            }
        }

        return $rows;
    }

    private function enter(int $level): void
    {
        if (! isset(self::TABLES[$level])) {
            throw new LogicException("KhotabLockProtocol: unknown lock level {$level}.");
        }
        if ($level <= $this->level) {
            throw new LogicException(sprintf(
                'KhotabLockProtocol: %s cannot be locked after %s (canonical order: mirrors → materials → series → groups → authors → families).',
                self::NAMES[$level], self::NAMES[$this->level],
            ));
        }
        $this->level = $level;
    }

    /**
     * Positive, unique, ascending ids.
     *
     * @param  iterable<int|string|null>  $ids
     * @return list<int>
     */
    private static function ids(iterable $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $out[$id] = $id;
            }
        }
        sort($out);   // re-indexes: a list

        return $out;
    }
}
