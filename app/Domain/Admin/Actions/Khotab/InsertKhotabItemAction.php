<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminAuditRecorder;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\Constraints\KhotabMediaTarget;
use App\Domain\Admin\Support\KhotabLockProtocol;
use App\Domain\Admin\Support\KhotabStorableText;
use App\Domain\Content\Models\KhotabGroup;
use App\Domain\Content\Support\MediaPathResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * «إضافة مادة» from a group page — OLD `KhotabInsertKhotab` →
 * `ConfirmInsertKhotab` (`modules/Khotab/admin/index.php:911-1170`,
 * production working copy — the owner verified production = this file).
 *
 * From the group page the form fixes author, group (no series) and media
 * type. Its channel select is rendered `disabled` with the single option
 * «بدون قناة» and — unlike the series form — never re-enabled, so OLD always
 * stored `channel_id = 0` for an item added here, even in a group that has a
 * channel. Reproduced as OLD behaves.
 *
 * OLD's checks, in OLD's order: title shorter than 3 bytes, or longer than
 * 250 bytes, is refused (OLD measured with `strlen`, i.e. bytes); a link
 * already used by an item of the same author is refused, naming that item.
 *
 * Then OLD's writes, all reproduced:
 *
 * 1. author counter `vedio` or `audio` + 1;
 * 2. the `nuke_islamic_khotab` row — title, description, meta_keywords,
 *    meta_description, meta_index, meta_follow, author, link, linksize,
 *    time, ser_id (0), group_id, vedio, notes, down = 2, newslist, fixed,
 *    channel_id, location_id, lastmirror = time;
 *    `linksize` = `original_size` when archive.org supplied it, else
 *    `1024 * 1024 * size` (MB typed by hand);
 * 3. the group's `count + 1, lastupdate = time`;
 * 4. `weight = id` when the new row's weight is 0;
 * 5. with a location: update_author_location, then update_group_location;
 * 6. the archive.org animated GIF → `media/khotab_gifs/{id/1000}/{id}.gif`
 *    and `gif = 1`; the still frame → `media/khotab_frames/{id/1000}/{id}.jpg`
 *    and `frame = 1`.
 *
 * Corrections: authorized (`khotab.additem`; OLD's inert token was
 * `addkhotab`), the database writes and the audit row are one transaction,
 * the new id comes from the insert (OLD re-selected by link and time), and
 * the image downloads are bounded by a timeout and limited to archive.org
 * URLs — OLD fetched any URL posted in the hidden fields. A failed image
 * download leaves `gif`/`frame` at 0 (OLD would `die()` half-way).
 *
 * Multi-author creation and the author-lock protocol (2026-11-25): the author
 * row(s) are locked before the duplicate-link check, and optional additional
 * sheikhs get independent standalone copies in the same transaction
 * ({@see KhotabAdditionalAuthorCopies}). Without additional sheikhs the item,
 * counters, audit row and messages are exactly as before.
 */
final class InsertKhotabItemAction
{
    private const ARCHIVE_HOST = '/(^|\.)archive\.org$/i';

    public function __construct(
        private readonly AdminRecordAuthorizer $authorizer,
        private readonly AdminAuditRecorder $audit,
        private readonly KhotabLocationCounts $locations,
        private readonly KhotabAdditionalAuthorCopies $copies,
        private readonly KhotabCreationMirrors $mirrors,
    ) {}

    /**
     * @param  array<string, mixed>  $data  the validated form
     *
     * @throws ValidationException OLD's refusals, as field errors
     */
    public function execute(AdminUser $actor, KhotabGroup $group, array $data, ?string $ip = null): KhotabItemCreation
    {
        $this->authorizer->authorize($actor, 'khotab.additem', $group);
        $additional = KhotabAdditionalAuthorCopies::requestedIds($data);
        $this->copies->authorize($actor, (int) $group->vedio, $additional);
        // Mirrors at creation (Phase 4B): khotab.addmirror for every new material, only when mirrors are posted.
        $mirrors = KhotabCreationMirrors::requested($data);
        $this->mirrors->authorize($actor, (int) $group->vedio, 1 + count($additional), $mirrors);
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

        [$id, $copies] = KhotabAdditionalAuthorCopies::transaction(function () use ($actor, $group, $data, $title, $link, $ip, $additional, $mirrors) {
            $main = DB::connection('main');
            $locks = KhotabLockProtocol::begin();
            $row = $locks->groups([(int) $group->id], ['id', 'author_id', 'vedio'])[(int) $group->id] ?? null;
            abort_if($row === null, 404);
            // D32: authorization revalidated on the LOCKED group's section — never the copy loaded before the transaction.
            $this->authorizeSection($actor, (int) $row->vedio, $additional, $mirrors);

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

            $vedio = (int) $row->vedio;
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
                'ser_id' => 0,
                'group_id' => (int) $row->id,
                'vedio' => $vedio,
                'notes' => (string) ($data['MoreInfo'] ?? ''),
                'down' => 2,
                'newslist' => (int) ($data['newslist'] ?? 0) === 1 ? 1 : 0,
                'fixed' => in_array($data['fixed'] ?? null, [1, '1', 'on'], true) ? 1 : 0,
                'channel_id' => 0,
                'location_id' => $location,
                'lastmirror' => $now,
            ];
            $id = (int) $main->table('nuke_islamic_khotab')->insertGetId($columns);

            $main->table('nuke_islamic_groups')->where('id', $row->id)
                ->update(['count' => DB::raw('count + 1'), 'lastupdate' => $now]);
            $main->table('nuke_islamic_khotab')->where('id', $id)->where('weight', 0)->update(['weight' => $id]);

            if ($location > 0) {
                $this->locations->update('author', $authorId, $location);
                $this->locations->update('group', (int) $row->id, $location);
            }

            // Material Family (Phase 3): the family row of a multi-author submission, so every add_item row names it.
            $familyId = $this->copies->openFamily($actor, $id, $additional);

            $this->audit->record($actor, 'add_item', 'khotab', 'item', $id, [
                'group_id' => (int) $row->id,
                'author_id' => $authorId,
                'vedio' => $vedio,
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
        $flags = [];
        if ($this->download((string) ($data['archive_gif'] ?? ''), MediaPathResolver::path('khotab_gifs', $id, 'gif'))) {
            $flags['gif'] = 1;
        }
        if ($this->download((string) ($data['archive_frame'] ?? ''), MediaPathResolver::path('khotab_frames', $id, 'jpg'))) {
            $flags['frame'] = 1;
        }
        if ($flags !== []) {
            DB::connection('main')->table('nuke_islamic_khotab')->where('id', $id)->update($flags);
        }

        // D34: the mirror count of the summary comes from the committed operation (this line runs only after the commit).
        $result = $copies === [] ? new KhotabItemCreation($id) : $this->copies->finishImages($id, $flags, $copies, $data);

        return $result->withMirrors(count($mirrors));
    }

    /**
     * Every creation permission in the section `$vedio`: `khotab.additem` for the primary and each additional sheikh,
     * `khotab.addmirror` per new material when mirrors are submitted. Before the transaction on the loaded group (a fast
     * failure), and again inside it on the locked row (D32) — an AuthorizationException there rolls everything back.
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

    /** @param string $relative `media/…` as MediaPathResolver builds it */
    private function download(string $url, string $relative): bool
    {
        if ($url === '' || ! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)
            || preg_match(self::ARCHIVE_HOST, (string) parse_url($url, PHP_URL_HOST)) !== 1) {
            return false;
        }

        try {
            $response = Http::timeout(max(1, (int) config('admin_khotab.archive_timeout', 20)))->get($url);
        } catch (Throwable) {
            return false;
        }

        if (! $response->successful() || $response->body() === '') {
            return false;
        }

        $path = rtrim((string) config('admin_khotab.media_root'), '/').'/'.substr($relative, strlen('media/'));
        $directory = dirname($path);

        if (! is_dir($directory) && ! @mkdir($directory, 0775, true) && ! is_dir($directory)) {
            return false;
        }

        return file_put_contents($path, $response->body()) !== false;
    }
}
