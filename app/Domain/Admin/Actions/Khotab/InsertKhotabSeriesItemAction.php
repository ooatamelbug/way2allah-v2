<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminAuditRecorder;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\Constraints\KhotabMediaTarget;
use App\Domain\Admin\Support\KhotabLockProtocol;
use App\Domain\Admin\Support\KhotabStorableText;
use App\Domain\Content\Models\Series;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «إضافة مادة» from a series page — OLD `KhotabInsertKhotab` →
 * `ConfirmInsertKhotab` (`modules/Khotab/admin/index.php:912-1175`,
 * production working copy).
 *
 * The series panel links with the series' author, id and media type; OLD
 * took the group from the series ({@see KhotabSeriesContext::groupId()}).
 *
 * Channel. OLD rendered the channel select enabled only for a series with no
 * group and no channel; otherwise it was `disabled` and never submitted
 * (stored 0). OLD then redirected to the series page, whose `Series()` ran
 * `UPDATE khotab SET channel_id = series.channel_id WHERE ser_id = X AND
 * channel_id = 0` on every view — so in OLD an item added to a series that
 * has a channel ends with the series' channel. That end result is written
 * here directly; the write-on-every-page-view itself is not reproduced.
 *
 * OLD's checks, in OLD's order: title under 3 or over 250 bytes refused; a
 * link already used by an item of the same author refused, naming it.
 *
 * Then OLD's writes, all reproduced: author `vedio`/`audio` + 1; the item row
 * (same columns as the group page, with `ser_id = X`, `group_id = G`);
 * the series' `count + 1, lastupdate`; the group's `count + 1, lastupdate`
 * when `G > 0`; `weight = id` when 0; with a location, the author, series and
 * group location counts (OLD's order); then the archive.org images.
 *
 * Corrections: authorized (`khotab.additem`; OLD's inert token was
 * `addkhotab`), one transaction with the audit row, the id taken from the
 * insert, and the image downloads restricted and bounded
 * ({@see KhotabArchiveImages}).
 *
 * Multi-author creation and the author-lock protocol (2026-11-25): the author
 * row(s) are locked before the duplicate-link check, and optional additional
 * sheikhs get independent standalone copies in the same transaction
 * ({@see KhotabAdditionalAuthorCopies}). Without additional sheikhs the item,
 * counters, audit row and messages are exactly as before.
 */
final class InsertKhotabSeriesItemAction
{
    public function __construct(
        private readonly AdminRecordAuthorizer $authorizer,
        private readonly AdminAuditRecorder $audit,
        private readonly KhotabLocationCounts $locations,
        private readonly KhotabArchiveImages $images,
        private readonly KhotabAdditionalAuthorCopies $copies,
        private readonly KhotabCreationMirrors $mirrors,
    ) {}

    /** Whether OLD's add-item form offered a channel choice for this series. */
    public static function channelSelectable(Series $series): bool
    {
        return (int) $series->group_id === 0 && (int) $series->channel_id === 0;
    }

    /**
     * @param  array<string, mixed>  $data  the validated form
     *
     * @throws ValidationException OLD's refusals, as field errors
     */
    public function execute(AdminUser $actor, Series $series, array $data, ?string $ip = null): KhotabItemCreation
    {
        $this->authorizer->authorize($actor, 'khotab.additem', $series);
        $additional = KhotabAdditionalAuthorCopies::requestedIds($data);
        $this->copies->authorize($actor, (int) $series->vedio, $additional);
        // Mirrors at creation (Phase 4B): khotab.addmirror for every new material, only when mirrors are posted.
        $mirrors = KhotabCreationMirrors::requested($data);
        $this->mirrors->authorize($actor, (int) $series->vedio, 1 + count($additional), $mirrors);
        $this->mirrors->assertStorable($mirrors);   // D36 / D37, before the transaction
        KhotabStorableText::assert(KhotabStorableText::materialFields($data));   // D37

        $title = (string) ($data['title'] ?? '');
        if (strlen(trim($title)) < 3) {
            throw ValidationException::withMessages(['title' => 'عنوان المادة قصير جدا .... تأكد من كتابة عنوان المادة كاملا']);
        }
        if (strlen($title) > 250) {
            throw ValidationException::withMessages(['title' => 'عفوا ... العنوان اكبر من الحد المسموح به بقاعدة البيانات']);
        }

        $link = trim((string) ($data['link'] ?? ''));

        [$id, $copies] = KhotabAdditionalAuthorCopies::transaction(function () use ($actor, $series, $data, $title, $link, $ip, $additional, $mirrors) {
            $main = DB::connection('main');
            $locks = KhotabLockProtocol::begin();
            $row = $locks->series([(int) $series->id], ['id', 'author_id', 'group_id', 'channel_id', 'vedio'])[(int) $series->id] ?? null;
            abort_if($row === null, 404);
            // D32: authorization revalidated on the LOCKED series' section — never the copy loaded before the transaction.
            $this->authorizeSection($actor, (int) $row->vedio, $additional, $mirrors);
            // The series' group (its count is written below) is locked BEFORE the authors — canonical order series →
            // group → authors (design §8, D19). Before, its lock came with the count update after the authors.
            $locks->groups([(int) $row->group_id]);

            // Author rows locked before the duplicate check (locking reads only so far — see KhotabAdditionalAuthorCopies).
            $locked = $this->copies->lockAuthors((int) $row->author_id, $additional, $locks);

            if ($additional === []) {
                $existing = $main->table('nuke_islamic_khotab')->where('link', $link)->where('author', $row->author_id)->first(['id', 'title']);
                if ($existing !== null) {
                    throw ValidationException::withMessages(['link' => 'هذه الوصلة مضافة بقاعدة بيانات الموقع في المادة : #'.$existing->id.' '.$existing->title]);
                }
            } else {
                $this->copies->assertSelectable((int) $row->author_id, $additional, $locked);
                $this->copies->assertLinkFree($link, (int) $row->author_id, $additional, $locked);
            }

            $authorId = isset($locked[(int) $row->author_id]) ? (int) $row->author_id : 0;
            if ($authorId < 1) {
                throw ValidationException::withMessages(['title' => 'الداعية غير موجود']);
            }

            // Mirror duplicates (Phase 4B): every selected author, after every lock — the same snapshot as the checks above.
            $this->mirrors->assertFree($mirrors, [$authorId, ...$additional], $locked);

            $groupId = KhotabSeriesContext::groupId((int) $row->group_id);
            $vedio = (int) $row->vedio;
            $channel = match (true) {
                (int) $row->channel_id > 0 => (int) $row->channel_id,
                (int) $row->group_id === 0 => max(0, (int) ($data['Channel'] ?? 0)),
                default => 0,
            };
            $location = (int) ($data['Location'] ?? 0);
            $size = (int) ($data['original_size'] ?? 0) > 0
                ? (int) $data['original_size']
                : (int) (1024 * 1024 * (float) ($data['size'] ?? 0));
            $now = time();

            $main->table('nuke_islamic_authors')->where('id', $authorId)
                ->update([$vedio === 1 ? 'vedio' : 'audio' => DB::raw(($vedio === 1 ? 'vedio' : 'audio').' + 1')]);

            $columns = [
                'title' => $title,
                'description' => (string) ($data['description'] ?? ''),
                'meta_keywords' => (string) ($data['meta_keywords'] ?? ''),
                'meta_description' => (string) ($data['meta_description'] ?? ''),
                'meta_index' => empty($data['meta_index']) ? 0 : 1,
                'meta_follow' => empty($data['meta_follow']) ? 0 : 1,
                'author' => $authorId,
                'link' => $link,
                'linksize' => $size,
                'time' => $now,
                'ser_id' => (int) $row->id,
                'group_id' => $groupId,
                'vedio' => $vedio,
                'notes' => (string) ($data['MoreInfo'] ?? ''),
                'down' => 2,
                'newslist' => (int) ($data['newslist'] ?? 0) === 1 ? 1 : 0,
                'fixed' => in_array($data['fixed'] ?? null, [1, '1', 'on'], true) ? 1 : 0,
                'channel_id' => $channel,
                'location_id' => $location,
                'lastmirror' => $now,
            ];
            $id = (int) $main->table('nuke_islamic_khotab')->insertGetId($columns);

            $main->table('nuke_islamic_series')->where('id', $row->id)
                ->update(['count' => DB::raw('count + 1'), 'lastupdate' => $now]);
            if ($groupId > 0) {
                $main->table('nuke_islamic_groups')->where('id', $groupId)
                    ->update(['count' => DB::raw('count + 1'), 'lastupdate' => $now]);
            }
            $main->table('nuke_islamic_khotab')->where('id', $id)->where('weight', 0)->update(['weight' => $id]);

            if ($location > 0) {
                $this->locations->update('author', $authorId, $location);
                $this->locations->update('series', (int) $row->id, $location);
                $this->locations->update('group', $groupId, $location);
            }

            // Material Family (Phase 3): the family row of a multi-author submission, so every add_item row names it.
            $familyId = $this->copies->openFamily($actor, $id, $additional);

            $this->audit->record($actor, 'add_item', 'khotab', 'item', $id, [
                'series_id' => (int) $row->id,
                'group_id' => $groupId,
                'author_id' => $authorId,
                'vedio' => $vedio,
                'channel_id' => $channel,
                'link' => $link,
                'linksize' => $size,
                'location_id' => $location,
                'title' => AuditText::digest($title),
            ] + KhotabMaterialFamilies::auditField($familyId), $ip);

            $copies = $this->copies->insert($actor, $columns, $id, $additional, $ip, $familyId);

            // Every submitted mirror on every new material, in order (Phase 4B, shared KhotabMirrorWriter).
            $this->mirrors->insert($actor, [$id, ...array_values($copies)], $mirrors, $familyId, time(), $ip);

            return [$id, $copies];
        });

        // OLD downloaded the images after its database writes, outside any
        // transaction; so do we, so a slow archive.org cannot hold row locks.
        $flags = $this->images->store($id, (string) ($data['archive_gif'] ?? ''), (string) ($data['archive_frame'] ?? ''));
        if ($flags !== []) {
            DB::connection('main')->table('nuke_islamic_khotab')->where('id', $id)->update($flags);
        }

        // D34: the mirror count of the summary comes from the committed operation (this line runs only after the commit).
        $result = $copies === [] ? new KhotabItemCreation($id) : $this->copies->finishImages($id, $flags, $copies, $data);

        return $result->withMirrors(count($mirrors));
    }

    /**
     * Every creation permission in the section `$vedio`: `khotab.additem` for the primary and each additional sheikh,
     * `khotab.addmirror` per new material when mirrors are submitted. Before the transaction on the loaded series (a
     * fast failure), and again inside it on the locked row (D32) — an AuthorizationException there rolls everything back.
     *
     * @param  list<int>  $additional
     * @param  list<array<string, mixed>>  $mirrors
     */
    private function authorizeSection(AdminUser $actor, int $vedio, array $additional, array $mirrors): void
    {
        $this->authorizer->authorize($actor, 'khotab.additem', new KhotabMediaTarget($vedio));
        $this->copies->authorize($actor, $vedio, $additional);
        $this->mirrors->authorize($actor, $vedio, 1 + count($additional), $mirrors);
    }
}
