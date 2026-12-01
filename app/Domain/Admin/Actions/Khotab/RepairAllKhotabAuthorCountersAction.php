<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminAuditRecorder;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\KhotabLockProtocol;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * «إصــــلاح الـــعــدادات» on Khotab Main — OLD `KhotabCount` →
 * `RepairCount()` with no author (`modules/Khotab/admin/index.php:3740`):
 * OLD repaired every author, from the lowest id up, one author per page and a
 * one-second meta refresh to the next, until none was left.
 *
 * The result is the approved per-author repair
 * ({@see RepairKhotabAuthorCountersAction::repair()}) applied to every author:
 * audio / vedio from all their items (hidden included); for each of their
 * series the channel onto channel-less items, the count from all its items,
 * the group onto all its items; for each of their groups the count. Only
 * series and groups whose author exists are touched, as OLD reached them
 * through the author. Nothing else (pdf, docx, advfile, location counts,
 * letters). A group's count is the one after every series has placed its items
 * (the corner OLD's order left stale) — see phase 2 below.
 *
 * **D22 (owner, 2026-11-28; Material Family design §20): per-author atomicity.**
 * Before, the whole sweep was ONE transaction computed set-wise: all authors
 * locked first, then every material row through unindexed updates — the reverse
 * of the canonical lock order, so it could deadlock with any concurrent edit, and
 * it could not follow the protocol at all (locking every material first would
 * deadlock with every creation by design). Now:
 *
 * - phase 1 — each author in ascending id order is repaired by the SAME per-author
 *   logic as «صيانة العدادات», in its own protocol transaction
 *   ({@see KhotabLockProtocol::withStableTargets()}): its writes and its audit row
 *   commit together or not at all;
 * - phase 2 — the groups whose stored count no longer matches their materials
 *   (only possible when a later author's series moved materials out of an earlier
 *   author's group) are recounted, one transaction per author, under the groups'
 *   locks.
 *
 * The sweep as a whole is therefore no longer atomic: a failure stops nothing — the
 * failed author is reported (and logged) and the next one is processed; authors
 * already repaired stay repaired. Every step is idempotent, so running the sweep
 * again (or resuming it) is safe. A time budget bounds one request: when it is
 * reached, the call returns the progress so the next call resumes after the last
 * finished author (OLD's chain, server-side). Complete success is reported only
 * when both phases reached the end with no failed author.
 *
 * Audit: one `repair_counts` row per author whose stored values changed in phase 1
 * (marked `sweep`, same contents as before), plus one marked `final_group_count`
 * for an author whose group counts changed in phase 2. Authorized as
 * `khotab.editauthor` (OLD checked nothing), once per call.
 */
final class RepairAllKhotabAuthorCountersAction
{
    public function __construct(
        private readonly AdminRecordAuthorizer $authorizer,
        private readonly AdminAuditRecorder $audit,
        private readonly RepairKhotabAuthorCountersAction $perAuthor,
    ) {}

    /**
     * @param  array<string, mixed>|null  $progress  the `progress` of an unfinished previous call, to resume it
     * @param  float|null  $budgetSeconds  stop after this long (between authors) and return the progress; null: no limit
     * @return array{authors: int, authors_changed: int, series: int, series_changed: int, groups: int, groups_changed: int, authors_total: int, failed: array<int, string>, complete: bool, progress: array<string, mixed>|null}
     */
    public function execute(AdminUser $actor, ?string $ip = null, ?array $progress = null, ?float $budgetSeconds = null): array
    {
        $this->authorizer->authorize($actor, 'khotab.editauthor');

        $p = self::valid($progress) ? $progress : self::fresh();
        $deadline = $budgetSeconds === null ? null : microtime(true) + $budgetSeconds;
        $main = DB::connection('main');
        $done = 0;   // every call processes at least one author, so a sweep always moves forward

        if ($p['phase'] === 1) {
            foreach ($main->table('nuke_islamic_authors')->where('id', '>', $p['cursor'])->orderBy('id')->pluck('id') as $authorId) {
                if (self::outOfTime($deadline, $done)) {
                    return self::summary($p, false);
                }
                $authorId = (int) $authorId;
                try {
                    $result = $this->repairAuthor($actor, $authorId, $ip);
                    if ($result !== null) {
                        self::count($p, $result);
                    }
                } catch (Throwable $e) {
                    report($e);
                    $p['failed'][$authorId] = class_basename($e);
                }
                $p['cursor'] = $authorId;
                $done++;
            }
            $p['phase'] = 2;
            $p['cursor'] = 0;
        }

        foreach (self::staleGroupsByAuthor() as $authorId => $groupIds) {
            if ($authorId <= $p['cursor']) {
                continue;
            }
            if (self::outOfTime($deadline, $done)) {
                return self::summary($p, false);
            }
            try {
                foreach ($this->recountGroups($actor, $authorId, $groupIds, $ip) as $groupId) {
                    $p['groups_changed'][$groupId] = true;
                }
            } catch (Throwable $e) {
                report($e);
                $p['failed'][$authorId] = class_basename($e);
            }
            $p['cursor'] = $authorId;
            $done++;
        }

        return self::summary($p, true);
    }

    /**
     * Phase 1 for one author: the per-author repair in its own protocol transaction, with its audit row.
     *
     * @return array{audio: array{from: int, to: int}, vedio: array{from: int, to: int}, series: array<int, array{from: int, to: int}>, groups: array<int, array{from: int, to: int}>}|null null when the author no longer exists
     */
    private function repairAuthor(AdminUser $actor, int $authorId, ?string $ip): ?array
    {
        return KhotabLockProtocol::withStableTargets(
            fn () => RepairKhotabAuthorCountersAction::targets($authorId),
            function (array $targets) use ($actor, $authorId, $ip) {
                $result = $this->perAuthor->repair($authorId, $targets);
                if ($result === null) {
                    return null;
                }

                $change = [];
                if ($result['audio']['from'] !== $result['audio']['to'] || $result['vedio']['from'] !== $result['vedio']['to']) {
                    $change['audio'] = $result['audio'];
                    $change['vedio'] = $result['vedio'];
                }
                foreach (['series', 'groups'] as $kind) {
                    $changed = RepairKhotabAuthorCountersAction::changed($result[$kind]);
                    if ($changed !== []) {
                        $change[$kind] = $changed;
                    }
                }
                if ($change !== []) {
                    $this->audit->record($actor, 'repair_counts', 'khotab', 'author', $authorId, ['sweep' => true] + $change, $ip);
                }

                return $result;
            },
        );
    }

    /**
     * Phase 2 candidates: groups of existing authors whose stored count differs from their materials now — one plain
     * grouped read outside any transaction; each candidate is recounted again under its lock.
     *
     * @return array<int, list<int>> author id => group ids, ascending
     */
    private static function staleGroupsByAuthor(): array
    {
        $main = DB::connection('main');
        $groups = $main->table('nuke_islamic_groups as g')->join('nuke_islamic_authors as a', 'a.id', '=', 'g.author_id')
            ->orderBy('g.author_id')->orderBy('g.id')->get(['g.id', 'g.author_id', 'g.count']);
        if ($groups->isEmpty()) {
            return [];
        }
        $counts = $main->table('nuke_islamic_khotab')->where('group_id', '>', 0)->groupBy('group_id')
            ->select('group_id', DB::raw('COUNT(*) as n'))->pluck('n', 'group_id');

        $stale = [];
        foreach ($groups as $g) {
            if ((int) ($counts[$g->id] ?? 0) !== (int) $g->count) {
                $stale[(int) $g->author_id][] = (int) $g->id;
            }
        }

        return $stale;
    }

    /**
     * Phase 2 for one author: its stale groups, locked (L3), recounted after the lock — a group's membership only
     * changes under its lock — and written when they differ, with one audit row.
     *
     * @param  list<int>  $groupIds
     * @return list<int> the groups whose count changed
     */
    private function recountGroups(AdminUser $actor, int $authorId, array $groupIds, ?string $ip): array
    {
        return DB::connection('main')->transaction(function () use ($actor, $authorId, $groupIds, $ip) {
            $main = DB::connection('main');
            $locked = KhotabLockProtocol::begin()->groups($groupIds, ['id', 'author_id', 'count']);
            $locked = array_filter($locked, fn ($g) => (int) $g->author_id === $authorId);
            if ($locked === []) {
                return [];
            }
            $counts = $main->table('nuke_islamic_khotab')->whereIn('group_id', array_keys($locked))
                ->groupBy('group_id')->select('group_id', DB::raw('COUNT(*) as n'))->pluck('n', 'group_id');

            $changes = [];
            foreach ($locked as $id => $group) {
                $count = (int) ($counts[$id] ?? 0);
                if ($count !== (int) $group->count) {
                    $main->table('nuke_islamic_groups')->where('id', $id)->update(['count' => $count]);
                    $changes[$id] = ['from' => (int) $group->count, 'to' => $count];
                }
            }
            if ($changes !== []) {
                $this->audit->record($actor, 'repair_counts', 'khotab', 'author', $authorId, ['sweep' => true, 'final_group_count' => true, 'groups' => $changes], $ip);
            }

            return array_keys($changes);
        }, KhotabLockProtocol::ATTEMPTS);
    }

    /**
     * @param  array<string, mixed>  $p
     * @param  array{audio: array{from: int, to: int}, vedio: array{from: int, to: int}, series: array<int, array{from: int, to: int}>, groups: array<int, array{from: int, to: int}>}  $result
     */
    private static function count(array &$p, array $result): void
    {
        $p['authors']++;
        if ($result['audio']['from'] !== $result['audio']['to'] || $result['vedio']['from'] !== $result['vedio']['to']) {
            $p['authors_changed']++;
        }
        $p['series'] += count($result['series']);
        $p['series_changed'] += count(RepairKhotabAuthorCountersAction::changed($result['series']));
        $p['groups'] += count($result['groups']);
        foreach (array_keys(RepairKhotabAuthorCountersAction::changed($result['groups'])) as $groupId) {
            $p['groups_changed'][(int) $groupId] = true;
        }
    }

    /** The budget is spent — checked between two authors, and only once this call has processed at least one. */
    private static function outOfTime(?float $deadline, int $done): bool
    {
        return $deadline !== null && $done > 0 && microtime(true) >= $deadline;
    }

    /** @return array<string, mixed> */
    private static function fresh(): array
    {
        return ['v' => 1, 'phase' => 1, 'cursor' => 0, 'authors' => 0, 'authors_changed' => 0, 'series' => 0, 'series_changed' => 0,
            'groups' => 0, 'groups_changed' => [], 'failed' => []];
    }

    /** @param  array<string, mixed>|null  $p */
    private static function valid(?array $p): bool
    {
        return is_array($p) && ($p['v'] ?? null) === 1 && in_array($p['phase'] ?? null, [1, 2], true) && is_int($p['cursor'] ?? null)
            && is_array($p['groups_changed'] ?? null) && is_array($p['failed'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $p
     * @return array{authors: int, authors_changed: int, series: int, series_changed: int, groups: int, groups_changed: int, authors_total: int, failed: array<int, string>, complete: bool, progress: array<string, mixed>|null}
     */
    private static function summary(array $p, bool $complete): array
    {
        return [
            'authors' => $p['authors'],
            'authors_changed' => $p['authors_changed'],
            'series' => $p['series'],
            'series_changed' => $p['series_changed'],
            'groups' => $p['groups'],
            'groups_changed' => count($p['groups_changed']),
            'authors_total' => (int) DB::connection('main')->table('nuke_islamic_authors')->count(),
            'failed' => $p['failed'],
            'complete' => $complete,
            'progress' => $complete ? null : $p,
        ];
    }
}
