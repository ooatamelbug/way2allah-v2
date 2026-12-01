<?php

/*
 * Phase 4 corrections (owner decisions D31–D34, 2026-11-29), through the real routes and actions on the SQLite `main`
 * fixture. The engine-specific half of D31 (MySQL 5.7 / MariaDB 10.11.19 collations) and the concurrent half of D32
 * run in the persistent concurrency harness (tests/Concurrency, scenarios D31 and D32).
 */

use App\Domain\Admin\Actions\Khotab\InsertKhotabItemAction;
use App\Domain\Admin\Actions\Khotab\InsertKhotabSeriesItemAction;
use App\Domain\Admin\Actions\Khotab\KhotabAdditionalAuthorCopies;
use App\Domain\Admin\Actions\Khotab\KhotabItemCreation;
use App\Domain\Admin\Actions\Mirrors\KhotabMirrorWriter;
use App\Domain\Admin\Support\ArabicCount;
use App\Domain\Content\Models\KhotabGroup;
use App\Domain\Content\Models\Series;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ContextualAdminHarness as H;
use Tests\Support\Fixtures\MainSchema;

uses(RefreshDatabase::class);

const KFC_LINK = 'https://archive.org/download/kfc/lecture.mp4';
const KFC_M = 'https://cdn.example/kfc/';

beforeEach(function () {
    H::setUp();
    foreach ([
        'nuke_islamic_locations' => MainSchema::nukeIslamicLocations(),
        'nuke_islamic_authors_location' => MainSchema::nukeIslamicAuthorsLocation(),
        'nuke_islamic_groups_location' => MainSchema::nukeIslamicGroupsLocation(),
        'nuke_islamic_series_location' => MainSchema::nukeIslamicSeriesLocation(),
    ] as $table => $schema) {
        Schema::connection('main')->create($table, $schema);
    }
    config(['admin_khotab.media_root' => sys_get_temp_dir().'/w2a-kfc-'.uniqid().'/media', 'media.base_url' => '/media']);
    Http::preventStrayRequests();
    foreach ([7 => 'محمد حسان', 8 => 'أحمد شاكر', 9 => 'إبراهيم الدويش'] as $id => $name) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => $name, 'prename' => '', 'vedio' => 0, 'audio' => 0, 'hidden' => 0]);
    }
    for ($id = 20; $id < 30; $id++) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => 'داعية '.$id, 'prename' => '', 'vedio' => 0, 'audio' => 0, 'hidden' => 0]);
    }
    $this->group = H::insert('nuke_islamic_groups', ['author_id' => 7, 'title' => 'مجموعة', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 0]);
    $this->series = H::insert('nuke_islamic_series', ['author_id' => 7, 'group_id' => 0, 'title' => 'سلسلة', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 0, 'lastupdate' => 1]);
    $this->boss = H::superAdmin('kfc-boss');
});

function kfc(): Connection
{
    return DB::connection('main');
}

function kfcForm(array $extra = []): array
{
    return $extra + ['link' => KFC_LINK, 'title' => 'لقاء مشترك', 'size' => '2', 'Location' => 0];
}

function kfcMirror(string $name, array $extra = []): array
{
    return $extra + ['link' => KFC_M.$name.'.mp4', 'comment' => 'تعليق', 'linksize_mb' => '1', 'vedio' => '1'];
}

function kfcState(): array
{
    $all = fn (string $t) => kfc()->table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

    return ['items' => $all('nuke_islamic_khotab'), 'mirrors' => $all('nuke_islamic_mirror'), 'families' => $all('khotab_material_families'),
        'members' => $all('khotab_material_family_members'), 'audit' => $all('admin_audit_log'),
        'authors' => kfc()->table('nuke_islamic_authors')->orderBy('id')->get(['id', 'vedio', 'audio'])->map(fn ($r) => (array) $r)->all()];
}

/** Pairs of links whose equality the database decides (D31) — on SQLite, its BINARY column comparison. */
function kfcCorpus(): array
{
    $u = 'https://archive.org/download/kfc/';

    return [
        'identical' => [$u.'a.mp4', $u.'a.mp4'],
        'case' => [$u.'a.mp4', $u.'A.MP4'],
        'trailing space' => [$u.'a.mp4', $u.'a.mp4 '],
        'accent' => [$u.'café.mp4', $u.'cafe.mp4'],
        'composed / decomposed' => [$u.'café.mp4', $u."cafe\u{0301}.mp4"],
        'arabic diacritics' => [$u.'مُحَمَّد.mp4', $u.'محمد.mp4'],
        'distinct' => [$u.'a.mp4', $u.'b.mp4'],
        'percent-encoded' => [$u.'A.mp4', $u.'%41.mp4'],
    ];
}

// ─── D31 — database-consistent duplicate detection ─────────────────────────────────────────────────────────────

it('D31. decides within-submission equality exactly as the comparison with a stored mirror', function () {
    $writer = app(KhotabMirrorWriter::class);
    foreach (kfcCorpus() as $case => [$a, $b]) {
        kfc()->table('nuke_islamic_mirror')->delete();
        kfc()->table('nuke_islamic_khotab')->delete();
        $item = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'x', 'vedio' => 1, 'link' => KFC_LINK, 'channel_id' => 0]);
        H::insert('nuke_islamic_mirror', ['khid' => $item, 'link' => $a, 'vedio' => 1]);

        $stored = $writer->existingForAuthorLinks(7, [$b]) !== [];
        $submitted = $writer->repeatedLinks([$a, $b]) !== [];

        expect($submitted)->toBe($stored, "case «{$case}»");
    }
    // The same function, on SQLite, is the BINARY comparison: only the identical pair is equal here.
    expect(array_keys(array_filter(kfcCorpus(), fn ($p) => $writer->repeatedLinks($p) !== [])))->toBe(['identical']);
});

it('D31. reports every repeat on its own row and maps existing conflicts by the same comparison', function () {
    $writer = app(KhotabMirrorWriter::class);
    expect($writer->repeatedLinks(['x', 'y', 'x', 'z', 'y', 'x']))->toBe([2 => 0, 4 => 1, 5 => 0])
        ->and($writer->equalLinks(['y', 'q'], ['x', 'y', 'z', 'y']))->toBe([[0, 1], [0, 3]])
        ->and($writer->repeatedLinks(['only']))->toBe([])
        ->and($writer->equalLinks([], ['x']))->toBe([]);
});

it('D31. a creation decides a repeated row and an existing mirror the same way (the SQLite fixture: byte equality)', function () {
    $item = H::insert('nuke_islamic_khotab', ['author' => 8, 'title' => 'عند أحمد', 'vedio' => 1, 'link' => 'https://x/p.mp4', 'channel_id' => 0]);
    H::insert('nuke_islamic_mirror', ['khid' => $item, 'link' => KFC_M.'stored.mp4', 'vedio' => 1]);
    $url = route('admin.khotab.authors.items.store', [7, 'video']);

    // A case variant is distinct both within the submission and against the stored mirror on this engine …
    $this->withSession(H::session($this->boss))->post($url, kfcForm(['additional_authors' => [8],
        'mirrors' => [kfcMirror('Stored'), ['link' => KFC_M.'STORED.mp4', 'vedio' => '1']]]))->assertSessionHasNoErrors();
    // … and the exact link is refused on both: on the repeated row, and against the stored mirror.
    $before = kfcState();
    $this->withSession(H::session($this->boss))->post($url, kfcForm(['link' => 'https://archive.org/download/kfc/2.mp4', 'additional_authors' => [8],
        'mirrors' => [kfcMirror('new'), kfcMirror('new'), kfcMirror('stored')]]))
        ->assertSessionHasErrors([
            'mirrors.1.link' => 'هذه الوصلة مكررة في النموذج (هي نفسها الوصلة البديلة رقم 1).',
            'mirrors.2.link' => 'هذه الوصلة البديلة مضافة بالفعل لدى: أحمد شاكر (المادة #'.$item.'، الوصلة #1)',
        ]);
    expect(kfcState())->toBe($before);
});

it('D31. keeps D6: a mirror equal to the material\'s own link is accepted', function () {
    $this->withSession(H::session($this->boss))->post(route('admin.khotab.authors.items.store', [7, 'video']),
        kfcForm(['additional_authors' => [8], 'mirrors' => [['link' => KFC_LINK, 'vedio' => '1']]]))->assertSessionHasNoErrors();
    expect(kfc()->table('nuke_islamic_mirror')->where('link', KFC_LINK)->count())->toBe(2);
});

// ─── D32 — authorization on the locked container ───────────────────────────────────────────────────────────────

it('D32. revalidates the section on the locked group / series row: a stale loaded container never authorizes', function (string $flow, array $additional, array $mirrors) {
    $videoOnly = H::admin(['khotab.additem', 'khotab.addmirror', 'khotab.media_video'], 'kfc-video-'.$flow.count($additional).count($mirrors));
    $container = $flow === 'group' ? KhotabGroup::query()->findOrFail($this->group) : Series::query()->findOrFail($this->series);
    // The container as the route bound it (video); its row then changes section before the creation's lock.
    kfc()->table($flow === 'group' ? 'nuke_islamic_groups' : 'nuke_islamic_series')->where('id', $container->id)->update(['vedio' => 0]);
    $before = kfcState();

    $action = app($flow === 'group' ? InsertKhotabItemAction::class : InsertKhotabSeriesItemAction::class);
    expect(fn () => $action->execute($videoOnly, $container, kfcForm(['additional_authors' => $additional, 'mirrors' => $mirrors])))
        ->toThrow(AuthorizationException::class);
    expect(kfcState())->toBe($before);

    // The same request with the section unchanged succeeds (the revalidation refuses only the stale case).
    kfc()->table($flow === 'group' ? 'nuke_islamic_groups' : 'nuke_islamic_series')->where('id', $container->id)->update(['vedio' => 1]);
    $action->execute($videoOnly, $container->fresh(), kfcForm(['additional_authors' => $additional, 'mirrors' => $mirrors]));
    expect(kfc()->table('nuke_islamic_khotab')->count())->toBe(1 + count($additional));
})->with([
    'group, single author' => ['group', [], []],
    'group, multi-author with mirrors' => ['group', [8, 9], [['link' => KFC_M.'g.mp4', 'vedio' => '1']]],
    'series, single author' => ['series', [], []],
    'series, multi-author with mirrors' => ['series', [8], [['link' => KFC_M.'s.mp4', 'vedio' => '1']]],
]);

// ─── D33 — mirror audit source ─────────────────────────────────────────────────────────────────────────────────

it('D33. single-mirror rows say source: single, creation rows source: creation; every other field is kept', function () {
    $item = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'x', 'vedio' => 1, 'link' => KFC_LINK, 'channel_id' => 0]);
    $this->withSession(H::session($this->boss))->post(route('admin.mirrors.khotab.store', $item),
        ['link' => KFC_M.'one.mp4', 'comment' => 'c', 'linksize_mb' => '1', 'vedio' => '1'])->assertSessionHasNoErrors();

    $rows = kfc()->table('admin_audit_log')->where('action', 'add_mirror')->orderBy('id')->get();
    expect($rows)->toHaveCount(2);
    $mirrorId = (int) kfc()->table('nuke_islamic_mirror')->value('id');
    expect(json_decode($rows[0]->metadata, true))->toBe(['item_id' => $item, 'link' => KFC_M.'one.mp4', 'comment' => 'c', 'linksize' => 1048576, 'vedio' => 1, 'backupme' => 0, 'source' => 'single'])
        ->and(json_decode($rows[1]->metadata, true))->toBe(['mirror_id' => $mirrorId, 'source' => 'single']);

    $this->withSession(H::session($this->boss))->post(route('admin.khotab.authors.items.store', [7, 'video']),
        kfcForm(['link' => 'https://archive.org/download/kfc/c.mp4', 'mirrors' => [kfcMirror('c')]]))->assertSessionHasNoErrors();
    $sources = kfc()->table('admin_audit_log')->where('action', 'add_mirror')->orderBy('id')->pluck('metadata')
        ->map(fn ($m) => json_decode($m, true)['source'])->all();
    expect($sources)->toBe(['single', 'single', 'creation', 'creation']);
});

// ─── D34 — creation success messages ───────────────────────────────────────────────────────────────────────────

it('D34. keeps the messages without mirrors and summarizes the committed mirrors otherwise', function (array $additional, int $mirrors, string $expected) {
    $before = (int) (kfc()->table('nuke_islamic_khotab')->max('id') ?? 0);
    $rows = array_map(fn (int $i) => kfcMirror('m'.$i), range(1, max(1, $mirrors)));
    $response = $this->withSession(H::session($this->boss))->post(route('admin.khotab.authors.items.store', [7, 'video']),
        kfcForm(['additional_authors' => $additional, 'mirrors' => $mirrors > 0 ? $rows : []]));
    $ids = kfc()->table('nuke_islamic_khotab')->where('id', '>', $before)->orderBy('id')->pluck('id')->all();

    $response->assertSessionHasNoErrors()->assertSessionHas('contextual_admin_success', str_replace('{ids}', implode('، #', $ids), $expected));
})->with([
    'single, no mirrors' => [[], 0, 'تمت إضافة المادة'],
    'multi, no mirrors' => [[8, 9], 0, 'تمت إضافة المادة لـ 3 دعاة (المواد: #{ids})'],
    'single, 1 mirror' => [[], 1, 'تمت إضافة مادة واحدة (#{ids})، وأُضيفت إليها وصلة بديلة واحدة.'],
    'single, 2 mirrors' => [[], 2, 'تمت إضافة مادة واحدة (#{ids})، وأُضيفت إليها وصلتان بديلتان.'],
    'single, 10 mirrors' => [[], 10, 'تمت إضافة مادة واحدة (#{ids})، وأُضيفت إليها 10 وصلات بديلة.'],
    'two authors, 1 mirror' => [[8], 1, 'تمت إضافة مادتين (المواد: #{ids})، وأُضيفت إلى كل مادة وصلة بديلة واحدة، أي وصلتان بديلتان في المجموع.'],
    'three authors, 2 mirrors' => [[8, 9], 2, 'تمت إضافة 3 مواد (المواد: #{ids})، وأُضيفت إلى كل مادة وصلتان بديلتان، أي 6 وصلات بديلة في المجموع.'],
    'eleven authors, 10 mirrors' => [range(20, 29), 10, 'تمت إضافة 11 مادة (المواد: #{ids})، وأُضيفت إلى كل مادة 10 وصلات بديلة، أي 110 وصلات بديلة في المجموع.'],
]);

it('D34. never reports success for a refused creation, and counts only from the committed result', function () {
    kfc()->statement("CREATE TRIGGER kfc_fail BEFORE INSERT ON nuke_islamic_mirror WHEN NEW.link LIKE '%last%' BEGIN SELECT RAISE(ABORT, 'forced failure'); END");
    $before = kfcState();
    try {
        $this->withoutExceptionHandling()->withSession(H::session($this->boss))->post(route('admin.khotab.authors.items.store', [7, 'video']),
            kfcForm(['additional_authors' => [8], 'mirrors' => [kfcMirror('a'), kfcMirror('last')]]));
        $this->fail('the forced failure must surface');
    } catch (Throwable $e) {
        expect($e->getMessage())->toContain('forced failure');
    }
    expect(kfcState())->toBe($before)->and(session('contextual_admin_success'))->toBeNull();

    expect((new KhotabItemCreation(5, [8 => 6]))->withMirrors(3)->totalMirrors())->toBe(6)
        ->and(KhotabAdditionalAuthorCopies::successMessage(new KhotabItemCreation(5)))->toBe('تمت إضافة المادة');
});

it('D34. Arabic number agreement', function () {
    $m = fn (int $n) => ArabicCount::nominative($n, ArabicCount::MIRROR);
    $g = fn (int $n) => ArabicCount::genitive($n, ArabicCount::MATERIAL);
    expect([$m(1), $m(2), $m(3), $m(10), $m(11), $m(99), $m(100), $m(103), $m(110), $m(111)])->toBe([
        'وصلة بديلة واحدة', 'وصلتان بديلتان', '3 وصلات بديلة', '10 وصلات بديلة', '11 وصلة بديلة', '99 وصلة بديلة',
        '100 وصلة بديلة', '103 وصلات بديلة', '110 وصلات بديلة', '111 وصلة بديلة',
    ])->and([$g(1), $g(2), $g(3), $g(11)])->toBe(['مادة واحدة', 'مادتين', '3 مواد', '11 مادة']);
});
