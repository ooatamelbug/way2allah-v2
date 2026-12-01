<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminAuditRecorder;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\KhotabLockProtocol;
use App\Domain\Content\Models\KhotabGroup;
use Illuminate\Support\Facades\DB;

/**
 * «حذف المجموعة» — OLD `KhotabDeleteGroup` → `ConfirmDeleteGroup`
 * (`modules/Khotab/admin/index.php:2826-2884`, production working copy).
 *
 * Exactly OLD's three writes: every item `WHERE group_id = X` gets
 * `group_id = 0`, every series `WHERE group_id = X` gets `group_id = 0`, and
 * the group row is deleted. Items keep their `ser_id`; nothing else moves —
 * OLD touched no counter, category or location, and neither does this.
 *
 * Corrections: authorized (`khotab.delgroup`), one transaction, audited.
 * The returned author and media type are where OLD sent the admin next.
 *
 * Concurrency (Material Family design §19, D20, 2026-11-28): the group's materials and series are discovered
 * outside the transaction, then locked by primary key in the canonical order (materials → series → the group,
 * {@see KhotabLockProtocol}), and re-read after the locks: a material or series that joined the group meanwhile
 * restarts the round. The writes address exactly those rows. Before, the group was locked first and the two
 * `UPDATE … WHERE group_id = X` statements — no index on `group_id` — locked every row of both tables.
 * Same writes, results and audit row.
 */
final class DeleteKhotabGroupAction
{
    public function __construct(
        private readonly AdminRecordAuthorizer $authorizer,
        private readonly AdminAuditRecorder $audit,
    ) {}

    /** @return array{author_id: int, vedio: int} */
    public function execute(AdminUser $actor, KhotabGroup $group, ?string $ip = null): array
    {
        $this->authorizer->authorize($actor, 'khotab.delgroup', $group);
        $groupId = (int) $group->id;

        return KhotabLockProtocol::withStableTargets(
            fn () => ['items' => self::itemIds($groupId), 'series' => self::seriesIds($groupId)],
            function (array $targets) use ($actor, $groupId, $ip) {
                $main = DB::connection('main');
                $locks = KhotabLockProtocol::begin();
                $locks->items($targets['items']);
                $locks->series($targets['series']);
                $row = $locks->groups([$groupId], ['id', 'author_id', 'vedio'])[$groupId] ?? null;
                abort_if($row === null, 404);

                // First plain reads, after every lock: membership of this group only changes under its lock.
                $itemIds = self::itemIds($groupId);
                $seriesIds = self::seriesIds($groupId);
                KhotabLockProtocol::assertCovered($itemIds, $targets['items']);
                KhotabLockProtocol::assertCovered($seriesIds, $targets['series']);

                foreach (KhotabLockProtocol::batches($itemIds) as $chunk) {
                    $main->table('nuke_islamic_khotab')->whereIn('id', $chunk)->where('group_id', $groupId)->update(['group_id' => 0]);
                }
                foreach ($seriesIds as $seriesId) {   // one primary-key statement per series (see KhotabLockProtocol::POINT_LOCKS)
                    $main->table('nuke_islamic_series')->where('id', $seriesId)->where('group_id', $groupId)->update(['group_id' => 0]);
                }
                $main->table('nuke_islamic_groups')->where('id', $groupId)->delete();

                $this->audit->record($actor, 'del_group', 'khotab', 'group', $groupId, [
                    'author_id' => (int) $row->author_id,
                    'vedio' => (int) $row->vedio,
                    'items_detached' => $itemIds,
                    'series_detached' => $seriesIds,
                ], $ip);

                return ['author_id' => (int) $row->author_id, 'vedio' => (int) $row->vedio];
            },
        );
    }

    /** @return list<int> */
    private static function itemIds(int $groupId): array
    {
        return DB::connection('main')->table('nuke_islamic_khotab')->where('group_id', $groupId)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> */
    private static function seriesIds(int $groupId): array
    {
        return DB::connection('main')->table('nuke_islamic_series')->where('group_id', $groupId)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
