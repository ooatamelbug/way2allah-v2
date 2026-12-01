<?php

namespace App\Domain\Admin\Actions\Mirrors;

use App\Domain\Admin\Actions\Khotab\KhotabAdditionalAuthorCopies;
use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\ArabicCount;
use App\Domain\Admin\Support\KhotabFamilyAccess;
use App\Domain\Admin\Support\KhotabLockProtocol;
use App\Domain\Admin\Support\KhotabStorableText;
use App\Domain\Content\Models\KhotabItem;
use App\Domain\Content\Models\Mirror;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Phase 5 — post-creation mirror addition to explicitly selected members of a Material Family (design §5, §7, §8;
 * D3, D7, D8, D10, D14, D17, D21, D33; invariants I-1, I-3, I-4).
 *
 * From the mirror page of a family member («المادة الحالية»), the admin selects the targets: any subset of the
 * eligible members, the current material included or not. Every selected material gets its own, independent mirror
 * through the shared {@see KhotabMirrorWriter} — the mirror page's columns and defaults, the parent's `mirror + 1` /
 * `lastmirror`, the existing pair of `add_mirror` audit rows with `source: family_bulk`, `family_id` and
 * `batch_targets`. No material, family or membership is created, and no existing mirror is changed. Nothing links
 * the new mirrors afterwards (I-1). A selection of exactly the current material is the ordinary single path
 * ({@see InsertKhotabMirrorAction}, `source: single`), chosen by the controller.
 *
 * **Nothing from the client is trusted.** The selected ids are only *candidates*; the family, membership, identity,
 * current author and permissions all come from the database:
 * 1. before the transaction — `khotab.addmirror`, the id list (integers, distinct, at least one, at most one per
 *    possible family member), and a plain discovery read of the candidates' member rows (no lock, no snapshot kept):
 *    the current material must be a member, and every target a member of the SAME family;
 * 2. one `main` transaction, retried on deadlocks (D17, {@see KhotabLockProtocol::ATTEMPTS}), never nested, in the
 *    canonical order — L1 the current material and every target (ascending) → L4 their current authors (ascending)
 *    → L5 their member rows (point locks by `khotab_id`), then the family row — all locking reads, before the first
 *    plain read (REPEATABLE READ);
 * 3. revalidation on the locked rows: every material still exists; each target is authorized on its locked section
 *    ({@see KhotabFamilyAccess}); every member row still belongs to that family with the material's identity
 *    (`material_time = time`), and the family row exists. Anything stale, forged, deleted, unrelated or unauthorized
 *    refuses the WHOLE operation — the selection is never silently reduced;
 * 4. the check phase (the first plain read): OLD's per-author duplicate rule for every selected target's CURRENT
 *    author, and the sequential rule — two selected targets with the same current author (after a reassignment)
 *    would refuse the second on the single page, so they are refused here, named. Every conflict is reported at
 *    once, on its target; nothing is written;
 * 5. the writes, ascending target id; any failure rolls back every mirror, counter and audit row (I-4).
 */
final class InsertKhotabFamilyMirrorAction
{
    private const STALE = 'إحدى المواد المختارة لم تعد ضمن المواد المرتبطة بهذه المادة أو لم تعد متاحة — لم يُحفظ شيء. حدّث الصفحة واختر من جديد.';

    public function __construct(
        private readonly AdminRecordAuthorizer $authorizer,
        private readonly KhotabFamilyAccess $access,
        private readonly KhotabMirrorWriter $writer,
    ) {}

    /** At most one target per possible member: the primary and its additional sheikhs. */
    public static function maxTargets(): int
    {
        return KhotabAdditionalAuthorCopies::max() + 1;
    }

    /**
     * @param  array{link: string, comment?: string|null, linksize_mb?: mixed, vedio: int|string, backupme?: mixed}  $data
     * @param  list<mixed>  $targets  the selected material ids, as submitted
     * @return list<Mirror> one new mirror per target, ascending target id
     *
     * @throws ValidationException a refused selection or duplicate conflicts (nothing written)
     * @throws AuthorizationException a target the admin may not add a mirror to (nothing written)
     * @throws KhotabMirrorTargetMissing the current material no longer exists (nothing written)
     */
    public function execute(AdminUser $actor, KhotabItem $current, array $data, array $targets, ?string $ip = null): array
    {
        $this->authorizer->authorize($actor, 'khotab.addmirror');
        $this->writer->assertSupportedLinks(['link' => (string) $data['link']]);   // D36
        KhotabStorableText::assert(['comment' => ['nuke_islamic_mirror', 'comment', $data['comment'] ?? null, KhotabStorableText::MIRROR_COMMENT]]);   // D37
        $targets = self::targets($targets);
        $currentId = (int) $current->id;
        $all = array_values(array_unique([$currentId, ...$targets]));
        sort($all);

        $main = DB::connection('main');
        if ($main->transactionLevel() > 0) {
            throw new LogicException('Khotab family mirror insertion must not run inside an open transaction on `main`.');
        }

        // Discovery (outside the transaction): which candidates have a member row, and in which family. Member rows
        // of an existing material only ever disappear (its delete, under its L1 lock), so this is revalidated below.
        $discovered = $main->table('khotab_material_family_members')->whereIn('khotab_id', $all)->pluck('family_id', 'khotab_id')
            ->map(fn ($id) => (int) $id)->all();
        $familyId = $discovered[$currentId] ?? null;
        if ($familyId === null) {
            throw self::refused('هذه المادة لم تعد ضمن مواد مرتبطة — لم يُحفظ شيء.');
        }
        foreach ($targets as $id) {
            if (($discovered[$id] ?? null) !== $familyId) {
                throw self::refused(self::STALE);
            }
        }

        $link = (string) $data['link'];
        $columns = KhotabMirrorWriter::columns($data);

        return $main->transaction(function () use ($actor, $ip, $targets, $currentId, $all, $familyId, $link, $columns) {
            $locks = KhotabLockProtocol::begin();

            // L1 — the current material and every target, ascending; their section, author and identity under lock.
            $rows = $locks->items($all, ['id', 'author', 'vedio', 'time']);
            if (! isset($rows[$currentId])) {
                throw new KhotabMirrorTargetMissing($currentId);   // D21: the page's material is gone
            }
            foreach ($targets as $id) {
                if (! isset($rows[$id])) {
                    throw self::refused(self::STALE);             // D21: a deleted target fails the whole operation
                }
            }

            // Authorization on the locked sections (authoritative; the page's own check was only a fast failure).
            foreach ($targets as $id) {
                $vedio = (int) $rows[$id]->vedio === 1 ? 1 : 0;
                $allowed = $id === $currentId ? $this->access->canAddMirrorHere($actor, $vedio) : $this->access->canAddMirror($actor, $vedio);
                if (! $allowed) {
                    throw new AuthorizationException;
                }
            }

            // L4 — the CURRENT author of every target (read under its material lock), ascending.
            $authorOf = [];
            foreach ($targets as $id) {
                $authorOf[$id] = (int) ($rows[$id]->author ?? 0);
            }
            $authors = $locks->authors(array_values(array_unique($authorOf)), ['id', 'prename', 'name']);

            // L5 — the member rows (point locks, discovered above), then the family row.
            [$members, $families] = $locks->familyMembers($all);
            if (! isset($families[$familyId])) {
                throw self::refused(self::STALE);
            }
            foreach ($all as $id) {
                $member = $members[$id] ?? null;
                if ($member === null || (int) $member->family_id !== $familyId || $rows[$id]->time === null
                    || (int) $member->material_time !== (int) $rows[$id]->time) {
                    throw self::refused($id === $currentId ? 'هذه المادة لم تعد ضمن مواد مرتبطة — لم يُحفظ شيء.' : self::STALE);
                }
            }

            // Check phase — the first plain read, after every lock: every conflict, on its target.
            $errors = [];
            $byAuthor = [];
            foreach ($authorOf as $id => $authorId) {
                $byAuthor[$authorId][] = $id;
            }
            foreach ($byAuthor as $authorId => $ids) {
                $row = $authors[$authorId] ?? null;
                $name = $row === null ? '#'.$authorId : trim(((string) $row->prename).' '.((string) $row->name));
                if (count($ids) > 1) {
                    $list = '#'.implode(' و#', $ids);
                    $message = (count($ids) === 2 ? 'المادتان ' : 'المواد ').$list.' للداعية نفسه ('.$name.') — قاعدة التكرار الحالية تمنع تكرار الوصلة لدى الداعية، فاختر واحدة منها فقط.';
                    foreach ($ids as $id) {
                        $errors['target.'.$id][] = $message;
                    }
                }
                $existing = $this->writer->existingForAuthor($authorId, $link);
                if ($existing !== null) {
                    foreach ($ids as $id) {
                        $errors['target.'.$id][] = 'المادة #'.$id.': هذه الوصلة مضافة بالفعل لدى '.$name.' (المادة #'.$existing->khid.'، الوصلة #'.$existing->id.').';
                    }
                }
            }
            if ($errors !== []) {
                ksort($errors, SORT_NATURAL);
                throw ValidationException::withMessages(['link' => 'لم تُضف الوصلة إلى أي مادة — صحّح اختيار المواد المعلّمة أو الوصلة ثم أعد المحاولة.'] + $errors);
            }

            // Write phase — one independent mirror per target, ascending (D10, D33).
            $extra = ['source' => 'family_bulk', 'family_id' => $familyId, 'batch_targets' => $targets];
            $time = time();
            $mirrors = [];
            foreach ($targets as $id) {
                $mirrors[] = $this->writer->insert($actor, $id, $columns, $time, $ip, $extra);
            }

            return $mirrors;
        }, KhotabLockProtocol::ATTEMPTS);
    }

    /**
     * The success message of a committed family insertion.
     *
     * @param  list<Mirror>  $mirrors
     */
    public static function successMessage(array $mirrors): string
    {
        $parts = array_map(fn (Mirror $m) => '#'.(int) $m->khid.' (الوصلة #'.(int) $m->id.')', $mirrors);

        return 'تمت إضافة الوصلة البديلة إلى '.ArabicCount::genitive(count($mirrors), ArabicCount::MATERIAL).': '.implode('، ', $parts).'.';
    }

    /**
     * The submitted selection, never trusted: positive integers, no repeat, at least one, at most {@see maxTargets()}.
     *
     * @param  list<mixed>  $targets
     * @return list<int> ascending
     */
    private static function targets(array $targets): array
    {
        if ($targets === []) {
            throw self::refused('اختر مادة واحدة على الأقل لإضافة الوصلة إليها.');
        }
        $ids = [];
        foreach ($targets as $value) {
            if (! is_int($value) && ! (is_string($value) && preg_match('/^[1-9][0-9]{0,9}$/', $value) === 1)) {
                throw self::refused(self::STALE);
            }
            $id = (int) $value;
            if ($id < 1 || isset($ids[$id])) {
                throw self::refused($id < 1 ? self::STALE : 'تكررت إحدى المواد المختارة — لم يُحفظ شيء.');
            }
            $ids[$id] = $id;
        }
        if (count($ids) > self::maxTargets()) {
            throw self::refused('يمكن اختيار '.ArabicCount::nominative(self::maxTargets(), ArabicCount::MATERIAL).' على الأكثر.');
        }
        ksort($ids);

        return array_values($ids);
    }

    private static function refused(string $message): ValidationException
    {
        return ValidationException::withMessages(['targets' => $message]);
    }
}
