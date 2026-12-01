<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\KhotabLockProtocol;
use App\Domain\Content\Models\KhotabItem;
use Illuminate\Support\Facades\DB;

/**
 * «مسح» on the item page — OLD `KhotabDeleteKhotab` → `ConfirmDeleteKhotab`
 * (`modules/Khotab/admin/index.php:1717-1811`, production working copy).
 *
 * OLD's writes, reproduced exactly and nothing more: the item row is deleted;
 * its group and series `count - 1`; the author's `vedio` (video) or `audio`
 * - 1; then update_series_location, update_group_location and
 * update_author_location at the item's location. OLD left the item's
 * mirrors, comments, uploaded files and category counts as they were, and so
 * does this. OLD sent the admin to the series page, else the group page,
 * else the author's video / audio page.
 *
 * Corrections: authorized (`khotab.delitem`; OLD's `GreenZone('delkhotab')`
 * was inert), one locked transaction, audited.
 *
 * Concurrency (Material Family design §8, D17 / D19, 2026-11-28): the material,
 * then its series, group and author rows are locked in the canonical order
 * ({@see KhotabLockProtocol}) before any write — the counter updates no longer
 * take those locks one by one in their own order — and the transaction is
 * retried on a deadlock. The statements and results are unchanged.
 *
 * Material Family (Phase 3, design §3.4, §8.2; D1, D2, D13, D29): only the requested material is deleted. Its
 * membership — discovered before the transaction, then locked at L5 (member row, then family row) after the author
 * and before any plain read — is removed only when it is that material's verified membership, and the family row
 * only when no member row is left; every other member and everything belonging to it stays as it is. `del_item`
 * then carries `family_id`, and a removed family gets its `del_family` row. Without a family the statements,
 * results and audit row are exactly as before (plus the material's `time`, read with its lock).
 *
 * **Shared writes (Phase 6B, 2026-11-29).** The writes after the locks live in {@see KhotabItemDeletion}, shared with
 * the family bulk deletion; this action keeps authorization, discovery, the transaction and the locks. Statements,
 * results, messages and audit rows are unchanged (statement-log parity capture).
 */
final class DeleteKhotabItemAction
{
    public function __construct(
        private readonly AdminRecordAuthorizer $authorizer,
        private readonly KhotabMaterialFamilies $families,
        private readonly KhotabItemDeletion $deletion,
    ) {}

    /** @return array{title: string, ser_id: int, group_id: int, author_id: int, vedio: int} */
    public function execute(AdminUser $actor, KhotabItem $item, ?string $ip = null): array
    {
        $this->authorizer->authorize($actor, 'khotab.delitem', $item);

        // Outside the transaction: a plain read, so no snapshot exists before the locks (see KhotabMaterialFamilies::discover()).
        $inFamily = $this->families->discover((int) $item->id);

        return DB::connection('main')->transaction(function () use ($actor, $item, $ip, $inFamily) {
            $locks = KhotabLockProtocol::begin();
            $row = $locks->items([(int) $item->id], ['id', 'title', 'ser_id', 'group_id', 'author', 'location_id', 'vedio', 'time'])[(int) $item->id] ?? null;
            abort_if($row === null, 404);
            $locks->series([(int) $row->ser_id]);
            $locks->groups([(int) $row->group_id]);
            $locks->authors([(int) $row->author]);
            $family = $inFamily ? $this->families->lock($locks, (int) $row->id) : ['member' => null, 'family' => null];

            // The writes — row, counters, location recounts, membership, audit — shared with the family bulk deletion
            // (Phase 6B, KhotabItemDeletion): the same statements in the same order.
            $result = $this->deletion->delete($actor, $row, $family, $ip)['result'];

            return $result;
        }, KhotabLockProtocol::ATTEMPTS);
    }
}
