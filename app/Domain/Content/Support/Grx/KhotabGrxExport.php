<?php

namespace App\Domain\Content\Support\Grx;

/**
 * Builds the body of a `khotab-series` `.grx` file (GetRight list) — the record format of Gen 2 `DownItems()`,
 * unchanged: per material, in query order,
 *
 *     URL: {link}\r\nFile: C:\Way2Allah\{folder}\{name}.{extension}.GetRight\r\n\r\n
 *
 * Text, links and names are prepared by the GRX-only classes of this namespace (ADR-GRX-01–04,
 * docs/reports/grx-export-solution-design.md). The caller converts the UTF-8 result to Windows-1256.
 *
 * Windows name safety (ADR-GRX-04):
 *  - the legacy clean-up (`\ /` → `-`, `* ? < > | "` → space, `:` → `_`) — unchanged for material names, now also
 *    applied to the folder (C7), which removes path separators and therefore any traversal;
 *  - a name that would be empty (or only dots / spaces) becomes the material id, a folder the series id (C6);
 *  - a reserved device name (CON, PRN, AUX, NUL, COM1–9, LPT1–9) gets a trailing `_` (C8);
 *  - names equal under Windows rules (case-insensitive, trailing dots / spaces of the final file name ignored) get
 *    ` ({material id})` on every member of the group — independent of row order (C11);
 *  - a path longer than 259 characters keeps its material id: the name is shortened and ends in ` ({id})` (C12);
 *  - trailing spaces of a material name are kept (C9): they are followed by `.{extension}`, so Windows does not drop
 *    them; a folder name loses trailing dots / spaces, which Windows would otherwise treat differently when creating
 *    the folder and when writing into it;
 *  - a final pass guarantees unique Windows-equal names after every transformation.
 */
final class KhotabGrxExport
{
    private const ROOT = 'C:\\Way2Allah\\';

    private const MAX_PATH = 259;

    /** Room always left for the material part of a path when a folder name is very long. */
    private const MIN_NAME_ROOM = 40;

    private readonly KhotabGrxDiagnostics $diagnostics;

    private readonly KhotabGrxText $text;

    private readonly KhotabGrxLink $link;

    public function __construct(?KhotabGrxDiagnostics $diagnostics = null)
    {
        $this->diagnostics = $diagnostics ?? new KhotabGrxDiagnostics;
        $this->text = new KhotabGrxText($this->diagnostics);
        $this->link = new KhotabGrxLink($this->text);
    }

    public function diagnostics(): KhotabGrxDiagnostics
    {
        return $this->diagnostics;
    }

    /**
     * @param  iterable<object{id: int|string|null, link: ?string, title: ?string}>  $items  in query order
     */
    public function build(?string $seriesTitle, int $seriesId, iterable $items): string
    {
        $folder = $this->folder($seriesTitle, $seriesId);

        $records = [];
        foreach ($items as $item) {
            $id = (int) ($item->id ?? 0);
            $records[] = [
                'id' => $id,
                'url' => $this->link->url((string) $item->link, $id),
                'name' => $this->name((string) $item->title, $id),
                'extension' => KhotabGrxLink::extension((string) $item->link),
            ];
        }

        $records = self::resolveCollisions($records);
        foreach ($records as $index => $record) {
            $records[$index]['name'] = $this->fitPath($folder, $record);
        }
        $records = $this->ensureUnique($folder, $records);

        $content = '';
        foreach ($records as $record) {
            $content .= "URL: {$record['url']}\r\nFile: ".self::ROOT.$folder.$record['name'].'.'.$record['extension'].".GetRight\r\n\r\n";
        }

        return $content;
    }

    /**
     * Final guarantee after every transformation (collision suffixes and path shortening): no two records may end with
     * Windows-equal names. A shortened name could, in principle, equal another material's literal title; any such
     * record gets its material id (and is fitted again). Ids are unique, so this settles in one pass.
     *
     * @param  list<array{id: int, url: string, name: string, extension: string}>  $records
     * @return list<array{id: int, url: string, name: string, extension: string}>
     */
    private function ensureUnique(string $folder, array $records): array
    {
        $groups = [];
        foreach ($records as $index => $record) {
            $groups[self::windowsKey($record)][] = $index;
        }
        foreach ($groups as $indexes) {
            if (count($indexes) < 2) {
                continue;
            }
            foreach ($indexes as $index) {
                $suffix = ' ('.$records[$index]['id'].')';
                if (! str_ends_with($records[$index]['name'], $suffix)) {
                    $records[$index]['name'] .= $suffix;
                    $records[$index]['name'] = $this->fitPath($folder, $records[$index]);
                }
            }
        }

        return $records;
    }

    /** The final file name as Windows compares it: case-insensitive, trailing dots / spaces ignored. */
    private static function windowsKey(array $record): string
    {
        return mb_strtolower(rtrim($record['name'].'.'.$record['extension'], ' .'));
    }

    /** The legacy file-name clean-up, unchanged. */
    public static function clean(string $name): string
    {
        $name = str_replace(['\\', '/'], '-', $name);
        $name = str_replace(['*', '?', '<', '>', '|', '"'], ' ', $name);

        return str_replace(':', '_', $name);
    }

    /** `folder\` for the series title; the series id when the title is missing or empty (C6, C7, C8). */
    private function folder(?string $title, int $seriesId): string
    {
        $folder = self::clean($this->text->represent((string) $title, $seriesId));
        if (trim($folder, ' .') === '') {
            if ($title !== null && $title !== '') {
                $this->diagnostics->record('folder_name_fallback', $seriesId);
            }
            $folder = (string) $seriesId;
        }
        // C9 (final review): Windows strips trailing dots / spaces from the LAST path segment only, so a folder created as
        // "title " becomes "title" while the file path "…\title \file" keeps the space in a middle segment. Folder names
        // therefore lose them here; material names are always followed by ".{extension}.GetRight" and keep theirs.
        $folder = self::guardReserved(rtrim($folder, ' .'));

        $limit = self::MAX_PATH - strlen(self::ROOT) - 1 - self::MIN_NAME_ROOM;
        if (mb_strlen($folder) > $limit) {
            $suffix = ' ('.$seriesId.')';
            $folder = self::shorten($folder, $limit - mb_strlen($suffix)).$suffix;
            $this->diagnostics->record('long_path_shortened', $seriesId);
        }

        return $folder.'\\';
    }

    private function name(string $title, int $id): string
    {
        $name = self::clean($this->text->represent($title, $id));
        if (trim($name, ' .') === '') {
            $this->diagnostics->record('empty_name_fallback', $id);
            $name = (string) $id;
        }

        return self::guardReserved($name);
    }

    /** C8: Windows reserves these device names, with or without an extension. */
    private static function guardReserved(string $name): string
    {
        $stem = rtrim(explode('.', $name, 2)[0], ' ');

        return preg_match('/^(CON|PRN|AUX|NUL|COM[0-9¹²³]|LPT[0-9¹²³])$/iu', $stem) ? preg_replace('/^(\S+?)(?=\.|\s|$)/u', '$1_', $name, 1) : $name;
    }

    /**
     * C11: Windows compares the final file name (`{name}.{extension}`, after GetRight removes `.GetRight`)
     * case-insensitively and ignores trailing dots / spaces.
     *
     * @param  list<array{id: int, url: string, name: string, extension: string}>  $records
     * @return list<array{id: int, url: string, name: string, extension: string}>
     */
    private static function resolveCollisions(array $records): array
    {
        $key = fn (array $r) => mb_strtolower(rtrim($r['name'].'.'.$r['extension'], ' .'));
        $groups = [];
        foreach ($records as $index => $record) {
            $groups[$key($record)][] = $index;
        }
        foreach ($groups as $indexes) {
            if (count($indexes) < 2) {
                continue;
            }
            foreach ($indexes as $index) {
                $records[$index]['name'] .= ' ('.$records[$index]['id'].')';
            }
        }

        return $records;
    }

    /** C12: keep the whole path within MAX_PATH without losing the material id. */
    private function fitPath(string $folder, array $record): string
    {
        $tail = '.'.$record['extension'].'.GetRight';
        $room = self::MAX_PATH - mb_strlen(self::ROOT.$folder) - mb_strlen($tail);
        $name = $record['name'];
        if (mb_strlen($name) <= $room) {
            return $name;
        }
        $suffix = ' ('.$record['id'].')';
        $base = str_ends_with($name, $suffix) ? mb_substr($name, 0, -mb_strlen($suffix)) : $name;
        $this->diagnostics->record('long_path_shortened', $record['id']);

        return self::shorten($base, max(1, $room - mb_strlen($suffix))).$suffix;
    }

    /** Cuts at a character boundary and never leaves a dangling combining mark, space or dot at the end. */
    private static function shorten(string $text, int $length): string
    {
        $cut = mb_substr($text, 0, $length);

        return rtrim((string) preg_replace('/\p{M}+$/u', '', $cut), ' .') ?: mb_substr($text, 0, 1);
    }
}
