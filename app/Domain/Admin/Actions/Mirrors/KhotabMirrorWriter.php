<?php

namespace App\Domain\Admin\Actions\Mirrors;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminAuditRecorder;
use App\Domain\Admin\Support\KhotabLockProtocol;
use App\Domain\Content\Models\Mirror;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Phase 4A (design §2, D30) — the one place a Khotab mirror row is written, extracted unchanged from
 * {@see InsertKhotabMirrorAction} and shared with mirrors at material creation (Phase 4B).
 *
 * **Responsibilities.**
 * - The writer owns *what* is written: the mirror columns from validated input ({@see columns()}), OLD's
 *   per-author duplicate rule ({@see existingForAuthor()}, {@see existingForAuthorLinks()}), and the insert itself
 *   with the parent's `mirror + 1` / `lastmirror` and the two `add_mirror` audit rows ({@see insert()}).
 * - The **caller** owns everything around it, and must do it first:
 *   1. authorization — `khotab.addmirror` for every target material, in that material's section;
 *   2. the transaction on `main` — opened, retried on deadlocks (D17) and committed by the caller; the writer
 *      refuses to run outside one ({@see insert()}), so it can never commit a partial result on its own;
 *   3. the locks, in the canonical order ({@see KhotabLockProtocol}) — an existing target
 *      material (L1, revalidated: a missing one is refused, D21) and the row of every author whose duplicate rule
 *      applies (L4), all **before** the duplicate query, which must be the transaction's first plain read so that it
 *      sees every mirror committed before the locks (REPEATABLE READ);
 *   4. the scope of the duplicate rule — the material's *current* author, read under the material lock.
 * - The writer never authorizes, locks, retries, commits or reads a target's author by itself.
 *
 * Columns: exactly OLD's — `khid`, `link`, `comment`, `linksize`, `vedio`, `backupme`, `time`; every quality /
 * backup column (`down`, `trial`, `online`, `percent`, `checktime`, `booking`, `downloader`, `hits`) is left to its
 * table default, as OLD left it (in production `down = 2, trial = 0`: a new mirror is backup-eligible at once).
 */
final class KhotabMirrorWriter
{
    /** D36 — the localized refusal of a link the column cannot store. */
    public const UNSUPPORTED_LINK = 'تحتوي الوصلة على أحرف لا يدعمها نظام التخزين الحالي. يرجى استخدام رابط مُرمّز بشكل صحيح.';

    /** @var array<string, array{charset: string, collation: string}> the live `link` column, per connection + database */
    private static array $linkColumn = [];

    public function __construct(private readonly AdminAuditRecorder $audit) {}

    /**
     * The mirror columns (without `khid` and `time`) from validated mirror input, normalized as OLD did.
     *
     * @param  array{link: string, comment?: string|null, linksize_mb?: mixed, vedio: int|string, backupme?: mixed}  $data
     * @return array{link: string, comment: string, linksize: int, vedio: int, backupme: int}
     */
    public static function columns(array $data): array
    {
        return [
            'link' => (string) $data['link'],
            'comment' => (string) ($data['comment'] ?? ''),
            'linksize' => MirrorParentCounter::megabytesToBytes($data['linksize_mb'] ?? 0),
            'vedio' => (int) $data['vedio'],
            'backupme' => empty($data['backupme']) ? 0 : 1,
        ];
    }

    /**
     * OLD's one duplicate guard (3E.1 §3.5), reproduced exactly: an existing mirror with this link whose parent
     * material belongs to this author, across all of that author's materials, series and groups. The inner join
     * makes orphan mirrors invisible, as they were to OLD. The caller passes `(int) (author ?? 0)` — OLD's own
     * coercion, so a NULL-author material is checked against literal-0 authors (a reproduced gap, D24). Comparison is
     * the database's `=` under the column's collation, as in OLD's SQL. Only on insert paths, as in OLD.
     *
     * @return object{id: int|string, khid: int|string}|null
     */
    public function existingForAuthor(int $authorId, string $link): ?object
    {
        return DB::connection('main')->table('nuke_islamic_mirror as m')
            ->join('nuke_islamic_khotab as k', 'm.khid', '=', 'k.id')
            ->where('m.link', $link)
            ->where('k.author', $authorId)
            ->select(['m.id', 'm.khid'])
            ->first();
    }

    /**
     * The same rule for several links at once (one query per author): every existing mirror of this author whose
     * link equals one of `$links` under the column's collation, with the stored link.
     *
     * @param  list<string>  $links
     * @return list<object{id: int|string, khid: int|string, link: string}>
     */
    public function existingForAuthorLinks(int $authorId, array $links): array
    {
        if ($links === []) {
            return [];
        }

        return DB::connection('main')->table('nuke_islamic_mirror as m')
            ->join('nuke_islamic_khotab as k', 'm.khid', '=', 'k.id')
            ->whereIn('m.link', array_values(array_unique($links)))
            ->where('k.author', $authorId)
            ->orderBy('m.id')
            ->select(['m.id', 'm.khid', 'm.link'])
            ->get()->all();
    }

    /**
     * D31 — link equality exactly as the duplicate rule compares links: by the database, under the mirror `link`
     * column's own character set and collation (read from the live schema), never by a PHP approximation. One
     * statement, no table read: `$left[i]` and `$right[j]` are compared as two values of that column would be.
     * On MySQL / MariaDB each value is `CONVERT(? USING <charset>) COLLATE <collation>`; on any other driver (the
     * SQLite test fixture) a plain `? = ?`, which is that driver's own column comparison (BINARY).
     *
     * @param  list<string>  $left
     * @param  list<string>  $right
     * @return list<array{0: int, 1: int}> every pair (i, j) with `$left[i]` equal to `$right[j]`, in (i, j) order
     */
    public function equalLinks(array $left, array $right): array
    {
        if ($left === [] || $right === []) {
            return [];
        }

        $value = $this->linkValueSql();
        $columns = [];
        $bindings = [];
        foreach ($left as $i => $a) {
            foreach ($right as $j => $b) {
                $columns[] = "CASE WHEN {$value} = {$value} THEN 1 ELSE 0 END AS p_{$i}_{$j}";
                array_push($bindings, (string) $a, (string) $b);
            }
        }

        $pairs = [];
        foreach ((array) DB::connection('main')->selectOne('SELECT '.implode(', ', $columns), $bindings) as $name => $equal) {
            if ((int) $equal === 1) {
                [, $i, $j] = explode('_', (string) $name);
                $pairs[] = [(int) $i, (int) $j];
            }
        }

        return $pairs;
    }

    /**
     * D31 — the links of one submission that repeat an earlier one under {@see equalLinks()}.
     *
     * @param  list<string>  $links
     * @return array<int, int> index of a repeated link => index of the first link it equals
     */
    public function repeatedLinks(array $links): array
    {
        $first = [];
        foreach ($this->equalLinks($links, $links) as [$i, $j]) {
            if ($i < $j && ! isset($first[$j])) {
                $first[$j] = $i;
            }
        }
        ksort($first);

        return $first;
    }

    private function linkValueSql(): string
    {
        $column = $this->linkColumn();

        return $column === null ? '?' : "CONVERT(? USING {$column['charset']}) COLLATE {$column['collation']}";
    }

    /**
     * The live charset / collation of `nuke_islamic_mirror.link` on MySQL / MariaDB (cached per connection and database),
     * or null on any other driver. Fails closed when it cannot be read as plain identifiers.
     *
     * @return array{charset: string, collation: string}|null
     */
    private function linkColumn(): ?array
    {
        $main = DB::connection('main');
        if (! in_array($main->getDriverName(), ['mysql', 'mariadb'], true)) {
            return null;
        }

        $key = $main->getName().'|'.$main->getDatabaseName();
        if (! isset(self::$linkColumn[$key])) {
            $column = $main->selectOne(
                "SELECT CHARACTER_SET_NAME AS cs, COLLATION_NAME AS co FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nuke_islamic_mirror' AND COLUMN_NAME = 'link'"
            );
            $charset = (string) ($column->cs ?? '');
            $collation = (string) ($column->co ?? '');
            if (preg_match('/^[A-Za-z0-9_]+$/', $charset) !== 1 || preg_match('/^[A-Za-z0-9_]+$/', $collation) !== 1) {
                throw new LogicException('KhotabMirrorWriter: the collation of nuke_islamic_mirror.link cannot be read.');
            }
            self::$linkColumn[$key] = ['charset' => strtolower($charset), 'collation' => $collation];
        }

        return self::$linkColumn[$key];
    }

    /**
     * D36 — whether a mirror link can be stored in, and compared with, the `link` column at all. The column is `utf8`
     * (= `utf8mb3`, at most 3 bytes per character) while `main` sends `utf8mb4`: a character outside the Basic
     * Multilingual Plane (U+10000 and above — emoji, some CJK extensions) cannot be converted to the column's charset,
     * so OLD's duplicate query fails with "Illegal mix of collations" (1267 / 1270) and the insert itself would fail in
     * strict mode (1366) — a 500 before D36. Such a link — and invalid UTF-8 — is refused with a validation message;
     * nothing is converted, truncated or percent-encoded. A `utf8mb4` column would accept them (decided from the live
     * column); a driver without a charset (the SQLite test fixture) is held to the production column, `utf8mb3`.
     */
    public function supportsLink(string $link): bool
    {
        if (! mb_check_encoding($link, 'UTF-8')) {
            return false;
        }
        $charset = $this->linkColumn()['charset'] ?? 'utf8mb3';
        if (in_array($charset, ['utf8mb4'], true)) {
            return true;
        }

        return preg_match('/[\x{10000}-\x{10FFFF}]/u', $link) !== 1;
    }

    /**
     * D36 — refuses the submission when any of the links cannot be stored (every one named under its own key), before
     * any transaction: the same protection on all three insertion paths, whatever called the action.
     *
     * @param  array<string, string>  $links  error key => link
     *
     * @throws ValidationException
     */
    public function assertSupportedLinks(array $links): void
    {
        $errors = [];
        foreach ($links as $key => $link) {
            if (! $this->supportsLink($link)) {
                $errors[$key] = self::UNSUPPORTED_LINK;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Inserts one mirror inside the caller's transaction: the row, the parent's `mirror + 1` and `lastmirror`, and
     * the dual audit rows (3E.2 §8.2.2: one for the mirror, carrying the mirror's own id, one for the material).
     * `$auditExtra` is appended to both rows' metadata: `source` (D33: `single`, `creation` or `family_bulk`) and,
     * when there is a family, `family_id` (and `batch_targets` on the family path).
     *
     * @param  array{link: string, comment: string, linksize: int, vedio: int, backupme: int}  $columns  {@see columns()}
     * @param  array<string, mixed>  $auditExtra
     */
    public function insert(AdminUser $actor, int $khid, array $columns, int $time, ?string $ip, array $auditExtra = []): Mirror
    {
        if (DB::connection('main')->transactionLevel() < 1) {
            throw new LogicException('KhotabMirrorWriter: a mirror is written only inside the caller\'s transaction on `main`.');
        }

        $mirror = new Mirror;
        $mirror->forceFill(['khid' => $khid] + $columns + ['time' => $time])->save();

        MirrorParentCounter::increment('nuke_islamic_khotab', $khid, $time);

        $this->audit->record($actor, 'add_mirror', 'khotab', 'mirror', (int) $mirror->id, [
            'item_id' => $khid,
            'link' => $columns['link'],
            'comment' => $mirror->comment,
            'linksize' => (int) $mirror->linksize,
            'vedio' => (int) $mirror->vedio,
            'backupme' => (int) $mirror->backupme,
        ] + $auditExtra, $ip);

        $this->audit->record($actor, 'add_mirror', 'khotab', 'item', $khid, [
            'mirror_id' => (int) $mirror->id,
        ] + $auditExtra, $ip);

        return $mirror;
    }
}
