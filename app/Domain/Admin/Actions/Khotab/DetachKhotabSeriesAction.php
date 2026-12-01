<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminAuditRecorder;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\KhotabLockProtocol;
use App\Domain\Content\Models\Series;
use Illuminate\Support\Facades\DB;

/**
 * The icon beside each series on a group page — OLD `KhotabUpSeries` →
 * `UpSeries` (`modules/Khotab/admin/index.php:2210-2222`, production working
 * copy): take the series out of its group.
 *
 * Exactly OLD's two writes: the series gets `group_id = 0`, and every item
 * `WHERE ser_id = X` gets `group_id = 0`. No counter, category or location
 * changes — OLD made none.
 *
 * Authorization: OLD allowed `radminsuper` plus two hard-coded admin names.
 * The names are not reproduced (owner instruction); the operation is gated
 * by `khotab.moveitem` («نقل مادة»), and super-admin passes as everywhere.
 * OLD ran it from a GET link; here it is a CSRF-protected POST, audited.
 *
 * Concurrency (Material Family design §19, D20, 2026-11-28): the series' materials are discovered outside the
 * transaction, then locked by primary key in the canonical order (materials → the series → its group,
 * {@see KhotabLockProtocol}) and re-read after the locks; a material that joined the series meanwhile restarts the
 * round. Before, the series was locked first and `UPDATE … WHERE ser_id = X` (no index on `ser_id` locally) locked
 * every material row. The group the materials leave is now locked too, like every other change of a group's
 * membership. Same writes, return value and audit row.
 */
final class DetachKhotabSeriesAction
{
    public function __construct(
        private readonly AdminRecordAuthorizer $authorizer,
        private readonly AdminAuditRecorder $audit,
    ) {}

    /** @return int the group the series left (0 if it had none) */
    public function execute(AdminUser $actor, Series $series, ?string $ip = null): int
    {
        $this->authorizer->authorize($actor, 'khotab.moveitem', $series);
        $seriesId = (int) $series->id;

        return KhotabLockProtocol::withStableTargets(
            fn () => ['items' => self::itemIds($seriesId)],
            function (array $targets) use ($actor, $seriesId, $ip) {
                $main = DB::connection('main');
                $locks = KhotabLockProtocol::begin();
                $locks->items($targets['items']);
                $row = $locks->series([$seriesId], ['id', 'group_id'])[$seriesId] ?? null;
                abort_if($row === null, 404);
                $locks->groups([(int) $row->group_id]);

                // First plain reads, after every lock: membership of this series only changes under its lock.
                $all = self::itemIds($seriesId);
                KhotabLockProtocol::assertCovered($all, $targets['items']);
                $itemIds = $main->table('nuke_islamic_khotab')->where('ser_id', $seriesId)->where('group_id', '<>', 0)
                    ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

                $main->table('nuke_islamic_series')->where('id', $seriesId)->update(['group_id' => 0]);
                foreach (KhotabLockProtocol::batches($all) as $chunk) {
                    $main->table('nuke_islamic_khotab')->whereIn('id', $chunk)->where('ser_id', $seriesId)->update(['group_id' => 0]);
                }

                $this->audit->record($actor, 'detach_series', 'khotab', 'series', $seriesId, [
                    'group_id_before' => (int) $row->group_id,
                    'items_detached' => $itemIds,
                ], $ip);

                return (int) $row->group_id;
            },
        );
    }

    /** @return list<int> */
    private static function itemIds(int $seriesId): array
    {
        return DB::connection('main')->table('nuke_islamic_khotab')->where('ser_id', $seriesId)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }
}
