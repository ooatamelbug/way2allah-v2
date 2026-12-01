<?php

namespace App\Domain\Content\Support\Grx;

use App\Support\Media\ArchiveOrgLink;

/**
 * The `URL:` line and the file extension of one material in a `khotab-series` `.grx` file (ADR-GRX-03; ADR-GRX-04
 * C5, C10; docs/reports/grx-export-solution-design.md §15–§16). GRX export only: the stored link, the individual
 * download and every other feature are untouched.
 *
 * - **Valid URL** (absolute http(s), ASCII host): leading/trailing whitespace trimmed (P3); in the path and query,
 *   every byte ≥ 0x80 written as UTF-8 `%XX` (P1, P2), each literal space written as `%20` (P4 — a space is not a
 *   legal URI character, `%20` is its only meaning-preserving form, and the host, being validated as letters /
 *   digits / dots / hyphens, never contains one), control characters written as `%XX` (parser safety). Nothing else
 *   changes: existing `%XX` (no double encoding — `%` itself is never encoded), `[ ]` and every other reserved
 *   delimiter (P5), scheme, host and the fragment keep their bytes.
 * - **Retired archive.org storage node** (ADR-GRX-03 addendum, solution design §20): a usable, unsigned
 *   `http(s)://ia{n}.us.archive.org/{n}/items/{item}/{file…}` link without query, fragment, port or user information
 *   is written as `https://archive.org/download/{item}/{file…}` — the archive.org address that resolves the same
 *   item / file to a live node, as OLD's GRX (through `fix_archive_links()`) and the individual download (F05-1)
 *   already do. Built by the shared `ArchiveOrgLink::normalize()` (unchanged), accepted only if its result is exactly
 *   that address with the item and file bytes untouched; otherwise the link is kept. In memory only — the stored link
 *   is never changed, and the destination stays archive.org (never the Way2Allah proxy).
 * - **Signature-sensitive URL** (best-effort detection of common signing parameters — not a guarantee): trimmed
 *   only; if it still cannot be written in Windows-1256 it is handled like an invalid value, with a diagnostic.
 * - **Not a usable URL** (empty, free text, relative path, malformed host, …): written as text exactly as stored,
 *   except control characters (→ space) and characters Windows-1256 cannot hold (→ visible `_`, diagnostic). It is
 *   never repaired, replaced or dropped — the record and its order are kept (C5).
 */
final class KhotabGrxLink
{
    /** Query parameter names that commonly carry a signature (S3, GCS, CloudFront, Azure SAS, CDN tokens). */
    private const SIGNATURE_PARAMETERS = [
        'x-amz-signature', 'x-amz-credential', 'x-amz-security-token', 'x-goog-signature', 'x-goog-credential',
        'googleaccessid', 'signature', 'policy', 'key-pair-id', 'sig', 'token', 'hdnts', '__token__', 'hmac',
    ];

    /** Retired archive.org storage-node host (`ia601503.us.archive.org`, …). */
    private const STORAGE_NODE_HOST = '/^ia\d+\.us\.archive\.org$/i';

    /** Storage-node path `/{n}/items/{item}/{file…}`: item = one segment, file = the rest (at least one byte). */
    private const STORAGE_NODE_PATH = '#^/\d+/items/([^/]+)/(.+)$#';

    public function __construct(private readonly KhotabGrxText $text) {}

    public function url(string $stored, int $itemId): string
    {
        $trimmed = trim($stored, " \t\n\r\0\x0B");

        if (! self::isUsableUrl($trimmed)) {
            return $this->text->plain($stored, $itemId, 'link_invalid_altered');
        }

        if (self::isSignatureSensitive($trimmed)) {
            return KhotabGrxText::encodable($trimmed) && ! preg_match('/[\x00-\x1F\x7F]/', $trimmed)
                ? $trimmed
                : $this->text->plain($trimmed, $itemId, 'link_signed_unencodable');
        }

        $trimmed = self::storageNodeDownload($trimmed) ?? $trimmed;

        $fragment = '';
        $hash = strpos($trimmed, '#');
        if ($hash !== false) {
            $fragment = substr($trimmed, $hash);
            $trimmed = substr($trimmed, 0, $hash);
        }

        $encoded = (string) preg_replace_callback('/[\x00-\x20\x7F]|[\x80-\xFF]/', fn (array $m) => sprintf('%%%02X', ord($m[0])), $trimmed);
        $fragment = (string) preg_replace_callback('/[\x00-\x1F\x7F]/', fn (array $m) => sprintf('%%%02X', ord($m[0])), $fragment);

        $url = $encoded.$fragment;

        return KhotabGrxText::encodable($url) ? $url : $this->text->plain($url, $itemId, 'link_fragment_unencodable');
    }

    /** C10: lower-case extension of the link's path, accepted only as 1–5 ASCII letters / digits; otherwise none. */
    public static function extension(string $stored): string
    {
        $value = trim($stored, " \t\n\r\0\x0B");
        $value = preg_split('/[?#]/', $value, 2)[0] ?? '';
        $extension = strtolower((string) pathinfo($value, PATHINFO_EXTENSION));

        return preg_match('/^[a-z0-9]{1,5}$/', $extension) ? $extension : '';
    }

    public static function isUsableUrl(string $trimmed): bool
    {
        if (! preg_match('#^https?://#i', $trimmed)) {
            return false;
        }
        $parts = parse_url($trimmed);

        return is_array($parts) && isset($parts['host']) && preg_match('/^[A-Za-z0-9.-]+$/', $parts['host']) === 1;
    }

    /**
     * The canonical `https://archive.org/download/{item}/{file…}` for an eligible retired storage-node link, or null.
     * Eligible only when the URL is usable and unsigned (checked by the caller), the host is `ia{n}.us.archive.org`,
     * the path is `/{n}/items/{item}/{file…}`, and there is no query, fragment, port or user information (not even an
     * empty `?` / `#`). The shared helper's result must equal the expected address built from the stored item / file
     * bytes — any other result (e.g. empty segments it would collapse) keeps the stored link.
     */
    public static function storageNodeDownload(string $url): ?string
    {
        if (str_contains($url, '?') || str_contains($url, '#')) {
            return null;
        }
        $parts = parse_url($url);
        if (! is_array($parts) || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
            || preg_match(self::STORAGE_NODE_HOST, $parts['host'] ?? '') !== 1
            || preg_match(self::STORAGE_NODE_PATH, $parts['path'] ?? '', $match) !== 1) {
            return null;
        }

        $expected = 'https://archive.org/download/'.$match[1].'/'.$match[2];

        return ArchiveOrgLink::normalize($url) === $expected ? $expected : null;
    }

    public static function isSignatureSensitive(string $url): bool
    {
        $query = parse_url($url, PHP_URL_QUERY);
        if (! is_string($query) || $query === '') {
            return false;
        }
        $names = [];
        foreach (explode('&', $query) as $pair) {
            $names[strtolower(urldecode(explode('=', $pair, 2)[0]))] = true;
        }
        if (array_intersect_key($names, array_flip(self::SIGNATURE_PARAMETERS)) !== []) {
            return true;
        }

        return isset($names['se']) && (isset($names['sp']) || isset($names['sv']));   // Azure SAS
    }
}
