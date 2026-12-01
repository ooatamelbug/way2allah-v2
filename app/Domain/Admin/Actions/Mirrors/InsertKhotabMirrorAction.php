<?php

namespace App\Domain\Admin\Actions\Mirrors;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\Constraints\KhotabMediaTarget;
use App\Domain\Admin\Support\KhotabLockProtocol;
use App\Domain\Admin\Support\KhotabStorableText;
use App\Domain\Content\Models\KhotabItem;
use App\Domain\Content\Models\Mirror;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phase 1 — Khotab mirror insert. Replaces OLD `ConfirmInsertMirror`
 * (`modules/Khotab/admin/index.php:471-545`).
 *
 * Writes exactly the columns OLD wrote — `khid`, `link`, `comment`,
 * `linksize`, `vedio`, `backupme`, `time` — and nothing else. Every
 * quality/backup column (`down`, `trial`, `online`, `percent`,
 * `checktime`, `booking`, `downloader`, `hits`) is left to its table
 * default, as OLD left it (3E.1 invariants I-6, I-7, I-9). In production
 * that default is `down = 2, trial = 0`, so a new mirror is immediately
 * backup-eligible — that is intended, and setting any of those columns
 * here would silently change backup enrolment.
 *
 * **Concurrency (D9, Material Family design §8, 2026-11-28).** The duplicate
 * guard used to be the transaction's first statement, a plain read without
 * any lock, so two identical submissions could both pass it. The insert now
 * follows {@see KhotabLockProtocol}: the material row (L1), re-reading its
 * current author, then that author's row (L4), and only then the guard — the
 * first plain read, so it sees every mirror committed before the locks. Two
 * submissions for the same author now run one after the other and the
 * second is refused. Columns, counters, audit rows, messages and the
 * duplicate rule itself are unchanged; the transaction is retried on a
 * deadlock (D17).
 *
 * **Missing material (D21, Phase 1B).** The material is revalidated under its
 * lock: if it no longer exists the insert is refused
 * ({@see KhotabMirrorTargetMissing}) and nothing is written — before, the
 * mirror was inserted as an orphan. Existing orphan mirrors are not touched.
 *
 * **Shared writer (Phase 4A, D30, 2026-11-29).** The duplicate query, the row, the parent counter and the two audit
 * rows are now written by {@see KhotabMirrorWriter}, shared with mirrors at material creation; this action keeps
 * what is the caller's: authorization, the transaction and the locks. Statements and results are unchanged.
 *
 * **Audit source (D33, 2026-11-29).** Both audit rows now carry `source: single` — the one approved change to this
 * path's results; creation writes `creation`, the family path `family_bulk`.
 */
final class InsertKhotabMirrorAction
{
    public function __construct(
        private readonly AdminRecordAuthorizer $authorizer,
        private readonly KhotabMirrorWriter $writer,
    ) {}

    /**
     * @param  array{link: string, comment?: string|null, linksize_mb?: mixed, vedio: int|string, backupme?: mixed}  $data
     */
    public function execute(AdminUser $actor, KhotabItem $item, array $data, ?string $ip = null): Mirror
    {
        $this->authorizer->authorize($actor, 'khotab.addmirror', $item);
        // D36: a link the column cannot store is refused here, before the duplicate query could fail on it.
        $this->writer->assertSupportedLinks(['link' => (string) $data['link']]);
        KhotabStorableText::assert(['comment' => ['nuke_islamic_mirror', 'comment', $data['comment'] ?? null, KhotabStorableText::MIRROR_COMMENT]]);   // D37

        return DB::connection('main')->transaction(function () use ($actor, $item, $data, $ip) {
            $link = (string) $data['link'];

            $locks = KhotabLockProtocol::begin();
            $row = $locks->items([(int) $item->id], ['id', 'author', 'vedio'])[(int) $item->id] ?? null;
            // D21: a material deleted since the page loaded gets no mirror — nothing is written, no counter, no audit.
            if ($row === null) {
                throw new KhotabMirrorTargetMissing((int) $item->id);
            }
            // Re-authorized on the locked row's section, and the CURRENT author (read under the material lock — a
            // concurrent move cannot change it any more) scopes the duplicate guard.
            $this->authorizer->authorize($actor, 'khotab.addmirror', new KhotabMediaTarget((int) $row->vedio));
            $authorId = (int) ($row->author ?? 0);
            $locks->authors([$authorId]);

            // OLD's duplicate guard, scoped by the current author — the first plain read, after every lock.
            $existing = $this->writer->existingForAuthor($authorId, $link);
            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'link' => "هذه الوصلة مضافة بقاعدة بيانات الموقع في المادة #{$existing->khid} (الوصلة #{$existing->id}).",
                ]);
            }

            // Row, parent counter and the dual audit rows — the shared writer (Phase 4A); D33: both rows say `source: single`.
            $mirror = $this->writer->insert($actor, (int) $item->id, KhotabMirrorWriter::columns($data), time(), $ip, ['source' => 'single']);

            return $mirror;
        }, KhotabLockProtocol::ATTEMPTS);
    }
}
