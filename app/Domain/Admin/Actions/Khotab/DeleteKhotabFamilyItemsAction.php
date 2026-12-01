<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminAuditRecorder;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\KhotabFamilyAccess;
use App\Domain\Admin\Support\KhotabLockProtocol;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Phase 6B — explicit deletion of selected Material Family members, or of the whole family (design §6; D1, D2, D7,
 * D13–D18, D29; invariants I-1–I-4), executing a CONSUMED confirmation ({@see KhotabBulkDeleteConfirmation}).
 *
 * **One transaction** on `main` for the whole selection — never a loop of single deletes — retried as a whole on a
 * deadlock (D17, {@see KhotabLockProtocol::ATTEMPTS}); never nested. In the canonical order, every lock before the
 * first plain read:
 *   L1 every target (ascending) → L2 their series → L3 their groups → L4 their authors → L5 their member rows (point
 *   locks by `khotab_id`), then the family row.
 *
 * **Revalidation on the locked rows**, against the reviewed confirmation — any difference refuses the WHOLE operation
 * ({@see KhotabBulkDeletionStale}, or 403 for authorization), nothing is deleted, no target is silently dropped:
 * - every target still exists, is still a verified member (`material_time = time`) of the reviewed family, and the
 *   family row exists;
 * - each target is still deletable by this admin in its LOCKED section ({@see KhotabFamilyAccess::canDelete()});
 * - its fingerprint — identity, author, section, hidden, series, group, location, title, link and its actual mirror
 *   count — equals the reviewed one (the first plain read, after every lock);
 * - for the whole-family scope, the family's current verified member set equals the reviewed set.
 *
 * **Writes:** per target, ascending, the single delete's own statements ({@see KhotabItemDeletion}) — row, counters,
 * location recounts, membership (D1), `del_item` with `family_id`, `bulk_id` and `scope`; the family row only when its
 * last member row goes (D2 — a row left by an external deletion keeps it, D13), with its `del_family`; then ONE
 * `bulk_del_item` audit row correlating the operation. Mirrors, comments, files and every other record are left
 * exactly as the single delete leaves them (D18); no filesystem or remote effect.
 */
final class DeleteKhotabFamilyItemsAction
{
    public function __construct(
        private readonly AdminRecordAuthorizer $authorizer,
        private readonly KhotabFamilyAccess $access,
        private readonly KhotabItemDeletion $deletion,
        private readonly AdminAuditRecorder $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $payload  the consumed confirmation
     * @return array{deleted: list<int>, family_id: int, family_removed: bool, route: ?array{title: string, ser_id: int, group_id: int, author_id: int, vedio: int}}
     *
     * @throws KhotabBulkDeletionStale
     * @throws AuthorizationException
     */
    public function execute(AdminUser $actor, array $payload, ?string $ip = null): array
    {
        $this->authorizer->authorize($actor, 'khotab.delitem');
        $ids = array_map('intval', (array) $payload['ids']);
        sort($ids);
        if ($ids === [] || count($ids) !== count(array_unique($ids))) {
            throw new KhotabBulkDeletionStale;
        }
        $familyId = (int) $payload['family_id'];
        $scope = (string) $payload['scope'];
        $main = DB::connection('main');
        if ($main->transactionLevel() > 0) {
            throw new LogicException('Khotab family bulk deletion must not run inside an open transaction on `main`.');
        }

        return $main->transaction(function () use ($actor, $payload, $ip, $ids, $familyId, $scope) {
            $main = DB::connection('main');
            $locks = KhotabLockProtocol::begin();

            // L1 → L4: the targets, then their series, groups and authors (read under the target locks).
            $rows = $locks->items($ids, KhotabFamilyDeletionReview::COLUMNS);
            foreach ($ids as $id) {
                if (! isset($rows[$id])) {
                    throw new KhotabBulkDeletionStale;   // deleted since the review
                }
            }
            $locks->series(array_map(fn (object $r) => (int) $r->ser_id, $rows));
            $locks->groups(array_map(fn (object $r) => (int) $r->group_id, $rows));
            $locks->authors(array_map(fn (object $r) => (int) $r->author, $rows));

            // L5: the member rows, then the family row.
            [$members, $families] = $locks->familyMembers($ids);
            $family = $families[$familyId] ?? null;
            if ($family === null) {
                throw new KhotabBulkDeletionStale;
            }
            foreach ($ids as $id) {
                $member = $members[$id] ?? null;
                if ($member === null || (int) $member->family_id !== $familyId || $rows[$id]->time === null
                    || (int) $member->material_time !== (int) $rows[$id]->time) {
                    throw new KhotabBulkDeletionStale;
                }
            }

            // Authorization on the locked sections.
            foreach ($ids as $id) {
                if (! $this->access->canDelete($actor, (int) $rows[$id]->vedio === 1 ? 1 : 0)) {
                    throw new AuthorizationException;
                }
            }

            // Check phase — the first plain read, after every lock: the reviewed state and, for the whole family, the
            // member set (exact: the family's members change only under its row lock, which is held).
            $mirrors = $main->table('nuke_islamic_mirror')->whereIn('khid', $ids)->groupBy('khid')->selectRaw('khid, COUNT(*) AS n')->pluck('n', 'khid');
            $reviewed = (array) $payload['fingerprints'];
            foreach ($ids as $id) {
                if (! hash_equals((string) ($reviewed[$id] ?? ''), KhotabFamilyDeletionReview::fingerprint($rows[$id], (int) ($mirrors[$id] ?? 0)))) {
                    throw new KhotabBulkDeletionStale;
                }
            }
            if ($scope === KhotabFamilyDeletionReview::SCOPE_FAMILY) {
                $current = $main->table('khotab_material_family_members as m')
                    ->join('nuke_islamic_khotab as k', fn ($j) => $j->on('k.id', '=', 'm.khotab_id')->on('k.time', '=', 'm.material_time'))
                    ->where('m.family_id', $familyId)->orderBy('m.khotab_id')->pluck('m.khotab_id')->map(fn ($v) => (int) $v)->all();
                if ($current !== $ids) {
                    throw new KhotabBulkDeletionStale;
                }
            }

            // Writes — one target after another, the single delete's statements.
            $extra = ['bulk_id' => (string) $payload['bulk_id'], 'scope' => $scope];
            $removed = false;
            $route = null;
            foreach ($ids as $id) {
                $done = $this->deletion->delete($actor, $rows[$id], ['member' => $members[$id], 'family' => $family], $ip, $extra);
                $removed = $removed || $done['family_removed'];
                if ($id === (int) $payload['route_item']) {
                    $route = $done['result'];
                }
            }

            $this->audit->record($actor, 'bulk_del_item', 'khotab', 'family', $familyId, [
                'bulk_id' => (string) $payload['bulk_id'],
                'scope' => $scope,
                'confirmed_ids' => $ids,
                'deleted_ids' => $ids,
                'authors' => array_map(fn (int $id) => (int) $rows[$id]->author, $ids),
                'route_item' => (int) $payload['route_item'],
                'family_removed' => $removed,
            ], $ip);

            return ['deleted' => $ids, 'family_id' => $familyId, 'family_removed' => $removed, 'route' => $route];
        }, KhotabLockProtocol::ATTEMPTS);
    }
}
