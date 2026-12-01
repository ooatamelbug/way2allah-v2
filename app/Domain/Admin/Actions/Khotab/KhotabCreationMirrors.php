<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Actions\Mirrors\KhotabMirrorWriter;
use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\Constraints\KhotabMediaTarget;
use App\Domain\Admin\Support\KhotabStorableText;
use Illuminate\Validation\ValidationException;

/**
 * Phase 4B — mirrors at material creation (design §4; D4, D5, D6, D10, D12). Shared by the three creation flows
 * (author, group, series), single- and multi-author, inside their existing transaction.
 *
 * Every submitted mirror is written, in the submitted order, to **every** new material — the primary, then the copies
 * in creation order — through the shared {@see KhotabMirrorWriter}: its own row, the material's `mirror + 1` /
 * `lastmirror`, and the existing pair of `add_mirror` audit rows (D10), whose metadata also carries
 * `source: creation` and, for a multi-author creation, `family_id`. The rows are independent: nothing links or
 * synchronises them afterwards (I-1).
 *
 * Responsibilities (as the writer's contract asks of its callers):
 * - **authorization** — {@see authorize()}: `khotab.addmirror` once per new material, in the creation's section,
 *   only when mirrors are submitted (the form hides the section without it; a tampered request is refused);
 * - **transaction and locks** — the creation flow's own: one `main` transaction, retried on deadlocks, with every
 *   author row locked (L4) before the first plain read; no further lock is needed (the new materials are the
 *   transaction's own rows, and every Laravel mirror insert locks the author whose rule it checks);
 * - **duplicates** — {@see assertFree()}, after the locks: OLD's per-author rule for every selected author (one
 *   query per author), plus no link twice in one submission (D31: both compared by the database, under the link
 *   column's collation); a mirror equal to the material's own link is allowed
 *   (D6). Every conflict is reported; the whole creation is refused and nothing is written.
 */
final class KhotabCreationMirrors
{
    /** D5: mirrors per creation submission. */
    public const MAX = 10;

    public function __construct(
        private readonly AdminRecordAuthorizer $authorizer,
        private readonly KhotabMirrorWriter $writer,
    ) {}

    /**
     * The validated mirror rows as mirror columns, in the submitted order.
     *
     * @param  array<string, mixed>  $data  the validated form
     * @return list<array{link: string, comment: string, linksize: int, vedio: int, backupme: int}>
     */
    public static function requested(array $data): array
    {
        return array_values(array_map(fn (array $row) => KhotabMirrorWriter::columns($row), (array) ($data['mirrors'] ?? [])));
    }

    /** D4: whether the creation form shows the mirror section (the server still authorizes every submission). */
    public function allowedFor(AdminUser $actor, int $vedio): bool
    {
        return $this->authorizer->allows($actor, 'khotab.addmirror', new KhotabMediaTarget($vedio));
    }

    /**
     * `khotab.addmirror` for every material the mirrors are written to, in the section they are created in.
     *
     * @param  list<array<string, mixed>>  $mirrors
     */
    public function authorize(AdminUser $actor, int $vedio, int $materials, array $mirrors): void
    {
        if ($mirrors === []) {
            return;
        }
        if (count($mirrors) > self::MAX) {   // the request enforces it too; the action never trusts its caller
            throw ValidationException::withMessages(['mirrors' => 'يمكن إضافة '.self::MAX.' وصلات بديلة على الأكثر مع المادة.']);
        }
        for ($i = 0; $i < $materials; $i++) {
            $this->authorizer->authorize($actor, 'khotab.addmirror', new KhotabMediaTarget($vedio));
        }

    }

    /**
     * D36 — before the transaction: every row's link must be storable in the `utf8` link column as submitted (no 4-byte
     * characters), refused on its own row, so OLD's duplicate query never fails on it.
     *
     * @param  list<array{link: string, comment?: string|null}>  $mirrors
     */
    public function assertStorable(array $mirrors): void
    {
        $links = [];
        $comments = [];
        foreach ($mirrors as $i => $mirror) {
            $links["mirrors.{$i}.link"] = (string) $mirror['link'];
            // D37: the comment column is `utf8` as well.
            $comments["mirrors.{$i}.comment"] = ['nuke_islamic_mirror', 'comment', $mirror['comment'] ?? null, KhotabStorableText::MIRROR_COMMENT];
        }
        $this->writer->assertSupportedLinks($links);
        KhotabStorableText::assert($comments);
    }

    /**
     * Inside the creation transaction, after every lock: refuses the submission if any mirror link is repeated in it
     * or already exists for any of the authors (OLD's per-author rule), naming every conflict on its row.
     *
     * @param  list<array{link: string}>  $mirrors
     * @param  list<int>  $authorIds  primary first, then the additional authors
     * @param  array<int, object>  $locked  the locked author rows (for the names)
     */
    public function assertFree(array $mirrors, array $authorIds, array $locked): void
    {
        if ($mirrors === []) {
            return;
        }

        $links = array_map(fn (array $m) => (string) $m['link'], $mirrors);
        $errors = [];
        // D31: a row repeating an earlier row — decided by the database under the link column's collation, exactly as
        // the per-author rule below compares a submitted link with a stored one.
        foreach ($this->writer->repeatedLinks($links) as $i => $first) {
            $errors["mirrors.{$i}.link"][] = 'هذه الوصلة مكررة في النموذج (هي نفسها الوصلة البديلة رقم '.($first + 1).').';
        }

        $conflicts = [];
        foreach ($authorIds as $authorId) {
            $existing = $this->writer->existingForAuthorLinks($authorId, $links);
            if ($existing === []) {
                continue;
            }
            $row = $locked[$authorId] ?? null;
            $name = $row === null ? '#'.$authorId : trim(((string) $row->prename).' '.((string) $row->name));
            // Every submitted row each existing mirror equals — the same database comparison (D31).
            $mapped = [];
            foreach ($this->writer->equalLinks(array_map(fn (object $e) => (string) $e->link, $existing), $links) as [$e, $i]) {
                $conflicts[$i][] = $name.' (المادة #'.$existing[$e]->khid.'، الوصلة #'.$existing[$e]->id.')';
                $mapped[$e] = true;
            }
            foreach ($existing as $e => $hit) {
                if (! isset($mapped[$e])) {   // never expected (one comparison); refused rather than written
                    $errors['mirrors'][] = 'وصلة بديلة مطابقة مضافة بالفعل لدى '.$name.' (المادة #'.$hit->khid.'، الوصلة #'.$hit->id.').';
                }
            }
        }
        foreach ($conflicts as $i => $where) {
            $errors["mirrors.{$i}.link"][] = 'هذه الوصلة البديلة مضافة بالفعل لدى: '.implode('، ', array_unique($where));
        }

        if ($errors !== []) {
            ksort($errors, SORT_NATURAL);
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Writes every mirror to every new material, in order, inside the creation transaction.
     *
     * @param  list<int>  $materialIds  primary first, then the copies in creation order
     * @param  list<array{link: string, comment: string, linksize: int, vedio: int, backupme: int}>  $mirrors
     * @return int the number of mirror rows written
     */
    public function insert(AdminUser $actor, array $materialIds, array $mirrors, ?int $familyId, int $time, ?string $ip): int
    {
        $extra = ['source' => 'creation'] + KhotabMaterialFamilies::auditField($familyId);
        $written = 0;
        foreach ($materialIds as $khid) {
            foreach ($mirrors as $columns) {
                $this->writer->insert($actor, $khid, $columns, $time, $ip, $extra);
                $written++;
            }
        }

        return $written;
    }
}
