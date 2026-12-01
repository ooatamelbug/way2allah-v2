<?php

/*
 * GRX comprehensive fix (2026-11-28) — `khotab-series` `.grx` export (ADR-GRX-01 – ADR-GRX-04,
 * docs/reports/grx-export-solution-design.md, grx-adr-02-character-normalization-review.md).
 * Builder-level tests (no database) for every rule, plus HTTP tests for the production incident shape,
 * diagnostics de-duplication and headers. Titles marked "real" are stored values from the local copy, byte-for-byte.
 */

use App\Domain\Content\Support\Grx\KhotabGrxExport;
use App\Domain\Content\Support\Grx\KhotabGrxLink;
use App\Domain\Content\Support\Grx\KhotabGrxText;
use App\Support\Media\ArchiveOrgLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\Fixtures\MainSchema;
use Tests\Support\InMemoryConnection;

/** Builds a body (UTF-8) for the given [id, title, link] rows. */
function grxBuild(array $rows, ?string $series = 'S', int $seriesId = 9, ?KhotabGrxExport $export = null): string
{
    $export ??= new KhotabGrxExport;

    return $export->build($series, $seriesId, array_map(fn ($r) => (object) ['id' => $r[0], 'title' => $r[1], 'link' => $r[2] ?? 'https://archive.org/download/x/a.mp3'], $rows));
}

/** The material name of the single record of a body. */
function grxName(string $title, ?string $link = null): string
{
    $body = grxBuild([[1, $title, $link]]);
    preg_match('/^File: C:\\\\Way2Allah\\\\S\\\\(.*)\.[a-z0-9]*\.GetRight\r$/mu', $body, $m);

    return $m[1] ?? 'NO-MATCH:'.$body;
}

function grxUrl(string $link): string
{
    preg_match('/^URL: (.*)\r$/mu', grxBuild([[1, 'T', $link]]), $m);

    return $m[1];
}

function grxSkeleton(string $text): string
{
    return (string) preg_replace('/\p{Mn}/u', '', $text);
}

function grxAssertStructure(string $body, int $records): void
{
    $blocks = explode("\r\n\r\n", rtrim($body, "\r\n"));
    expect($blocks)->toHaveCount($records);
    foreach ($blocks as $block) {
        expect(preg_match('/^URL: [^\r\n]*\r\nFile: C:\\\\Way2Allah\\\\[^\r\n]*\.GetRight$/u', $block))->toBe(1);
    }
    expect(str_ends_with($body, "\r\n\r\n"))->toBeTrue()
        ->and(preg_match('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/', $body))->toBe(0)
        ->and(KhotabGrxText::encodable($body))->toBeTrue();
}

// ─── unchanged behaviour ────────────────────────────────────────────────────────────────────────────────────────

it('keeps the exact record template and bytes for an ordinary series', function () {
    expect(grxBuild([[1, 'درس أول', 'https://archive.org/download/x/a.mp3'], [2, 'درس ثان', 'https://archive.org/download/x/b.MP4']], 'سلسلة'))
        ->toBe("URL: https://archive.org/download/x/a.mp3\r\nFile: C:\\Way2Allah\\سلسلة\\درس أول.mp3.GetRight\r\n\r\n"
            ."URL: https://archive.org/download/x/b.MP4\r\nFile: C:\\Way2Allah\\سلسلة\\درس ثان.mp4.GetRight\r\n\r\n");
});

it('leaves every title the #53/#54 step already made encodable byte-identical (no escalation)', function (string $title) {
    $expected = KhotabGrxExport::clean(KhotabGrxText::legacy($title));
    expect(KhotabGrxText::encodable($expected))->toBeTrue()->and(grxName($title))->toBe($expected);
})->with([
    'Arabic-Indic digits' => ['الحلقة ١٢'],
    'ﷺ' => ['قال ﷺ في الحديث'],
    'U+200F' => ["درس\u{200F} أول"],
    'dagger alif' => ['هَٰذِهِ'],
    'harakat in non-canonical order are not reordered' => ["ي\u{0651}\u{0650}"],
    'trailing spaces kept' => ['عنوان   '],
]);

it('keeps the material order and every material', function () {
    $body = grxBuild([[30, 'ج'], [10, 'أ'], [20, 'ب'], [40, '']]);
    preg_match_all('/^File: .*\\\\(.*)\.mp3\.GetRight\r$/mu', $body, $m);
    expect($m[1])->toBe(['ج', 'أ', 'ب', '40']);
    grxAssertStructure($body, 4);
});

// ─── Phase A: character representation ─────────────────────────────────────────────────────────────────────────

it('represents each approved character group', function (string $title, string $expected) {
    expect(grxName($title))->toBe($expected);
})->with([
    'A hamza composition' => ["قلوب مطمي\u{0654}نة", 'قلوب مطمئنة'],
    'A hamza below after kasra' => ["ا\u{0650}\u{0655}براهيم", "إ\u{0650}براهيم"],
    'C presentation forms (real #162542)' => ['(15) النظر لدﻻﻻت حروف المعاني', '(15) النظر لدلالات حروف المعاني'],
    'D ﷲ with a space' => ['من مسجد رسول ﷲ', 'من مسجد رسول الله'],
    'D ﷻ attached to a word' => ['خيوط النور اللهﷻ', 'خيوط النور الله جل جلاله'],
    'D ﷻ between words, no extra space' => ['الله ﷻ عظيم', 'الله جل جلاله عظيم'],
    'E Persian digits (real #266793)' => ['هذا عطاؤنا - ذو الجلال ح۱٤', 'هذا عطاؤنا - ذو الجلال ح14'],
    'F pause mark between words (real #211486)' => ["س\u{064E}ن\u{064E}ة\u{064B} \u{06DB} ي\u{064E}ت\u{0650}يه\u{064F}ون\u{064E}", "س\u{064E}ن\u{064E}ة\u{064B} ي\u{064E}ت\u{0650}يه\u{064F}ون\u{064E}"],
    'F mark on a letter' => ["قالوا\u{06DF} نعم", 'قالوا نعم'],
    'G1 open fathatan' => ["ت\u{064E}ض\u{064E}ر\u{064F}\u{0651}ع\u{08F0}ا", "ت\u{064E}ض\u{064E}ر\u{064F}\u{0651}ع\u{064B}ا"],
    'G1 open kasratan (escalated strings are NFC: fatha before shadda)' => ["ن\u{0651}\u{064E}ف\u{06E1}س\u{08F2} هنا", "ن\u{064E}\u{0651}فس\u{064D} هنا"],
    'G2 U+0657 before final alef (real #202274 word)' => ["م\u{064E}ي\u{06E1}ت\u{0657}ا", "م\u{064E}يت\u{064B}ا"],
    'G2 U+065E word-final' => ["د\u{064E}ر\u{064E}ج\u{064E}ت\u{065E} عالية", "د\u{064E}ر\u{064E}ج\u{064E}ت\u{064C} عالية"],
    'G2 U+0656 after final heh' => ['لنا به'."\u{0656}".'}', "لنا به\u{0650}}"],
    'G2 U+0656 other word end' => ["و\u{064E}ش\u{064E}اه\u{0650}د\u{0656} ثم", "و\u{064E}ش\u{064E}اه\u{0650}د\u{064D} ثم"],
    'H veh (real #200560)' => [' ميتاڤيرس Vs يونيڤيرس - .. درس', ' ميتافيرس Vs يونيفيرس - .. درس'],
    'I hair space + word joiner inside a word' => ["ك\u{064E}ذ\u{064E}\u{200A}\u{2060}ل\u{0650}ك\u{064E}", "ك\u{064E}ذ\u{064E}ل\u{0650}ك\u{064E}"],
    'I zero-width space next to a space' => ["نهاية\u{200B} العالم", 'نهاية العالم'],
    'I bidi embedding' => ["\u{202B}عنوان\u{202C} جديد", 'عنوان جديد'],
    'J punctuation' => ['《القتل جوعا》 ﴿آية﴾ قوله： ⁉', '«القتل جوعا» (آية) قوله_ ! '],
    'K emoji (real #143367)' => [' هجمة مرتدة ⚽ - ريمونتادا ', ' هجمة مرتدة - ريمونتادا '],
    'L unknown character' => ["واسم طالوط \u{05D8}\u{05DC}\u{05D5}\u{05D8} الآرامي", 'واسم طالوط ____ الآرامي'],
]);

it('writes the eight reviewed residual hamza cases in their standard spelling (Group B, real titles)', function (string $raw, string $skeleton) {
    $name = grxName($raw);
    expect($name)->not->toContain("\u{0654}")->not->toContain('_')
        ->and(grxSkeleton($name))->toContain($skeleton);
})->with([
    '204211' => ["و\u{064E}م\u{064E}ن ت\u{064E}ق\u{0650} ٱلس\u{064E}\u{0651}ي\u{0650}\u{0651}ـ\u{064E}\u{0654}ات\u{0650} ي\u{064E}و\u{0652}م\u{064E}ئ\u{0650}ذ\u{064D}\u{06E2} ف\u{064E}ق\u{064E}د\u{0652} ر\u{064E}ح\u{0650}م\u{0652}ت\u{064E}ه\u{064F}\u{06E5} الحلقة 19- إياك نعبد ", 'السيئات'],
    '239194' => [" لا ت\u{064E}س\u{0652}ـ\u{0654}\u{064E}ل\u{064F}وا\u{0652} ع\u{064E}ن أ\u{064E}ش\u{0652}ي\u{064E}ا\u{0653}ء\u{064E} إ\u{0650}ن ت\u{064F}ب\u{0652}د\u{064E} ل\u{064E}ك\u{064F}م ت\u{064E}س\u{064F}ؤ\u{0652}كم بستان الهدى   ح25 ", 'تسألوا'],
    '239369' => ["  والله\u{064F} بما تع\u{0654}ملون\u{064E} ب\u{064E}ص\u{0650}ير\u{064C}  نداء ربي     ح30 ", 'تعملون'],
    '255401' => [" و\u{064E}ء\u{064E}ات\u{064E}ی\u{06E1}ن\u{064E}ـ\u{0670}ه\u{064F}م م\u{0651}\u{0650}ن\u{064E} ٱل\u{06E1}ـ\u{0654}\u{064E}ای\u{064E}ـ\u{0670}ت\u{0650} م\u{064E}ا ف\u{0650}یه\u{0650} ب\u{064E}ل\u{064E}ـ\u{0670}\u{06E4}ؤا\u{06DF} م\u{0651}\u{064F}ب\u{0650}ین\u{064C} - أشــد الناس عــداوة 6", 'الآيـت'],
    '268739' => ["و\u{064E}ٱت\u{0651}\u{064E}ق\u{064F}وا\u{06DF} ی\u{064E}و\u{06E1}م\u{08F0}ا ل\u{0651}\u{064E}ا ت\u{064E}ج\u{06E1}ز\u{0650}ی ن\u{064E}ف\u{06E1}س\u{064C} ع\u{064E}ن ن\u{0651}\u{064E}ف\u{06E1}س\u{08F2} ش\u{064E}ی\u{06E1}ـ\u{0654}\u{08F0}ا تدبرات سورة  البقرة المجلس التاسع  ", 'شيئا'],
    '276921' => [" ذ\u{064E} \u{0670}\u{2060}ل\u{0650}ك\u{064E} ی\u{064F}وع\u{064E}ظ\u{064F} ب\u{0650}ه\u{0650}\u{06E6} م\u{064E}ن ك\u{064E}ان\u{064E} م\u{0650}نك\u{064F}م\u{06E1} ی\u{064F}ؤ\u{06E1}م\u{0650}ن\u{064F} ب\u{0650}ٱلل\u{0651}\u{064E}ه\u{0650} و\u{064E}ٱل\u{06E1}ی\u{064E}و\u{06E1}م\u{0650} ٱل\u{06E1}ـ\u{0654}\u{064E}اخ\u{0650}ر\u{0650} المجلس التاسع ", 'الآخر'],
    '281071' => ["تفسير قوله تعالى ه\u{064E}ل\u{06E1} أ\u{064E}ت\u{064E}ى\u{0670} ع\u{064E}ل\u{064E}ى ٱل\u{06E1}إ\u{0650}نس\u{064E}\u{0670}ن\u{0650} ح\u{0650}ين\u{065E} م\u{0651}\u{0650}ن\u{064E} ٱلد\u{0651}\u{064E}ه\u{06E1}ر\u{0650} ل\u{064E}م\u{06E1} ي\u{064E}ك\u{064F}ن ش\u{064E}ي\u{06E1}ـ\u{0654}\u{0657}ا م\u{0651}\u{064E}ذ\u{06E1}ك\u{064F}ور\u{064B}ا", 'شيئا'],
    '292318' => ["أ\u{064E}ن\u{0651}\u{064E} ٱلن\u{0651}\u{064E}اس\u{064E} ك\u{064E}ان\u{064F}وا\u{06DF} ب\u{0650}ـ\u{0654}\u{064E}ای\u{064E}ـ\u{0670}ت\u{0650}ن\u{064E}ا ل\u{064E}ا ی\u{064F}وق\u{0650}ن\u{064F}ون\u{064E}  - ختمة يقين 19 ", 'بآيـتنا'],
]);

it('writes the tanwīn of the Group B words as standard fathatan', function () {
    $name = grxName("ش\u{064E}ی\u{06E1}ـ\u{0654}\u{08F0}ا");
    expect($name)->toBe("ش\u{064E}يئ\u{064B}ا");
});

it('never guesses: an unknown residual hamza or vowel context gets the visible fallback and a diagnostic', function () {
    $export = new KhotabGrxExport;
    $body = grxBuild([[7, "س\u{064E}ـ\u{0654}\u{064E}ل"], [8, "م\u{0657}ن"]], 'S', 9, $export);
    expect($body)->toContain("س\u{064E}ـ\u{064E}_ل")->toContain('م_ن');
    $events = $export->diagnostics()->events();
    expect($events)->toHaveKeys(['character_fallback', 'vowel_context_unknown'])
        ->and($events['vowel_context_unknown']['codepoints'])->toBe(['U+0657']);
});

it('keeps a zero-width or hair space between two words as a word boundary, with a diagnostic', function () {
    $export = new KhotabGrxExport;
    $body = grxBuild([[1, "كنوز السنة\u{200B}3"], [2, "كلمة\u{200A}أخرى"]], 'S', 9, $export);
    expect($body)->toContain('كنوز السنة 3.mp3')->toContain('كلمة أخرى.mp3')
        ->and($export->diagnostics()->events()['whitespace_context_unknown']['codepoints'])->toBe(['U+200A', 'U+200B']);
});

it('replaces malformed UTF-8 bytes visibly and reports them', function () {
    $export = new KhotabGrxExport;
    $body = grxBuild([[1, "abc\xC3(def"]], 'S', 9, $export);
    expect($body)->toContain('abc_(def.mp3')->and($export->diagnostics()->events())->toHaveKey('malformed_utf8');
});

// ─── structure and parser safety ───────────────────────────────────────────────────────────────────────────────

it('never lets a stored value start a new line, record or directive', function () {
    $body = grxBuild([
        [1, "013 جلود السباع \r\n", 'https://archive.org/download/x/a.mp4'],
        [2, "x\r\nURL: http://evil.example/\r\nFile: C:\\evil", "http://e.example/a.mp3\r\nURL: http://evil/"],
        [3, "tab\there\x00nul\x7Fdel\u{0085}nel\u{2028}ls", "free text\twith\x00controls"],
    ]);
    grxAssertStructure($body, 3);
    expect($body)->toContain('013 جلود السباع   .mp4.GetRight')
        ->toContain('URL: http://e.example/a.mp3%0D%0AURL:%20http://evil/')
        ->not->toContain("\r\nURL: http://evil.example");
});

it('is deterministic and independent of the input order for names', function () {
    $rows = [[1, 'Title'], [2, 'title'], [3, 'Other']];
    expect(grxBuild($rows))->toBe(grxBuild($rows));
    $forward = grxBuild($rows);
    $backward = grxBuild(array_reverse($rows));
    preg_match_all('/\\\\S\\\\(.*)\.GetRight/u', $forward, $f);
    preg_match_all('/\\\\S\\\\(.*)\.GetRight/u', $backward, $b);
    expect($f[1])->toEqualCanonicalizing($b[1]);
});

// ─── file and folder names ─────────────────────────────────────────────────────────────────────────────────────

it('uses the material id when a name would be empty (C6)', function (string $title) {
    expect(grxName($title))->toBe('1');
})->with(['empty' => [''], 'spaces' => ['   '], 'dots' => ['...'], 'only removable characters' => ["\u{06DB}\u{202B}"]]);

it('uses the series id when the folder would be empty, and cleans the folder like a material name (C6, C7)', function () {
    expect(grxBuild([[1, 'a']], null, 42))->toContain('File: C:\\Way2Allah\\42\\a.mp3')
        ->and(grxBuild([[1, 'a']], '', 42))->toContain('File: C:\\Way2Allah\\42\\a.mp3')
        ->and(grxBuild([[1, 'a']], 'دروس التفسير - الشيخ/ محمد: "بسيوني" <1>?|*'))
        ->toContain('File: C:\\Way2Allah\\دروس التفسير - الشيخ- محمد_  بسيوني   1\\a.mp3')
        ->and(grxBuild([[1, 'a']], '..\\..\\Windows'))->toContain('File: C:\\Way2Allah\\..-..-Windows\\a.mp3');
});

it('drops trailing dots and spaces from the folder name only (C9)', function () {
    expect(grxBuild([[1, 'درس . ']], 'سلسلة . '))->toContain('File: C:\\Way2Allah\\سلسلة\\درس . .mp3.GetRight')
        ->and(grxBuild([[1, 'a']], '...', 42))->toContain('File: C:\\Way2Allah\\42\\a.mp3');
});

it('guarantees unique Windows-equal names after every transformation', function () {
    $body = grxBuild([[1, 'A'], [2, 'a'], [3, 'A (1)']]);
    expect($body)->toContain('\\A (1).mp3')->toContain('\\a (2).mp3')->toContain('\\A (1) (3).mp3');
    preg_match_all('/\\\\S\\\\(.*)\.GetRight/u', $body, $m);
    expect(array_unique(array_map('mb_strtolower', $m[1])))->toHaveCount(3);
});

it('never produces a reserved device name (C8)', function (string $title, string $expected) {
    expect(grxName($title))->toBe($expected);
})->with([['CON', 'CON_'], ['nul', 'nul_'], ['com1', 'com1_'], ['LPT9 ', 'LPT9_ '], ['CONTENT', 'CONTENT'], ['con tent', 'con tent']]);

it('makes Windows-equal names unique with the material id on every member (C11)', function () {
    $body = grxBuild([[1, 'Lesson'], [2, 'lesson'], [3, 'Lesson', 'https://archive.org/download/x/a.mp4'], [4, 'Other'], [5, 'Same', ''], [6, 'Same ', '']]);
    expect($body)->toContain('\\Lesson (1).mp3')->toContain('\\lesson (2).mp3')->toContain('\\Lesson.mp4')
        ->toContain('\\Other.mp3')->toContain('\\Same (5)..GetRight')->toContain('\\Same  (6)..GetRight');
});

it('does not treat a space before the extension as a trailing space (C9)', function () {
    $body = grxBuild([[1, 'X '], [2, 'X']]);
    expect($body)->toContain('\\X .mp3.GetRight')->toContain('\\X.mp3.GetRight');
});

it('keeps paths within 259 characters without losing the material id (C12)', function () {
    $long = str_repeat('كلمة ', 70);
    $body = grxBuild([[123456, $long]], str_repeat('س', 30));
    preg_match('/^File: (.*)\r$/mu', $body, $m);
    expect(mb_strlen($m[1]))->toBeLessThanOrEqual(259)->and($m[1])->toEndWith(' (123456).mp3.GetRight');
});

// ─── links and extensions (ADR-GRX-03, C5, C10) ────────────────────────────────────────────────────────────────

it('writes valid URLs per the approved rules', function (string $stored, string $expected) {
    expect(grxUrl($stored))->toBe($expected)->and(grxUrl($expected))->toBe($expected);   // idempotent
})->with([
    'plain' => ['https://archive.org/download/x/a.mp3', 'https://archive.org/download/x/a.mp3'],
    'existing %XX not re-encoded' => ['https://archive.org/download/x/a%D9%A5%20b.mp3', 'https://archive.org/download/x/a%D9%A5%20b.mp3'],
    'Arabic-Indic digits (real #134918 shape)' => ['https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_٢٣_-__kef.mp4', 'https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_%D9%A2%D9%A3_-__kef.mp4'],
    'Arabic letters next to %20' => ['https://archive.org/download/m/غيــر%20حياتك.mp3', 'https://archive.org/download/m/%D8%BA%D9%8A%D9%80%D9%80%D8%B1%20%D8%AD%D9%8A%D8%A7%D8%AA%D9%83.mp3'],
    'leading and trailing whitespace trimmed' => [" https://archive.org/download/x/a.mp3 \t", 'https://archive.org/download/x/a.mp3'],
    'square brackets kept' => ['https://archive.org/download/x/a_[1-2].mp4', 'https://archive.org/download/x/a_[1-2].mp4'],
    'internal space encoded (P4)' => ['https://archive.org/download/x/a b.mp4', 'https://archive.org/download/x/a%20b.mp4'],
    'literal space next to an existing %20, no double encoding (P4)' => ['https://archive.org/download/x/a%20b c.mp4', 'https://archive.org/download/x/a%20b%20c.mp4'],
    'space in the query (P4)' => ['https://example.com/a.mp3?t=a b', 'https://example.com/a.mp3?t=a%20b'],
    'space in the fragment kept' => ['https://example.com/a.mp3#x y', 'https://example.com/a.mp3#x y'],
    'malformed % kept, space encoded (real #158763 shape)' => ['https://archive.org/download/m/%D9%A4-_a _%D', 'https://archive.org/download/m/%D9%A4-_a%20_%D'],
    'query and fragment kept' => ['http://www.way2allah.com/modules.php?name=Khotab&op=getit&khid=1#top', 'http://www.way2allah.com/modules.php?name=Khotab&op=getit&khid=1#top'],
    'non-ASCII in the query encoded' => ['https://example.com/a.mp3?t=درس', 'https://example.com/a.mp3?t=%D8%AF%D8%B1%D8%B3'],
    'scheme and host untouched' => ['HTTPS://Archive.ORG/download/x/a.mp3', 'HTTPS://Archive.ORG/download/x/a.mp3'],
]);

it('protects signature-sensitive URLs: trimmed only, never encoded (best effort)', function (string $stored, string $expected) {
    expect(grxUrl($stored))->toBe($expected);
})->with([
    'S3 ASCII' => ['https://b.s3.amazonaws.com/a/b.mp4?X-Amz-Signature=abc&X-Amz-Credential=k', 'https://b.s3.amazonaws.com/a/b.mp4?X-Amz-Signature=abc&X-Amz-Credential=k'],
    'CloudFront' => [' https://d.cloudfront.net/a.mp4?Expires=1&Signature=x&Key-Pair-Id=y ', 'https://d.cloudfront.net/a.mp4?Expires=1&Signature=x&Key-Pair-Id=y'],
    'Azure SAS' => ['https://a.blob.core.windows.net/c/a.mp4?sv=2020&se=2030&sp=r&sig=x', 'https://a.blob.core.windows.net/c/a.mp4?sv=2020&se=2030&sp=r&sig=x'],
    'signed with existing %XX' => ['https://b.s3.amazonaws.com/%D9%A5.mp4?X-Amz-Signature=a', 'https://b.s3.amazonaws.com/%D9%A5.mp4?X-Amz-Signature=a'],
    'signed, encodable Arabic path left as is' => ['https://b.s3.amazonaws.com/درس.mp4?X-Amz-Signature=a', 'https://b.s3.amazonaws.com/درس.mp4?X-Amz-Signature=a'],
    'signed, unencodable path → visible fallback' => ['https://b.s3.amazonaws.com/٢٣.mp4?sig=a', 'https://b.s3.amazonaws.com/__.mp4?sig=a'],
    'signed with an internal space: unchanged' => ['https://b.s3.amazonaws.com/a b.mp4?X-Amz-Signature=a', 'https://b.s3.amazonaws.com/a b.mp4?X-Amz-Signature=a'],
    'look-alike path word is not a signature' => ['https://archive.org/download/signature/٢.mp4', 'https://archive.org/download/signature/%D9%A2.mp4'],
]);

// ─── retired archive.org storage nodes (ADR-GRX-03 addendum, solution design §20) ──────────────────────────────

it('writes retired archive.org storage-node links as the canonical archive.org download URL', function (string $stored, string $expected) {
    expect(grxUrl($stored))->toBe($expected)->and(grxUrl($expected))->toBe($expected);   // idempotent
})->with([
    'real #4864 (node answered 500, canonical 206)' => ['http://ia341012.us.archive.org/2/items/islamic_clips_22_2_2008/4864_1_raek-alshhd-1622008-.rmvb', 'https://archive.org/download/islamic_clips_22_2_2008/4864_1_raek-alshhd-1622008-.rmvb'],
    'real #20388 shape (host no longer resolves)' => ['http://ia700600.us.archive.org/23/items/santeryo223_way2allah/20388_1_a.rm', 'https://archive.org/download/santeryo223_way2allah/20388_1_a.rm'],
    'https node' => ['https://ia601301.us.archive.org/23/items/tghyan_alnfs/meqat_almo7been.mp4', 'https://archive.org/download/tghyan_alnfs/meqat_almo7been.mp4'],
    'host in upper case' => ['HTTP://IA601503.US.ARCHIVE.ORG/8/items/1112017_20170114/11-1-2017.mp3', 'https://archive.org/download/1112017_20170114/11-1-2017.mp3'],
    'existing %XX kept byte for byte' => ['https://ia800405.us.archive.org/4/items/muhammed_1_201605/%D8%A7%D9%84%20a.mp3', 'https://archive.org/download/muhammed_1_201605/%D8%A7%D9%84%20a.mp3'],
    'nested file path' => ['http://ia800300.us.archive.org/1/items/folder/sub/file.mp3', 'https://archive.org/download/folder/sub/file.mp3'],
    'surrounding whitespace trimmed first' => [" http://ia331419.us.archive.org/3/items/i/a.rmvb\t", 'https://archive.org/download/i/a.rmvb'],
    'literal space then P4' => ['http://ia331419.us.archive.org/3/items/i/a b.mp3', 'https://archive.org/download/i/a%20b.mp3'],
    'non-ASCII file then P1' => ['http://ia331419.us.archive.org/3/items/i/درس.mp3', 'https://archive.org/download/i/%D8%AF%D8%B1%D8%B3.mp3'],
]);

it('keeps every link outside the reviewed storage-node shape unchanged by the node rule', function (string $stored) {
    expect(grxUrl($stored))->toBe($stored)->and(KhotabGrxLink::storageNodeDownload($stored))->toBeNull();
})->with([
    'canonical https' => ['https://archive.org/download/x/a.mp3'],
    'canonical http (no scheme upgrade)' => ['http://archive.org/download/x/a.mp3'],
    'www canonical' => ['http://www.archive.org/download/x/a.mp3'],
    'archive.org /items/ without a node host' => ['http://archive.org/1/items/x/a.mp3'],
    'dn node (not in the reviewed host set)' => ['https://dn721605.ca.archive.org/0/items/en_lm_tst3_alesla7/mshhd_mheb.mp4'],
    'ia node without .us' => ['http://ia601503.archive.org/8/items/x/a.mp3'],
    'look-alike host' => ['http://ia601503.us.archive.org.example.com/8/items/x/a.mp3'],
    'other host' => ['https://example.com/8/items/x/a.mp3'],
    'query' => ['http://ia601503.us.archive.org/8/items/x/a.mp3?t=1'],
    'empty query' => ['http://ia601503.us.archive.org/8/items/x/a.mp3?'],
    'fragment' => ['http://ia601503.us.archive.org/8/items/x/a.mp3#t'],
    'empty fragment' => ['http://ia601503.us.archive.org/8/items/x/a.mp3#'],
    'explicit port' => ['http://ia601503.us.archive.org:80/8/items/x/a.mp3'],
    'user information' => ['http://u:p@ia601503.us.archive.org/8/items/x/a.mp3'],
    'node /download/ path' => ['http://ia601503.us.archive.org/download/x/a.mp3'],
    'node /details/ page' => ['http://ia601503.us.archive.org/details/x'],
    'non-numeric directory' => ['http://ia601503.us.archive.org/a/items/x/a.mp3'],
    'item without a file' => ['http://ia601503.us.archive.org/8/items/x'],
    'item with a trailing slash only' => ['http://ia601503.us.archive.org/8/items/x/'],
    'empty segment the helper would collapse (identity guard)' => ['http://ia601503.us.archive.org/8/items/x//a.mp3'],
    'trailing slash the helper would drop (identity guard)' => ['http://ia601503.us.archive.org/8/items/x/sub/'],
]);

it('never rewrites signed storage-node links', function () {
    $signed = 'http://ia601503.us.archive.org/8/items/x/a.mp3?X-Amz-Signature=abc';
    expect(grxUrl($signed))->toBe($signed);
});

it('pins the shared helper output the node rule relies on', function (string $stored, string $canonical) {
    expect(ArchiveOrgLink::normalize($stored))->toBe($canonical)
        ->and(KhotabGrxLink::storageNodeDownload($stored))->toBe($canonical);
})->with([
    'plain' => ['http://ia331419.us.archive.org/3/items/way2allah_islamics505/3_4_abt-nfsa.rmvb', 'https://archive.org/download/way2allah_islamics505/3_4_abt-nfsa.rmvb'],
    'percent-encoded' => ['https://ia601509.us.archive.org/21/items/osamaalgamal_yahoo_201511/%D8%A5%D8%B3%D9%84%D8%A7%D9%85.pdf', 'https://archive.org/download/osamaalgamal_yahoo_201511/%D8%A5%D8%B3%D9%84%D8%A7%D9%85.pdf'],
    'nested' => ['http://ia800300.us.archive.org/1/items/folder/sub/file.mp3', 'https://archive.org/download/folder/sub/file.mp3'],
]);

it('keeps the record, its name and extension, and logs nothing for a rewritten node link', function () {
    Log::spy();
    $export = new KhotabGrxExport;
    $body = grxBuild([[7, 'درس', 'http://ia331419.us.archive.org/3/items/i/a.RMVB']], 'S', 9, $export);
    $export->diagnostics()->flush(9, null);

    expect($body)->toBe("URL: https://archive.org/download/i/a.RMVB\r\nFile: C:\\Way2Allah\\S\\درس.rmvb.GetRight\r\n\r\n")
        ->and($export->diagnostics()->hasEvents())->toBeFalse();
    Log::shouldNotHaveReceived('warning');
});

it('writes values that are not usable URLs as stored, never repaired or dropped (C5)', function (string $stored, string $expected) {
    expect(grxUrl($stored))->toBe($expected);
})->with([
    'free text, unencodable (real #167049)' => ['تفسير جزء تبارك (٥)', 'تفسير جزء تبارك (_)'],
    'free text, encodable' => [' الحديث الاول "من عمل', ' الحديث الاول "من عمل'],
    'relative archive path' => ['/download/way2allah-islamoma-1927/a.mp4', '/download/way2allah-islamoma-1927/a.mp4'],
    'free text with spaces stays text (no %20)' => ['18ramadan 1.21 MB ', '18ramadan 1.21 MB '],
    'empty' => ['', ''],
    'doubled scheme' => ['httpshttps://archive.org/download/a/b.mp4', 'httpshttps://archive.org/download/a/b.mp4'],
    'non-ASCII host' => ['http://www.archive.orgموقعة/download/a.rmvb', 'http://www.archive.orgموقعة/download/a.rmvb'],
]);

it('extracts a safe extension from the link path (C10)', function (string $link, string $expected) {
    expect(KhotabGrxLink::extension($link))->toBe($expected);
})->with([
    ['https://archive.org/download/x/a.MP3', 'mp3'], ['http://ia3.us.archive.org/3/items/m/reaa.rmvb ', 'rmvb'],
    ['https://e.com/a.mp4?x=1.zip', 'mp4'], ['https://e.com/download/a', ''], ['free text without extension', ''],
    ['https://e.com/a.toolongext', ''], ['تفسير (٥).mp3', 'mp3'], ['', ''],
]);

// ─── HTTP: production incident, diagnostics, headers ───────────────────────────────────────────────────────────

function grxHttpFixture(): void
{
    InMemoryConnection::setup('main', [
        'nuke_islamic_series' => MainSchema::nukeIslamicSeries(),
        'nuke_islamic_khotab' => MainSchema::nukeIslamicKhotab(),
        'khotab_category_index' => MainSchema::khotabCategoryIndex(),
    ]);
    $m = DB::connection('main');
    $m->table('nuke_islamic_series')->insert(['id' => 12242, 'title' => 'الخروج من التيه']);
    $m->table('nuke_islamic_khotab')->insert([
        ['id' => 211486, 'ser_id' => 12242, 'hidden' => 0, 'link' => 'https://archive.org/download/Media-way2Allah_4643/%EF%B4%BF_arb3en.mp4',
            'title' => "أ\u{064E}ر\u{0652}ب\u{064E}ع\u{0650}ين\u{064E} س\u{064E}ن\u{064E}ة\u{064B} \u{06DB} ي\u{064E}ت\u{0650}يه\u{064F}ون\u{064E} ف\u{0650}ي ال\u{0652}أ\u{064E}ر\u{0652}ض\u{0650}- الخروج من التيه"],
        ['id' => 211487, 'ser_id' => 12242, 'hidden' => 0, 'link' => 'https://archive.org/download/Media-way2Allah_4643/b.mp4', 'title' => 'وكنت عليهم شهيدا'],
        ['id' => 211488, 'ser_id' => 12242, 'hidden' => 1, 'link' => 'https://archive.org/download/Media-way2Allah_4643/c.mp4', 'title' => 'مخفي'],
    ]);
    $m->table('khotab_category_index')->insert([['khotab_id' => 211486, 'category_id' => 38], ['khotab_id' => 211487, 'category_id' => 40]]);
}

it('answers the production incident URLs with a valid Windows-1256 file instead of a 500', function (string $url, int $records) {
    grxHttpFixture();
    $response = $this->get($url)->assertOk()
        ->assertHeader('Content-Type', 'application/force-download')
        ->assertHeader('Content-Disposition', "attachment; filename=Way2Allah-12242.grx; filename*=utf-8''".rawurlencode('Way2Allah-الخروج من التيه.grx'));
    $body = $response->getContent();
    expect($body)->not->toBe('')->and(mb_check_encoding($body, 'UTF-8'))->toBeFalse();
    $decoded = iconv('windows-1256', 'utf-8', $body);
    grxAssertStructure($decoded, $records);
    expect($decoded)->toContain("س\u{064E}ن\u{064E}ة\u{064B} ي\u{064E}ت\u{0650}يه\u{064F}ون\u{064E}")->not->toContain('مخفي');
})->with([['/khotab-series-12242-38.grx', 1], ['/khotab-series-12242.grx', 2]]);

it('logs one structured diagnostic per distinct problem and window, without stored values', function () {
    grxHttpFixture();
    DB::connection('main')->table('nuke_islamic_khotab')->insert(['id' => 5, 'ser_id' => 12242, 'hidden' => 0, 'link' => 'تفسير (٥)', 'title' => "طالوط \u{05D8}"]);
    Log::spy();

    $this->get('/khotab-series-12242.grx')->assertOk();
    $this->get('/khotab-series-12242.grx')->assertOk();      // identical repeat: not logged again
    $this->get('/khotab-series-12242-38.grx')->assertOk();   // different export, no event: nothing to log

    Log::shouldHaveReceived('warning')->once()->withArgs(function ($message, $context) {
        $json = json_encode($context, JSON_UNESCAPED_UNICODE);

        return $context['series_id'] === 12242 && $context['events']['character_fallback']['ids'] === [5]
            && $context['events']['link_invalid_altered']['codepoints'] === ['U+0665']
            && ! str_contains($json, 'طالوط') && ! str_contains($json, 'تفسير');
    });
    Log::shouldNotHaveReceived('error');
});

it('builds an RFC 6266 / RFC 8187 Content-Disposition header with an ASCII fallback (C13)', function (?string $title, string $expected) {
    grxHttpFixture();
    DB::connection('main')->table('nuke_islamic_series')->insert(['id' => 77, 'title' => $title]);
    DB::connection('main')->table('nuke_islamic_khotab')->insert(['id' => 9, 'ser_id' => 77, 'hidden' => 0, 'link' => 'https://archive.org/download/x/a.mp3', 'title' => 'a']);

    $response = $this->get('/khotab-series-77.grx')->assertOk()->assertHeader('Content-Disposition', $expected);
    expect($response->headers->get('Content-Disposition'))->not->toMatch('/[\x00-\x1F\x7F]/')
        ->and(iconv('windows-1256', 'utf-8', $response->getContent()))->toContain('URL: https://archive.org/download/x/a.mp3');
})->with([
    'Arabic' => ['الخروج من التيه', "attachment; filename=Way2Allah-77.grx; filename*=utf-8''".rawurlencode('Way2Allah-الخروج من التيه.grx')],
    'ASCII (unchanged form)' => ['My Series', 'attachment; filename="Way2Allah-My Series.grx"'],
    'ASCII with %' => ['100% Series', "attachment; filename=Way2Allah-77.grx; filename*=utf-8''Way2Allah-100%25%20Series.grx"],
    'quote, TAB, slash, colon' => ["دورة \"الطهارة\"\t2/3: ب", "attachment; filename=Way2Allah-77.grx; filename*=utf-8''".rawurlencode('Way2Allah-دورة  الطهارة  2-3_ ب.grx')],
    'CR/LF (header injection attempt)' => ["A\r\nSet-Cookie: x=1", 'attachment; filename="Way2Allah-A  Set-Cookie_ x=1.grx"'],
    'long title, 150 characters kept' => [str_repeat('ب', 300), "attachment; filename=Way2Allah-77.grx; filename*=utf-8''".rawurlencode('Way2Allah-'.str_repeat('ب', 150).'.grx')],
    'trailing dots and spaces' => ['سلسلة . ', "attachment; filename=Way2Allah-77.grx; filename*=utf-8''".rawurlencode('Way2Allah-سلسلة.grx')],
    'empty' => ['', 'attachment; filename=Way2Allah-77.grx'],
    'null' => [null, 'attachment; filename=Way2Allah-77.grx'],
]);
