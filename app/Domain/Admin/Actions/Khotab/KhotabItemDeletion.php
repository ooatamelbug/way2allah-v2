<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminAuditRecorder;
use App\Domain\Admin\Support\KhotabLockProtocol;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Phase 6B — the writes of deleting ONE Khotab material, extracted unchanged from {@see DeleteKhotabItemAction} and
 * shared with the family bulk deletion ({@see DeleteKhotabFamilyItemsAction}). Statements and their order are exactly
 * the single delete's (verified by a statement-log parity capture):
 *
 *   the material row; its group `count-1`; its series `count-1`; its author `vedio|audio - 1`; the series, group and
 *   author location recounts; its verified family membership (and the family when no member row is left — D1, D2,
 *   D13); the `del_item` audit row (+ `family_id`, + the caller's extra metadata); `del_family` when the family went.
 *
 * Nothing else, as OLD (D18): the material's mirrors, comments, `nuke_islamic_advanced` rows, files on disk and
 * author `pdf` / `docx` counters are left as they are; no filesystem or remote call — every effect is a database
 * write inside the caller's transaction.
 *
 * **The caller owns** authorization, the transaction (retries included) and every lock — the material (L1), its series
 * (L2), group (L3) and author (L4), then its member and family rows (L5, {@see KhotabMaterialFamilies::lock()}) —
 * all taken before the first plain read. This class refuses to run outside a transaction on `main`.
 */
final class KhotabItemDeletion
{
    public function __construct(
        private readonly AdminAuditRecorder $audit,
        private readonly KhotabLocationCounts $locations,
        private readonly KhotabMaterialFamilies $families,
    ) {}

    /**
     * @param  object  $row  the LOCKED material row: id, title, ser_id, group_id, author, location_id, vedio, time
     * @param  array{member: ?object, family: ?object}  $family  its locked membership ({@see KhotabMaterialFamilies::lock()})
     * @param  array<string, mixed>  $auditExtra  appended to `del_item` (bulk deletion: `bulk_id`, `scope`)
     * @return array{result: array{title: string, ser_id: int, group_id: int, author_id: int, vedio: int}, family_id: ?int, family_removed: bool}
     */
    public function delete(AdminUser $actor, object $row, array $family, ?string $ip, array $auditExtra = []): array
    {
        $main = DB::connection('main');
        if ($main->transactionLevel() < 1) {
            throw new LogicException('KhotabItemDeletion: a material is deleted only inside the caller\'s transaction on `main` (locks: '.KhotabLockProtocol::class.').');
        }

        $result = [
            'title' => (string) $row->title,
            'ser_id' => (int) $row->ser_id,
            'group_id' => (int) $row->group_id,
            'author_id' => (int) $row->author,
            'vedio' => (int) $row->vedio,
        ];
        $location = (int) $row->location_id;

        $main->table('nuke_islamic_khotab')->where('id', $row->id)->delete();
        if ($result['group_id'] > 0) {
            $main->table('nuke_islamic_groups')->where('id', $result['group_id'])->update(['count' => DB::raw('count-1')]);
        }
        if ($result['ser_id'] > 0) {
            $main->table('nuke_islamic_series')->where('id', $result['ser_id'])->update(['count' => DB::raw('count-1')]);
        }

        $type = $result['vedio'] === 1 ? 'vedio' : 'audio';
        $main->table('nuke_islamic_authors')->where('id', $result['author_id'])->update([$type => DB::raw("{$type}-1")]);

        $this->locations->update('series', $result['ser_id'], $location);
        $this->locations->update('group', $result['group_id'], $location);
        $this->locations->update('author', $result['author_id'], $location);

        $membership = $this->families->leave($family, $row);

        $this->audit->record($actor, 'del_item', 'khotab', 'item', (int) $row->id, [
            'ser_id' => $result['ser_id'],
            'group_id' => $result['group_id'],
            'author_id' => $result['author_id'],
            'vedio' => $result['vedio'],
            'location_id' => $location,
            'title' => AuditText::digest($result['title']),
        ] + KhotabMaterialFamilies::auditField($membership['family_id']) + $auditExtra, $ip);

        if ($membership['family_removed']) {
            $this->families->recordRemoval($actor, (int) $membership['family_id'], (int) $row->id, $ip);
        }

        return ['result' => $result, 'family_id' => $membership['family_id'], 'family_removed' => $membership['family_removed']];
    }
}
