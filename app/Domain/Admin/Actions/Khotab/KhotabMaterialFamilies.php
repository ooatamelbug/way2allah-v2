<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminAuditRecorder;
use App\Domain\Admin\Support\KhotabLockProtocol;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Material Family writes (Phase 3, design §3.2–3.4, §10; D1, D2, D13, D26–D29). Every write runs inside the caller's
 * `main` transaction, so a family is created or changed together with its materials and audit rows, or not at all.
 * Nothing here touches another material, its mirrors, comments, files, counters or visibility (I-1, I-2).
 *
 * **Creation** ({@see open()}, {@see complete()}): only a multi-author creation has a family. The family row is
 * inserted before the primary's audit row (which carries its id); after the copies, every new material gets
 * exactly one member row — position 0 the primary, then the copies in creation order (ascending author id) — with
 * the identity and author **read back from the persisted rows**. An id already referenced by an old, invalid
 * membership (MySQL 5.7 can hand out an id again after a restart, D28) refuses the whole submission: the old row is
 * never deleted or overwritten, and the new material is never attached to the old family.
 *
 * **Single delete** ({@see discover()}, {@see leave()}): the deleted material's membership is removed only when it is
 * that material's verified membership (`material_time = time`). Then, under the family-row lock, the family row is
 * removed when no member row of any kind is left (D2). A row left by an external deletion keeps its family (D13):
 * nothing removes invalid memberships automatically. A family survives the deletion of its primary; its
 * `primary_khotab_id` stays as creation history and no member is promoted (D29).
 */
final class KhotabMaterialFamilies
{
    public function __construct(private readonly AdminAuditRecorder $audit) {}

    /** Inserts the family row of a multi-author creation (after the primary's insert); null for a single author. */
    public function open(AdminUser $actor, int $primaryId, array $additional): ?int
    {
        if ($additional === []) {
            return null;
        }

        return (int) DB::connection('main')->table('khotab_material_families')->insertGetId([
            'primary_khotab_id' => $primaryId,
            'created_by_admin_id' => (int) $actor->getKey(),
            'created_at' => time(),
        ]);
    }

    /**
     * The `family_id` audit field of a creation or deletion: present only when there is a family.
     *
     * @return array{family_id?: int}
     */
    public static function auditField(?int $familyId): array
    {
        return $familyId === null ? [] : ['family_id' => $familyId];
    }

    /**
     * Inserts one member row per new material and the `add_family` audit row.
     *
     * @param  array<int, int>  $copies  author id => item id, in creation order
     *
     * @throws ValidationException when a new id is already referenced by an old, invalid membership (nothing is saved)
     */
    public function complete(AdminUser $actor, int $familyId, int $primaryId, array $copies, ?string $ip): void
    {
        $main = DB::connection('main');
        $ids = [$primaryId, ...array_values($copies)];

        // The identity and author as stored (own uncommitted rows; read after every lock of the creation).
        $stored = $main->table('nuke_islamic_khotab')->whereIn('id', $ids)->get(['id', 'time', 'author'])->keyBy('id');
        foreach ($ids as $id) {
            $row = $stored->get($id);
            if ($row === null || $row->time === null || (int) $row->time < 0 || $row->author === null) {
                throw new LogicException("Khotab family: the new material #{$id} cannot be read back with its identity.");
            }
        }

        $stale = $main->table('khotab_material_family_members')->whereIn('khotab_id', $ids)->orderBy('khotab_id')->pluck('khotab_id')->all();
        if ($stale !== []) {
            throw self::idConflict(array_map('intval', $stale));
        }

        $now = time();
        $rows = [];
        foreach ($ids as $position => $id) {
            $rows[] = [
                'family_id' => $familyId,
                'khotab_id' => $id,
                'position' => $position,
                'material_time' => (int) $stored[$id]->time,
                'author_id_at_creation' => (int) $stored[$id]->author,
                'created_at' => $now,
            ];
        }
        try {
            $main->table('khotab_material_family_members')->insert($rows);
        } catch (UniqueConstraintViolationException $e) {
            // The unique key is the backstop for a row the check above could not see (a concurrent external write).
            throw self::idConflict($ids, $e);
        }

        $this->audit->record($actor, 'add_family', 'khotab', 'family', $familyId, [
            'primary' => $primaryId,
            'members' => $ids,
            'authors' => array_map(fn (int $id) => (int) $stored[$id]->author, $ids),
        ], $ip);
    }

    /**
     * Before the delete transaction (a plain read, no lock, no snapshot kept): does the material have a member row?
     * Stable for the transaction: member rows are inserted only with a new material, in its creation transaction,
     * and removed only by a delete of that material, which serializes on the material's row lock (L1).
     */
    public function discover(int $khotabId): bool
    {
        // The query builder, not the model: one indexed lookup on every delete, without booting an Eloquent model.
        return DB::connection('main')->table('khotab_material_family_members')->where('khotab_id', $khotabId)->exists();
    }

    /**
     * L5 of the single delete, taken after L1–L4 and before any plain read.
     *
     * @return array{member: ?object, family: ?object}
     */
    public function lock(KhotabLockProtocol $locks, int $khotabId): array
    {
        [$members, $families] = $locks->familyMembers([$khotabId]);
        $member = $members[$khotabId] ?? null;

        return ['member' => $member, 'family' => $member === null ? null : ($families[(int) $member->family_id] ?? null)];
    }

    /**
     * Removes the deleted material's verified membership, then the family if no member row is left (D2, D13).
     *
     * @param  array{member: ?object, family: ?object}  $locked  {@see lock()}
     * @param  object  $material  the locked material row (`id`, `time`)
     * @return array{family_id: ?int, family_removed: bool} family_id null = no verified membership, nothing changed
     */
    public function leave(array $locked, object $material): array
    {
        $member = $locked['member'];
        $family = $locked['family'];
        if ($member === null || $material->time === null || (int) $member->material_time !== (int) $material->time
            || (int) $member->khotab_id !== (int) $material->id) {
            // No membership, or a row left for an earlier material with this id: not this material's — kept (D13).
            return ['family_id' => null, 'family_removed' => false];
        }

        $main = DB::connection('main');
        $main->table('khotab_material_family_members')->where('id', $member->id)->delete();

        $familyId = (int) $member->family_id;
        if ($family === null) {
            return ['family_id' => $familyId, 'family_removed' => false];
        }

        // Consistent read after every lock; exact because the family's member set changes only under its row lock.
        if ($main->table('khotab_material_family_members')->where('family_id', $familyId)->exists()) {
            return ['family_id' => $familyId, 'family_removed' => false];
        }

        $main->table('khotab_material_families')->where('id', $familyId)->delete();

        return ['family_id' => $familyId, 'family_removed' => true];
    }

    /** The `del_family` audit row of an empty family removed by a single delete. */
    public function recordRemoval(AdminUser $actor, int $familyId, int $khotabId, ?string $ip): void
    {
        $this->audit->record($actor, 'del_family', 'khotab', 'family', $familyId, ['item_id' => $khotabId], $ip);
    }

    /** @param list<int> $ids */
    private static function idConflict(array $ids, ?\Throwable $previous = null): ValidationException
    {
        $e = ValidationException::withMessages(['additional_authors' => 'تعذّر إنشاء المواد للدعاة المشاركين: رقم المادة الجديد (#'.implode('، #', $ids)
            .') ما زال مسجّلًا في عائلة مواد قديمة غير صالحة. لم يُحفظ أي شيء — أعد الإرسال ليُعطى رقم جديد.']);
        if ($previous !== null) {
            report($previous);
        }

        return $e;
    }
}
