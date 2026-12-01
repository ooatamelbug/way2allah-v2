<?php

namespace App\Domain\Content\Support\Grx;

use Normalizer;

/**
 * The Windows-1256 text representation of a series or material title inside a `khotab-series` `.grx` file
 * (ADR-GRX-01 / ADR-GRX-02 / ADR-GRX-04 C1–C4; docs/reports/grx-export-solution-design.md,
 * grx-adr-02-character-normalization-review.md). Used only by the Khotab GRX export: it never touches stored data,
 * displayed titles or any other feature.
 *
 * Order (per string):
 *  0. malformed UTF-8 bytes → `_` (diagnostic);
 *  1. the existing #53/#54 normalization — unchanged, so every string it already makes encodable keeps its bytes;
 *  2. control characters (CR, LF, TAB, NUL, other C0, DEL, NEL, LS, PS) → one space — parser safety (C1–C4);
 *  3. only if the result still cannot be encoded in Windows-1256 (escalation):
 *     canonical composition (NFC — lossless; NFC output is fixed by the Unicode normalization stability policy, so the
 *     intl extension and the polyfill agree) → approved hamza sequences (Group B) → presentation forms and the
 *     ﷲ / ﷻ expansion with context-aware spacing (C, D) → Persian digits (E) → Quranic marks (F) → open tanwīn (G1)
 *     and the reviewed vowel-variant contexts (G2) → ڤ (H) → formatting controls / whitespace (I) → punctuation (J) →
 *     emoji (K); a removal merges only the two spaces it leaves between words;
 *  4. anything still unencodable → visible `_` per character (L) + diagnostic.
 */
final class KhotabGrxText
{
    /** #53: Arabic-Indic digits → ASCII digits (unchanged). */
    private const ARABIC_INDIC_DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    /** #54: the two corpus-proven letter substitutions (unchanged). */
    private const LEGACY_LETTER_SUBSTITUTIONS = [
        "\u{0671}" => "\u{0627}", // ALEF WASLA (ٱ) -> ALEF (ا)
        "\u{06CC}" => "\u{064A}", // FARSI YEH (ی) -> YEH (ي)
    ];

    /** #54: Quranic annotation marks removed (unchanged; includes U+08F1, kept as is by owner decision). */
    private const LEGACY_REMOVABLE_MARKS = [
        "\u{0670}", "\u{06E1}", "\u{0653}", "\u{06DA}", "\u{06E6}", "\u{06E5}", "\u{06E4}", "\u{08F1}",
    ];

    /** Internal marker of a removed character (private use; verified absent from the data). */
    private const REMOVED = "\u{E000}";

    /**
     * Approved per-character table of the escalation step. '' = removed (via the marker).
     *
     * @var array<string, string>
     */
    private const TABLE = [
        // F — Quranic pause / recitation marks (approved 02-F)
        "\u{06D6}" => '', "\u{06D7}" => '', "\u{06D8}" => '', "\u{06D9}" => '', "\u{06DB}" => '',
        "\u{06DF}" => '', "\u{06E2}" => '', "\u{06ED}" => '', "\u{06E9}" => '',
        // G1 — open tanwīn → standard tanwīn (approved 02-G1; equivalence checked for every occurrence)
        "\u{08F0}" => "\u{064B}", "\u{08F2}" => "\u{064D}",
        // E — Persian digits → ASCII (approved 02-E)
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        // H — ڤ → ف (approved 02-H)
        "\u{06A4}" => "\u{0641}",
        // I — formatting controls (approved 02-I); U+200A / U+200B are whitespace, handled by context below
        "\u{202A}" => '', "\u{202B}" => '', "\u{202C}" => '', "\u{202D}" => '', "\u{202E}" => '',
        "\u{2066}" => '', "\u{2067}" => '', "\u{2068}" => '', "\u{2069}" => '', "\u{2060}" => '',
        "\u{FE0E}" => '', "\u{FE0F}" => '', "\u{20E3}" => '', "\u{FEFF}" => '',
        // J — decorative punctuation (approved 02-J)
        "\u{FD3F}" => '(', "\u{FD3E}" => ')', "\u{300A}" => '«', "\u{300B}" => '»', "\u{3010}" => '[', "\u{3011}" => ']',
        "\u{FF1A}" => ':', "\u{FF5C}" => '|', "\u{203C}" => '!!', "\u{2049}" => '!?',
        "\u{2502}" => '-', "\u{2507}" => '-', "\u{25AA}" => '-',
    ];

    public function __construct(private readonly KhotabGrxDiagnostics $diagnostics) {}

    /** A series or material title for the `File:` line. */
    public function represent(string $text, int $recordId): string
    {
        $text = $this->scrub($text, $recordId);
        $text = self::controlsToSpace(self::legacy($text));

        if (self::encodable($text)) {
            return $text;
        }

        return $this->fallback($this->escalate($text, $recordId), $recordId);
    }

    /** A stored value written as plain text (not a usable URL): controls → space, unencodable → `_`. Nothing else changes. */
    public function plain(string $text, int $recordId, string $event): string
    {
        $text = self::controlsToSpace($this->scrub($text, $recordId));

        return self::encodable($text) ? $text : $this->fallback($text, $recordId, $event);
    }

    public static function encodable(string $text): bool
    {
        return @iconv('utf-8', 'windows-1256', $text) !== false;
    }

    /** C1–C4: every character that could end or break a GRX line becomes one space. */
    public static function controlsToSpace(string $text): string
    {
        return (string) preg_replace('/[\x00-\x1F\x7F\x{0085}\x{2028}\x{2029}]/u', ' ', $text);
    }

    /** The #53/#54 normalization, byte-for-byte as it was in CategoryDownItemsController. */
    public static function legacy(string $text): string
    {
        $text = preg_replace('/\x{0627}\x{0654}/u', "\u{0623}", $text) ?? $text; // ا + ٔ -> أ
        $text = preg_replace('/\x{0627}\x{0655}/u', "\u{0625}", $text) ?? $text; // ا + ٕ -> إ
        $text = preg_replace('/\x{0627}\x{0653}/u', "\u{0622}", $text) ?? $text; // ا + ٓ -> آ

        $text = strtr($text, self::LEGACY_LETTER_SUBSTITUTIONS);

        $text = str_replace(self::LEGACY_REMOVABLE_MARKS, '', $text);
        $text = str_replace("\u{200F}", '', $text);

        $text = strtr($text, self::ARABIC_INDIC_DIGITS);

        return str_replace("\u{FDFA}", 'صلى الله عليه وسلم', $text);
    }

    private function scrub(string $text, int $recordId): string
    {
        if (mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }
        $this->diagnostics->record('malformed_utf8', $recordId);
        $previous = mb_substitute_character();
        mb_substitute_character(0x5F);   // '_'
        $clean = (string) mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        mb_substitute_character($previous);

        return $clean;
    }

    private function escalate(string $text, int $recordId): string
    {
        $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
        $text = self::hamzaSequences($text);
        $text = self::presentationForms($text);
        $text = $this->vowelVariants($text, $recordId);
        $text = $this->whitespace($text, $recordId);
        $text = strtr($text, array_map(fn (string $to) => $to === '' ? self::REMOVED : $to, self::TABLE));
        $text = self::removeEmoji($text);

        return self::mergeRemoved($text);
    }

    /**
     * Group B (approved 02-B): residual hamza marks of the eight reviewed spellings, as context-aware sequences on the
     * NFC form (#54 has already removed U+06E1 and mapped ی → ي, ٱ → ا). Any other residual hamza mark is left for the
     * visible fallback — no guessing.
     */
    private static function hamzaSequences(string $text): string
    {
        $H = "\u{0654}";
        $rules = [
            '/ي\x{0650}\x{0651}\x{0640}\x{064E}'.$H.'ا/u' => "ي\u{0650}\u{0651}ئ\u{064E}ا",          // S1 السَّيِّئَاتِ
            '/([^يو])\x{0652}\x{0640}\x{064E}'.$H.'/u' => "\$1\u{0652}أ\u{064E}",                    // S2 تَسْأَلُوا
            '/ع'.$H.'/u' => 'ع',                                                                       // S3 تعملون (typing error)
            '/(?<![\p{L}\p{M}])ال\x{0640}\x{064E}'.$H.'ا/u' => 'الآ',                                 // S4 الآيات / الآخر
            '/(?<![\p{L}\p{M}])ب\x{0650}\x{0640}\x{064E}'.$H.'ا/u' => "ب\u{0650}آ",                  // S5 بِآيَاتِنَا
            '/ي\x{0640}\x{08F0}'.$H.'ا/u' => "يئ\u{064B}ا",                                           // S6 شَيْئًا
            '/ي\x{0640}'.$H.'\x{0657}ا/u' => "يئ\u{064B}ا",                                           // S7 شَيْئًا
        ];
        foreach ($rules as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return $text;
    }

    /** Groups C and D: display shapes → letters; ﷲ / ﷻ → words, with a space only where a letter would otherwise touch. */
    private static function presentationForms(string $text): string
    {
        $text = preg_replace_callback('/(.?)([\x{FDF2}\x{FDFB}])(.?)/u', function (array $m) {
            $word = $m[2] === "\u{FDF2}" ? 'الله' : 'جل جلاله';
            $before = preg_match('/^[\p{L}\p{M}]$/u', $m[1]) ? ' ' : '';
            $after = preg_match('/^\p{L}$/u', $m[3]) ? ' ' : '';

            return $m[1].$before.$word.$after.$m[3];
        }, $text) ?? $text;

        return preg_replace_callback('/[\x{FE80}-\x{FEFC}]/u', function (array $m) {
            $letters = Normalizer::normalize($m[0], Normalizer::FORM_KC);

            return is_string($letters) && preg_match('/^[\x{0621}-\x{064A}]+$/u', $letters) ? $letters : $m[0];
        }, $text) ?? $text;
    }

    /**
     * Group G2 (approved for the reviewed contexts only): U+0657 → ً, U+065E → ٌ at word end or before the word-final
     * alef / alef maqṣūra; U+0656 → ِ after a word-final ه, → ٍ at another word end. Elsewhere left for the visible
     * fallback with a diagnostic — no speculative vowel.
     */
    private function vowelVariants(string $text, int $recordId): string
    {
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $count = count($chars);
        foreach ($chars as $i => $char) {
            if ($char !== "\u{0657}" && $char !== "\u{065E}" && $char !== "\u{0656}") {
                continue;
            }
            $j = $i + 1;
            while ($j < $count && preg_match('/^\p{Mn}$/u', $chars[$j])) {
                $j++;
            }
            $next = $chars[$j] ?? '';
            $wordEnd = $next === '' || ! preg_match('/^\p{L}$/u', $next);
            $beforeFinalAlef = in_array($next, ['ا', 'ى'], true) && (! isset($chars[$j + 1]) || ! preg_match('/^\p{L}$/u', $chars[$j + 1]));
            $k = $i - 1;
            while ($k >= 0 && preg_match('/^\p{Mn}$/u', $chars[$k])) {
                $k--;
            }
            $base = $chars[$k] ?? '';

            if ($char === "\u{0657}" && ($wordEnd || $beforeFinalAlef)) {
                $chars[$i] = "\u{064B}";
            } elseif ($char === "\u{065E}" && $wordEnd) {
                $chars[$i] = "\u{064C}";
            } elseif ($char === "\u{0656}" && $wordEnd) {
                $chars[$i] = $base === 'ه' ? "\u{0650}" : "\u{064D}";
            } else {
                $this->diagnostics->record('vowel_context_unknown', $recordId, [sprintf('U+%04X', mb_ord($char))]);
            }
        }

        return implode('', $chars);
    }

    /**
     * Group I whitespace (approved 02-I): the hair space joined to a word joiner inside a word is removed; elsewhere it
     * becomes a space. A zero-width space next to a space, punctuation or an edge is removed; between two letters /
     * digits it becomes a space (keeps the word boundary). Unknown contexts are reported.
     */
    private function whitespace(string $text, int $recordId): string
    {
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $count = count($chars);
        $word = fn (string $c) => (bool) preg_match('/^[\p{L}\p{M}\p{N}]$/u', $c);
        foreach ($chars as $i => $char) {
            if ($char !== "\u{200A}" && $char !== "\u{200B}") {
                continue;
            }
            $prev = $chars[$i - 1] ?? '';
            $next = $chars[$i + 1] ?? '';
            if ($char === "\u{200A}") {
                $joined = ($next === "\u{2060}" && $word($prev) && $word($chars[$i + 2] ?? ''))
                    || ($prev === "\u{2060}" && $word($chars[$i - 2] ?? '') && $word($next));
                $chars[$i] = $joined ? self::REMOVED : ' ';
                if (! $joined) {
                    $this->diagnostics->record('whitespace_context_unknown', $recordId, ['U+200A']);
                }
            } elseif ($word($prev) && $word($next)) {
                $chars[$i] = ' ';
                $this->diagnostics->record('whitespace_context_unknown', $recordId, ['U+200B']);
            } else {
                $chars[$i] = self::REMOVED;
            }
        }

        return implode('', $chars);
    }

    /** Group K: pictographs (emoji blocks) have no textual equivalent and are removed. */
    private static function removeEmoji(string $text): string
    {
        return preg_replace('/[\x{2300}-\x{23FF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{1F000}-\x{1FAFF}]/u', self::REMOVED, $text) ?? $text;
    }

    /** Drops removal markers; "word ◌ word" keeps a single space, nothing else around it changes. */
    private static function mergeRemoved(string $text): string
    {
        return preg_replace_callback('/( ?)\x{E000}+( ?)/u', fn (array $m) => ($m[1] !== '' && $m[2] !== '') ? ' ' : $m[1].$m[2], $text) ?? $text;
    }

    /** Group L: every remaining unencodable character → visible `_`, reported with its code point. */
    private function fallback(string $text, int $recordId, string $event = 'character_fallback'): string
    {
        $out = '';
        $codepoints = [];
        foreach (preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
            if (self::encodable($char)) {
                $out .= $char;

                continue;
            }
            $out .= '_';
            $codepoints[] = sprintf('U+%04X', mb_ord($char));
        }
        if ($codepoints !== []) {
            $this->diagnostics->record($event, $recordId, array_values(array_unique($codepoints)));
        }

        return $out;
    }
}
