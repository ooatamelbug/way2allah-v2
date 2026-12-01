<?php

namespace App\Domain\Content\Http\Controllers;

use App\Domain\Content\Models\Series;
use App\Domain\Content\Services\ContentListingService;
use App\Domain\Content\Support\Grx\KhotabGrxExport;
use App\Domain\Content\Support\Grx\KhotabGrxText;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Replaces `categories/downitems.php` (`khotab-series-{id}.grx` /
 * `khotab-series-{id}-{cat}.grx`, `.htaccess:226-227`) — a GetRight
 * download-manager playlist for one series' khotab items, optionally
 * filtered to one category.
 *
 * `$_GET['id']`/`$_GET['cat']` map directly to `{series}`/`{category}`
 * (URL segment order confirmed against `.htaccess:226`: `id=$1&cat=$2`).
 * The listing query is genuinely different from `khotabItemsByCategory()`
 * — no `vedio`/`group_id` filter, conditional category join — see
 * `ContentListingService::khotabLinksForSeriesDownload()`'s own docblock.
 *
 * `DownItems()` (`functions.php:713-747`) is reproduced:
 * - one `"URL: {link}\r\nFile: C:\Way2Allah\{folder}\{title}.{ext}.GetRight\r\n\r\n"`
 *   block per item, in query order, `$folder` = the series title with a
 *   literal trailing `\`;
 * - **output is encoded windows-1256, NOT UTF-8** — GetRight is a Windows
 *   program of this era; this contract is kept (ADR-GRX-01);
 * - `Content-Type: application/force-download`, `Content-Disposition:
 *   attachment; filename="Way2Allah-{series title}.grx"`.
 *
 * `Series::findOrFail()` provides the "nonexistent series" guard via a 404
 * (legacy's equivalent branch was unreachable).
 *
 * **GRX comprehensive fix (2026-11-28; ADR-GRX-01 – ADR-GRX-04,
 * docs/reports/grx-export-solution-design.md).** Legacy served an empty 200
 * body when a title held a character windows-1256 cannot represent; the
 * #53/#54 repairs replaced that with a controlled 500 for any character
 * outside their allowlist. The body is now built by
 * `App\Domain\Content\Support\Grx\KhotabGrxExport` (GRX-only classes):
 * the existing #53/#54 normalization runs unchanged first, so every title it
 * already made encodable keeps its bytes; only titles still unencodable get
 * the owner-approved character rules, and anything left becomes a visible
 * `_` with a structured, de-duplicated diagnostic — the export no longer
 * fails because of one character. Links, extensions, control characters
 * and Windows file / folder names are handled per field (URL encoding of
 * valid URLs only, no invented destinations, no dropped materials).
 *
 * The strict `iconv()` stays as a final guard; reaching it means a bug in
 * the representation, not data: logged (once per window) and answered with a
 * controlled 500, as before.
 */
class CategoryDownItemsController
{
    public function show(ContentListingService $listing, int $series, ?int $category = null): Response
    {
        $seriesModel = Series::findOrFail($series);

        $items = $listing->khotabLinksForSeriesDownload($series, $category);

        $export = new KhotabGrxExport;
        $content = $export->build($seriesModel->title, $series, $items);
        $export->diagnostics()->flush($series, $category);

        $body = @iconv('utf-8', 'windows-1256', $content);

        if ($body === false) {
            $export->diagnostics()->failure($series, $category, 'windows-1256 conversion failed after representation');

            abort(500);
        }

        return response($body, 200, [
            'Pragma' => 'public',
            'Expires' => '0',
            // Legacy sends 2 separate Cache-Control header lines
            // (header("Cache-Control: ...", false) — the 2nd call
            // deliberately does not replace the 1st). Combined into one
            // comma-joined value here, which HTTP treats as equivalent.
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0, private',
            'Content-Type' => 'application/force-download',
            'Content-Disposition' => self::disposition((string) $seriesModel->title, $series),
            'Content-Transfer-Encoding' => 'binary',
        ]);
    }

    /** Characters of the series title kept in the download file name (a browser shortens longer names anyway). */
    private const MAX_TITLE_CHARACTERS = 150;

    /**
     * ADR-GRX-04 C13 — RFC 6266 / RFC 8187 `Content-Disposition`, built by Symfony's `HeaderUtils::makeDisposition()`:
     * `filename*=utf-8''…` carries the Arabic name `Way2Allah-{series title}.grx`; `filename=` is an ASCII fallback for
     * clients without RFC 8187 support — the same name when the title is plain ASCII, otherwise `Way2Allah-{series
     * id}.grx` (OLD's own naming). The title is prepared like a GRX file name: control characters → space, the legacy
     * Windows clean-up (which also removes `/` and `\`), trailing dots / spaces dropped, at most 150 characters; an
     * empty result uses the series id. Only the header changes — the body stays Windows-1256.
     */
    private static function disposition(string $title, int $seriesId): string
    {
        $name = KhotabGrxExport::clean(KhotabGrxText::controlsToSpace($title));
        $name = rtrim(mb_substr(trim($name), 0, self::MAX_TITLE_CHARACTERS), ' .');
        $idName = 'Way2Allah-'.$seriesId.'.grx';

        if ($name === '') {
            return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $idName);
        }

        $unicode = 'Way2Allah-'.$name.'.grx';
        $ascii = preg_match('/^[\x20-\x7E]*$/', $unicode) && ! str_contains($unicode, '%') ? $unicode : $idName;

        return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $unicode, $ascii);
    }
}
