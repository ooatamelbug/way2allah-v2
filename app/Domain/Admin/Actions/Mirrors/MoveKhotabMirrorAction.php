<?php

namespace App\Domain\Admin\Actions\Mirrors;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminAuditRecorder;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\KhotabLockProtocol;
use App\Domain\Content\Models\KhotabItem;
use App\Domain\Content\Models\Mirror;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase 1 — Khotab mirror re-parent. Replaces OLD `MoveMirror`
 * (`modules/Khotab/admin/index.php:342-372`). Khotab only — Anasheed never
 * had a move operation.
 *
 * **Permission is `khotab.editmirror`**, exactly the token OLD checked
 * (`GreenZone('editmirror')`, `:346`). No `movemirror` permission exists
 * (plan correction 4).
 *
 * OLD's three statements, now one transaction: `SET khid = target`,
 * `target.mirror + 1`, `old_parent.mirror - 1`. `lastmirror` is touched on
 * neither parent — OLD did not, and a move is not a new mirror. No
 * duplicate check (OLD had none here).
 *
 * The two-step interaction OLD implemented as a domain-wide cookie holding
 * a serialized database row (`MirrorMove`, `modules/Khotab/index.php:1855-1866`)
 * is kept as an interaction — pick here, place on the target item's page —
 * but its state is a mirror id in the Laravel session, held by the
 * controller. This action needs no clipboard at all: it takes the mirror
 * and the target explicitly (3E.1 I-11).
 *
 * **Both sections** (owner decision 2026-11-21): the move is authorized as
 * `khotab.editmirror` on the mirror (its current item's audio / video
 * section) AND on the target item (the section it is moved into), through
 * the same AdminRecordAuthorizer / KhotabMediaScopeConstraint every Khotab
 * mirror operation uses. OLD's `MoveMirror` checked no section at all; the
 * route's `admin.khotab-media` middleware sees only `{mirror}`, so the
 * target is checked here, before anything is written, on every path.
 *
 * Orphan-safe: a mirror whose current parent no longer exists can be moved
 * onto a real item, which is the only way OLD could ever rescue one. The
 * source decrement is simply skipped.
 *
 * Concurrency (Material Family design §8, D17 / D19, 2026-11-28): the mirror,
 * then both parent materials in ascending id order, are locked before the
 * counters change (before: target first, then the old parent, in data order);
 * retried on a deadlock. Statements and results are unchanged.
 *
 * Missing destination (D25, Phase 1C): a target material that no longer exists
 * is refused ({@see KhotabMirrorTargetMissing}) — before, the mirror was moved
 * onto it as an orphan. Existing orphan mirrors can still be rescued onto a
 * real material, as before.
 */
final class MoveKhotabMirrorAction
{
    public function __construct(
        private readonly AdminRecordAuthorizer $authorizer,
        private readonly AdminAuditRecorder $audit,
    ) {}

    public function execute(AdminUser $actor, Mirror $mirror, KhotabItem $target, ?string $ip = null): Mirror
    {
        $this->authorizer->authorize($actor, 'khotab.editmirror', $mirror);   // source section
        $this->authorizer->authorize($actor, 'khotab.editmirror', $target);   // destination section

        return DB::connection('main')->transaction(function () use ($actor, $mirror, $target, $ip) {
            $locks = KhotabLockProtocol::begin();
            /** @var Mirror $locked */
            $locked = $locks->acquire(KhotabLockProtocol::MIRRORS, fn () => Mirror::query()->whereKey($mirror->getKey())->lockForUpdate()->firstOrFail());

            $fromItemId = (int) $locked->khid;
            $toItemId = (int) $target->id;

            if ($fromItemId === $toItemId) {
                throw ValidationException::withMessages([
                    'target_item_id' => 'هذه الوصلة تابعة لهذه المادة بالفعل.',
                ]);
            }

            // Both parents locked in ascending id order before their counters change (Material Family design §8);
            // the locked rows answer whether the old parent still exists.
            $parents = $locks->items([$fromItemId, $toItemId]);
            // D25: the destination is revalidated under its lock — a material deleted since the page loaded gets no
            // mirror; nothing is written (the mirror keeps its material, no counter, no audit row).
            if (! isset($parents[$toItemId])) {
                throw new KhotabMirrorTargetMissing($toItemId, move: true);
            }
            $fromParentExists = $fromItemId > 0 && isset($parents[$fromItemId]);

            $locked->forceFill(['khid' => $toItemId])->save();

            MirrorParentCounter::increment('nuke_islamic_khotab', $toItemId);

            if ($fromParentExists) {
                MirrorParentCounter::decrement('nuke_islamic_khotab', $fromItemId);
            }

            $this->audit->record($actor, 'move_mirror', 'khotab', 'mirror', (int) $locked->id, [
                'from_item_id' => $fromItemId,
                'to_item_id' => $toItemId,
                'from_parent_missing' => ! $fromParentExists,
            ], $ip);

            return $locked;
        }, KhotabLockProtocol::ATTEMPTS);
    }
}
