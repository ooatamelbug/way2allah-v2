<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminAuditRecorder;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\KhotabLockProtocol;
use App\Domain\Content\Models\Author;
use Illuminate\Support\Facades\DB;

/**
 * «صيانة العدادات» — OLD `KhotabCount` → `RepairCount()`
 * (`modules/Khotab/admin/index.php:3740-3836`, production working copy),
 * for THIS author only.
 *
 * OLD's writes for an author, reproduced in OLD's order:
 *
 * 1. `audio` = its items with `vedio = 0`, `vedio` = its items with
 *    `vedio = 1` — hidden items counted;
 * 2. for each of its series (`ORDER BY id`): when the series has a channel,
 *    its items with `channel_id = 0` take it; the series' `count` = all its
 *    items; all its items take the series' `group_id`;
 * 3. for each of its groups (`ORDER BY id`): `count` = all items in the group.
 *
 * Nothing else: not pdf, docx, advfile, location counts or letters.
 *
 * Owner correction (2026-10-21): OLD selected `WHERE id > Author_id`, so the
 * click repaired the NEXT author and a one-second refresh then swept every
 * higher id. Here the invoked author is repaired, once, and no other.
 * Authorized as `khotab.editauthor` (OLD checked nothing), one transaction,
 * audited with the before/after counters.
 *
 * Concurrency (Material Family design §19, D20, 2026-11-28): the author's series, the materials of those series and
 * every group the repair counts or re-assigns are discovered outside the transaction, then locked by primary key in
 * the canonical order (materials → series → groups → the author, {@see KhotabLockProtocol}) and re-discovered after
 * the locks — a changed set restarts the round. The writes address exactly the verified rows. Before, the author was
 * locked first and every `UPDATE … WHERE ser_id = ?` (no index) locked all material rows, three full scans per
 * series. Same writes, counts, result and audit row.
 */
final class RepairKhotabAuthorCountersAction
{
    public function __construct(
        private readonly AdminRecordAuthorizer $authorizer,
        private readonly AdminAuditRecorder $audit,
    ) {}

    /** @return array{audio: int, vedio: int, series: int, groups: int} */
    public function execute(AdminUser $actor, Author $author, ?string $ip = null): array
    {
        $this->authorizer->authorize($actor, 'khotab.editauthor', $author);
        $authorId = (int) $author->id;

        return KhotabLockProtocol::withStableTargets(
            fn () => self::targets($authorId),
            function (array $targets) use ($actor, $authorId, $ip) {
                $result = $this->repair($authorId, $targets);
                abort_if($result === null, 404);

                $this->audit->record($actor, 'repair_counts', 'khotab', 'author', $authorId, [
                    'audio' => $result['audio'],
                    'vedio' => $result['vedio'],
                    // Only the counts that changed, so a large author's audit row stays small.
                    'series' => self::changed($result['series']),
                    'groups' => self::changed($result['groups']),
                ], $ip);

                return ['audio' => $result['audio']['to'], 'vedio' => $result['vedio']['to'], 'series' => count($result['series']), 'groups' => count($result['groups'])];
            },
        );
    }

    /**
     * What the repair of one author writes or counts: the author's series, the materials of those series, and every
     * group involved — the author's groups, the groups those series assign, the groups those materials are in now.
     *
     * @return array{series: list<int>, items: list<int>, groups: list<int>}
     */
    public static function targets(int $authorId): array
    {
        $main = DB::connection('main');
        $series = $main->table('nuke_islamic_series')->where('author_id', $authorId)->orderBy('id')->get(['id', 'group_id']);
        $groups = $main->table('nuke_islamic_groups')->where('author_id', $authorId)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $items = [];
        foreach ($series as $s) {
            $groups[] = (int) $s->group_id;
        }
        foreach ($series->pluck('id')->chunk(KhotabLockProtocol::CHUNK) as $chunk) {
            foreach ($main->table('nuke_islamic_khotab')->whereIn('ser_id', $chunk->all())->get(['id', 'group_id']) as $item) {
                $items[] = (int) $item->id;
                $groups[] = (int) $item->group_id;
            }
        }
        sort($items);
        $groups = array_values(array_unique(array_filter($groups, fn (int $id) => $id > 0)));
        sort($groups);

        return ['series' => $series->pluck('id')->map(fn ($id) => (int) $id)->all(), 'items' => $items, 'groups' => $groups];
    }

    /**
     * OLD's writes for one author (see the class docblock), with no
     * authorization and no audit — the caller owns both and the transaction.
     * It is also the reference for Khotab Main's all-authors sweep
     * ({@see RepairAllKhotabAuthorCountersAction}), whose result must equal
     * this applied to every author in id order.
     *
     * $targets: the set discovered before the caller's transaction ({@see targets()}); when omitted (the reference use
     * above) it is discovered here. Throws KhotabTargetsChanged when the set verified after the locks is not covered.
     *
     * @param  array{series: list<int>, items: list<int>, groups: list<int>}|null  $targets
     * @return array{audio: array{from: int, to: int}, vedio: array{from: int, to: int}, series: array<int, array{from: int, to: int}>, groups: array<int, array{from: int, to: int}>}|null null when the author does not exist
     */
    public function repair(int $authorId, ?array $targets = null): ?array
    {
        $main = DB::connection('main');
        $targets ??= self::targets($authorId);

        $locks = KhotabLockProtocol::begin();
        $locks->items($targets['items']);
        $locks->series($targets['series']);
        $locks->groups($targets['groups']);
        $row = $locks->authors([$authorId], ['id', 'audio', 'vedio'])[$authorId] ?? null;
        if ($row === null) {
            return null;
        }

        // First plain reads, after every lock: the verified set must be covered by the locked one.
        $now = self::targets($authorId);
        KhotabLockProtocol::assertCovered($now['items'], $targets['items']);
        KhotabLockProtocol::assertCovered($now['series'], $targets['series']);
        KhotabLockProtocol::assertCovered($now['groups'], $targets['groups']);

        $items = fn () => $main->table('nuke_islamic_khotab');
        $audio = $items()->where('author', $row->id)->where('vedio', 0)->count();
        $vedio = $items()->where('author', $row->id)->where('vedio', 1)->count();
        $main->table('nuke_islamic_authors')->where('id', $row->id)->update(['audio' => $audio]);
        $main->table('nuke_islamic_authors')->where('id', $row->id)->update(['vedio' => $vedio]);

        // The materials of each series, from the verified (locked) set — exactly the rows `WHERE ser_id = ?` matched.
        $bySeries = [];
        foreach (KhotabLockProtocol::batches($now['items']) as $chunk) {
            foreach ($items()->whereIn('id', $chunk)->get(['id', 'ser_id']) as $item) {
                $bySeries[(int) $item->ser_id][] = (int) $item->id;
            }
        }

        $seriesChanges = [];
        foreach ($main->table('nuke_islamic_series')->where('author_id', $row->id)->orderBy('id')->get(['id', 'group_id', 'channel_id', 'count']) as $series) {
            $ids = $bySeries[(int) $series->id] ?? [];
            if ((int) $series->channel_id > 0) {
                foreach (KhotabLockProtocol::batches($ids) as $chunk) {
                    $items()->whereIn('id', $chunk)->where('ser_id', $series->id)->where('channel_id', 0)->update(['channel_id' => (int) $series->channel_id]);
                }
            }
            $count = count($ids);
            $main->table('nuke_islamic_series')->where('id', $series->id)->update(['count' => $count]);
            foreach (KhotabLockProtocol::batches($ids) as $chunk) {
                $items()->whereIn('id', $chunk)->where('ser_id', $series->id)->update(['group_id' => (int) $series->group_id]);
            }
            $seriesChanges[(int) $series->id] = ['from' => (int) $series->count, 'to' => $count];
        }

        $groups = $main->table('nuke_islamic_groups')->where('author_id', $row->id)->orderBy('id')->get(['id', 'count']);
        $counts = $groups->isEmpty() ? collect() : $items()->whereIn('group_id', $groups->pluck('id')->all())
            ->groupBy('group_id')->select('group_id', DB::raw('COUNT(*) as n'))->pluck('n', 'group_id');
        $groupChanges = [];
        foreach ($groups as $group) {
            $count = (int) ($counts[$group->id] ?? 0);
            $main->table('nuke_islamic_groups')->where('id', $group->id)->update(['count' => $count]);
            $groupChanges[(int) $group->id] = ['from' => (int) $group->count, 'to' => $count];
        }

        return [
            'audio' => ['from' => (int) $row->audio, 'to' => $audio],
            'vedio' => ['from' => (int) $row->vedio, 'to' => $vedio],
            'series' => $seriesChanges,
            'groups' => $groupChanges,
        ];
    }

    /**
     * @param  array<int, array{from: int, to: int}>  $changes
     * @return array<int, array{from: int, to: int}>
     */
    public static function changed(array $changes): array
    {
        return array_filter($changes, fn (array $c) => $c['from'] !== $c['to']);
    }
}
