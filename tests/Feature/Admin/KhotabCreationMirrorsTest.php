<?php

/*
 * Phase 4 — the shared Khotab mirror writer (4A) and mirrors at material creation (4B): design §4, §10; D4, D5, D6,
 * D10, D12, D21, D30. Through the real routes on in-memory SQLite; database state, not only responses. Real
 * concurrency, the maximum-size transaction and lock contention run on disposable MySQL 5.7 / MariaDB 10.11.19
 * databases (design §23).
 */

use App\Domain\Admin\Actions\Khotab\InsertKhotabAuthorItemAction;
use App\Domain\Admin\Actions\Mirrors\KhotabMirrorWriter;
use App\Domain\Content\Models\Author;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\ContextualAdminHarness as H;
use Tests\Support\Fixtures\MainSchema;

uses(RefreshDatabase::class);

const KCM_LINK = 'https://archive.org/download/kcm/lecture.mp4';
const KCM_M = 'https://cdn.example/kcm/';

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
    config(['admin_khotab.media_root' => sys_get_temp_dir().'/w2a-kcm-'.uniqid().'/media', 'media.base_url' => '/media']);
    Http::preventStrayRequests();

    foreach ([7 => 'محمد حسان', 8 => 'أحمد شاكر', 9 => 'إبراهيم الدويش'] as $id => $name) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => $name, 'prename' => '', 'vedio' => 0, 'audio' => 0, 'hidden' => 0]);
    }
    for ($id = 20; $id < 30; $id++) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => 'داعية '.$id, 'prename' => '', 'vedio' => 0, 'audio' => 0, 'hidden' => 0]);
    }
    H::insert('nuke_sat_channels', ['id' => 3, 'title' => 'قناة']);
    $this->group = H::insert('nuke_islamic_groups', ['author_id' => 7, 'title' => 'مجموعة', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 0]);
    $this->series = H::insert('nuke_islamic_series', ['author_id' => 7, 'group_id' => 0, 'title' => 'سلسلة', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 3, 'count' => 0, 'lastupdate' => 1]);
    $this->boss = H::superAdmin('kcm-boss');
});

function kcm(): Connection
{
    return DB::connection('main');
}

function kcmUrls($test, string $context): array
{
    return match ($context) {
        'author' => [route('admin.khotab.authors.items.store', [7, 'video']), route('admin.khotab.authors.items.create', [7, 'video'])],
        'group' => [route('admin.khotab.groups.items.store', $test->group), route('admin.khotab.groups.items.create', $test->group)],
        'series' => [route('admin.khotab.series.items.store', $test->series), route('admin.khotab.series.items.create', $test->series)],
    };
}

function kcmForm(array $extra = []): array
{
    return $extra + ['link' => KCM_LINK, 'title' => 'لقاء مشترك', 'size' => '2', 'Location' => 0, 'Channel' => 3];
}

function kcmMirror(string $name, array $extra = []): array
{
    return $extra + ['link' => KCM_M.$name.'.mp4', 'comment' => 'تعليق '.$name, 'linksize_mb' => '1.5', 'vedio' => '1'];
}

/** Everything a creation can change, to prove a refusal or a rollback changed nothing. */
function kcmState(): array
{
    $all = fn (string $t) => kcm()->table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

    return [
        'items' => $all('nuke_islamic_khotab'), 'mirrors' => $all('nuke_islamic_mirror'), 'families' => $all('khotab_material_families'),
        'members' => $all('khotab_material_family_members'), 'audit' => $all('admin_audit_log'),
        'authors' => kcm()->table('nuke_islamic_authors')->orderBy('id')->get(['id', 'vedio', 'audio'])->map(fn ($r) => (array) $r)->all(),
        'containers' => [kcm()->table('nuke_islamic_groups')->pluck('count')->all(), kcm()->table('nuke_islamic_series')->pluck('count')->all()],
    ];
}

/** Posts a creation; returns the new material ids in creation order (primary first). */
function kcmCreate($test, string $context, array $mirrors, array $additional = [], ?string $link = null): array
{
    $before = (int) (kcm()->table('nuke_islamic_khotab')->max('id') ?? 0);
    $test->withSession(H::session($test->boss))->post(kcmUrls($test, $context)[0], kcmForm(['link' => $link ?? KCM_LINK, 'mirrors' => $mirrors, 'additional_authors' => $additional]))
        ->assertSessionHasNoErrors()->assertRedirect();

    return kcm()->table('nuke_islamic_khotab')->where('id', '>', $before)->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
}

function kcmMirrorsOf(int $khid): array
{
    return kcm()->table('nuke_islamic_mirror')->where('khid', $khid)->orderBy('id')->get(['link', 'comment', 'linksize', 'vedio', 'backupme'])->map(fn ($r) => (array) $r)->all();
}

// ─── Phase 4A: the writer's contract ────────────────────────────────────────────────────────────────────────────

it('4A. the shared writer refuses to write outside the caller\'s transaction', function () {
    $item = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'x', 'vedio' => 1, 'link' => KCM_LINK, 'channel_id' => 0]);

    expect(fn () => app(KhotabMirrorWriter::class)->insert($this->boss, $item, KhotabMirrorWriter::columns(kcmMirror('a')), time(), null))
        ->toThrow(LogicException::class, 'inside the caller');
    expect(kcm()->table('nuke_islamic_mirror')->count())->toBe(0);
});

// ─── without mirrors ────────────────────────────────────────────────────────────────────────────────────────────

it('creates exactly as before when no mirror is submitted (also with empty rows only)', function (string $context) {
    $ids = kcmCreate($this, $context, [['link' => '', 'comment' => '', 'linksize_mb' => '', 'vedio' => '1']]);

    expect($ids)->toHaveCount(1)
        ->and(kcm()->table('nuke_islamic_mirror')->count())->toBe(0)
        ->and((int) kcm()->table('nuke_islamic_khotab')->value('mirror'))->toBe(0)
        ->and(kcm()->table('admin_audit_log')->pluck('action')->all())->toBe(['add_item'])
        ->and(kcm()->table('khotab_material_families')->count())->toBe(0);
})->with(['author', 'group', 'series']);

// ─── single-author with mirrors ─────────────────────────────────────────────────────────────────────────────────

it('single-author creation writes every mirror on the material, in order, with the mirror page\'s columns', function (string $context) {
    [$id] = kcmCreate($this, $context, [
        kcmMirror('a'),
        kcmMirror('b', ['vedio' => '0', 'backupme' => '1', 'linksize_mb' => '', 'comment' => '']),
        kcmMirror('main', ['link' => KCM_LINK]),                     // equal to the material's own link: allowed (D6)
    ]);

    $item = kcm()->table('nuke_islamic_khotab')->where('id', $id)->first();
    expect(kcmMirrorsOf($id))->toBe([
        ['link' => KCM_M.'a.mp4', 'comment' => 'تعليق a', 'linksize' => 1572864, 'vedio' => 1, 'backupme' => 0],
        ['link' => KCM_M.'b.mp4', 'comment' => '', 'linksize' => 0, 'vedio' => 0, 'backupme' => 1],
        ['link' => KCM_LINK, 'comment' => 'تعليق main', 'linksize' => 1572864, 'vedio' => 1, 'backupme' => 0],
    ])
        ->and((int) $item->mirror)->toBe(3)
        ->and((int) $item->lastmirror)->toBe((int) kcm()->table('nuke_islamic_mirror')->max('time'))
        ->and(kcm()->table('khotab_material_families')->count())->toBe(0);

    // the quality / backup columns keep their table defaults, as on the mirror page: compared with a bare insert
    $row = (array) kcm()->table('nuke_islamic_mirror')->first();
    kcm()->table('nuke_islamic_mirror')->insert(['khid' => 999, 'link' => 'x']);
    $fresh = (array) kcm()->table('nuke_islamic_mirror')->where('khid', 999)->first();
    foreach (array_diff(array_keys($fresh), ['id', 'khid', 'link', 'comment', 'linksize', 'vedio', 'backupme', 'time']) as $column) {
        expect($row[$column])->toBe($fresh[$column]);
    }

    // the existing pair of audit rows per mirror, plus source: creation, no family
    $audit = kcm()->table('admin_audit_log')->where('action', 'add_mirror')->orderBy('id')->get();
    $mirrorIds = kcm()->table('nuke_islamic_mirror')->where('khid', $id)->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
    expect($audit)->toHaveCount(6)
        ->and($audit->map(fn ($r) => [$r->entity_type, (int) $r->entity_id])->all())->toBe([
            ['mirror', $mirrorIds[0]], ['item', $id], ['mirror', $mirrorIds[1]], ['item', $id], ['mirror', $mirrorIds[2]], ['item', $id],
        ])
        ->and(json_decode((string) $audit[0]->metadata, true))->toBe(['item_id' => $id, 'link' => KCM_M.'a.mp4', 'comment' => 'تعليق a', 'linksize' => 1572864, 'vedio' => 1, 'backupme' => 0, 'source' => 'creation'])
        ->and(json_decode((string) $audit[1]->metadata, true))->toBe(['mirror_id' => $mirrorIds[0], 'source' => 'creation']);
})->with(['author', 'group', 'series']);

// ─── multi-author with mirrors ──────────────────────────────────────────────────────────────────────────────────

it('3 authors × 2 mirrors: 3 materials, 1 family, 3 memberships, 6 independent mirrors in order', function (string $context) {
    $ids = kcmCreate($this, $context, [kcmMirror('a'), kcmMirror('b', ['vedio' => '0'])], [9, 8]);
    $family = (int) kcm()->table('khotab_material_families')->value('id');

    expect($ids)->toHaveCount(3)
        ->and(kcm()->table('khotab_material_families')->count())->toBe(1)
        ->and(kcm()->table('khotab_material_family_members')->orderBy('position')->pluck('khotab_id')->map(fn ($v) => (int) $v)->all())->toBe($ids)
        ->and(kcm()->table('nuke_islamic_mirror')->count())->toBe(6);
    foreach ($ids as $id) {
        expect(array_column(kcmMirrorsOf($id), 'link'))->toBe([KCM_M.'a.mp4', KCM_M.'b.mp4'])
            ->and(array_column(kcmMirrorsOf($id), 'vedio'))->toBe([1, 0])
            ->and((int) kcm()->table('nuke_islamic_khotab')->where('id', $id)->value('mirror'))->toBe(2);
    }
    // mirrors are written after the family, primary first, each material's in the submitted order
    expect(kcm()->table('nuke_islamic_mirror')->orderBy('id')->pluck('khid')->map(fn ($v) => (int) $v)->all())->toBe([$ids[0], $ids[0], $ids[1], $ids[1], $ids[2], $ids[2]])
        ->and(kcm()->table('admin_audit_log')->where('action', 'add_mirror')->get()->map(fn ($r) => json_decode((string) $r->metadata, true)['family_id'] ?? null)->unique()->all())->toBe([$family])
        ->and(kcm()->table('admin_audit_log')->where('action', 'add_mirror')->count())->toBe(12);
})->with(['author', 'group', 'series']);

it('the maximum submission: 11 materials × 10 mirrors = 110 mirror rows, 220 audit rows, counters 10 each', function () {
    $mirrors = array_map(fn (int $i) => kcmMirror('m'.$i, ['vedio' => (string) ($i % 2)]), range(0, 9));

    $ids = kcmCreate($this, 'author', $mirrors, range(20, 29));

    expect($ids)->toHaveCount(11)
        ->and(kcm()->table('nuke_islamic_mirror')->count())->toBe(110)
        ->and(kcm()->table('admin_audit_log')->where('action', 'add_mirror')->count())->toBe(220)
        ->and(kcm()->table('nuke_islamic_khotab')->pluck('mirror')->map(fn ($v) => (int) $v)->unique()->all())->toBe([10])
        ->and(kcm()->table('khotab_material_family_members')->count())->toBe(11);
    foreach ($ids as $id) {
        expect(array_column(kcmMirrorsOf($id), 'link'))->toBe(array_column($mirrors, 'link'));
    }
});

// ─── limits, validation, tampering ──────────────────────────────────────────────────────────────────────────────

it('refuses more than 10 mirrors, in the request and in the action, writing nothing', function () {
    $before = kcmState();
    $eleven = array_map(fn (int $i) => kcmMirror('x'.$i), range(0, 10));

    $this->withSession(H::session($this->boss))->post(kcmUrls($this, 'group')[0], kcmForm(['mirrors' => $eleven]))
        ->assertSessionHasErrors(['mirrors' => 'يمكن إضافة 10 وصلات بديلة على الأكثر مع المادة.']);
    expect(kcmState())->toBe($before);

    // bypassing the request: the action enforces the limit too
    expect(fn () => app(InsertKhotabAuthorItemAction::class)->execute($this->boss, Author::query()->findOrFail(7), 1, kcmForm(['mirrors' => $eleven])))
        ->toThrow(ValidationException::class);
    expect(kcmState())->toBe($before);
});

it('refuses tampered mirror input, row by row, writing nothing', function (mixed $mirrors, string $key) {
    $before = kcmState();

    $this->withSession(H::session($this->boss))->post(kcmUrls($this, 'author')[0], kcmForm(['mirrors' => $mirrors]))->assertSessionHasErrors($key);

    expect(kcmState())->toBe($before);
})->with([
    'not a list' => ['x', 'mirrors'],
    'a row that is not a list' => [['x'], 'mirrors.0'],
    'no link' => [[['comment' => 'c', 'vedio' => '1']], 'mirrors.0.link'],
    'bad type' => [[kcmMirror('a'), kcmMirror('b', ['vedio' => '5'])], 'mirrors.1.vedio'],
    'no type' => [[['link' => KCM_M.'z.mp4']], 'mirrors.0.vedio'],
    'negative size' => [[kcmMirror('a', ['linksize_mb' => '-1'])], 'mirrors.0.linksize_mb'],
    'long comment' => [[kcmMirror('a', ['comment' => str_repeat('ت', 256)])], 'mirrors.0.comment'],
    'long link' => [[kcmMirror('a', ['link' => 'https://x/'.str_repeat('a', 2048)])], 'mirrors.0.link'],
]);

// ─── duplicates ─────────────────────────────────────────────────────────────────────────────────────────────────

it('refuses a link repeated in the same submission, on the repeated row', function () {
    $before = kcmState();

    $this->withSession(H::session($this->boss))->post(kcmUrls($this, 'author')[0], kcmForm(['mirrors' => [kcmMirror('a'), kcmMirror('b'), ['link' => KCM_M.'a.mp4', 'vedio' => '1']], 'additional_authors' => [8]]))
        ->assertSessionHasErrors(['mirrors.2.link' => 'هذه الوصلة مكررة في النموذج (هي نفسها الوصلة البديلة رقم 1).']);

    expect(kcmState())->toBe($before);
});

it('refuses mirrors already used by the primary or any additional author, naming every conflict', function () {
    $p = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'عند محمد', 'vedio' => 1, 'link' => 'https://x/p.mp4', 'channel_id' => 0]);
    $c = H::insert('nuke_islamic_khotab', ['author' => 9, 'title' => 'عند إبراهيم', 'vedio' => 0, 'link' => 'https://x/c.mp4', 'channel_id' => 0]);
    $m1 = H::insert('nuke_islamic_mirror', ['khid' => $p, 'link' => KCM_M.'a.mp4', 'vedio' => 1]);
    $m2 = H::insert('nuke_islamic_mirror', ['khid' => $c, 'link' => KCM_M.'a.mp4', 'vedio' => 1]);
    $m3 = H::insert('nuke_islamic_mirror', ['khid' => $c, 'link' => KCM_M.'c.mp4', 'vedio' => 1]);
    H::insert('nuke_islamic_mirror', ['khid' => 12345, 'link' => KCM_M.'b.mp4', 'vedio' => 1]);   // orphan: invisible, as in OLD
    $before = kcmState();

    $this->withSession(H::session($this->boss))->post(kcmUrls($this, 'group')[0], kcmForm(['mirrors' => [kcmMirror('a'), kcmMirror('b'), kcmMirror('c')], 'additional_authors' => [8, 9]]))
        ->assertSessionHasErrors([
            'mirrors.0.link' => 'هذه الوصلة البديلة مضافة بالفعل لدى: محمد حسان (المادة #'.$p.'، الوصلة #'.$m1.')، إبراهيم الدويش (المادة #'.$c.'، الوصلة #'.$m2.')',
            'mirrors.2.link' => 'هذه الوصلة البديلة مضافة بالفعل لدى: إبراهيم الدويش (المادة #'.$c.'، الوصلة #'.$m3.')',
        ])
        ->assertSessionDoesntHaveErrors(['mirrors.1.link']);
    expect(kcmState())->toBe($before);
    expect(session()->getOldInput('mirrors'))->toHaveCount(3);                     // the admin can correct and retry

    // the same link on a DIFFERENT author's existing material is not a conflict for these authors
    $ids = kcmCreate($this, 'group', [kcmMirror('b')], [8], 'https://archive.org/download/kcm/other.mp4');
    expect($ids)->toHaveCount(2);
});

// ─── authorization ──────────────────────────────────────────────────────────────────────────────────────────────

it('hides the mirror section without khotab.addmirror and refuses posted mirrors, still creating without them', function () {
    $admin = H::admin(['khotab.additem', ...H::BOTH_SECTIONS], 'kcm-no-mirror');
    [$store, $create] = kcmUrls($this, 'author');

    $this->withSession(H::session($admin))->get($create)->assertOk()->assertDontSee('data-creation-mirrors', false);
    $this->withSession(H::session($this->boss))->get($create)->assertOk()->assertSee('data-creation-mirrors', false)->assertSee('وصلات بديلة (اختياري)');

    $before = kcmState();
    $this->withSession(H::session($admin))->post($store, kcmForm(['mirrors' => [kcmMirror('a')]]))->assertStatus(403);
    expect(kcmState())->toBe($before);

    $this->withSession(H::session($admin))->post($store, kcmForm())->assertSessionHasNoErrors()->assertRedirect();
    expect(kcm()->table('nuke_islamic_khotab')->count())->toBe(1)->and(kcm()->table('nuke_islamic_mirror')->count())->toBe(0);
});

it('requires khotab.addmirror in the creation\'s section', function () {
    $audioOnly = H::admin(['khotab.additem', 'khotab.addmirror', 'khotab.media_audio'], 'kcm-audio');
    $before = kcmState();

    $this->withSession(H::session($audioOnly))->post(route('admin.khotab.authors.items.store', [7, 'video']), kcmForm(['mirrors' => [kcmMirror('a')]]))->assertStatus(403);
    expect(kcmState())->toBe($before);

    $this->withSession(H::session($audioOnly))->post(route('admin.khotab.authors.items.store', [7, 'audio']), kcmForm(['mirrors' => [kcmMirror('a', ['vedio' => '0'])]]))->assertSessionHasNoErrors();
    expect(kcm()->table('nuke_islamic_mirror')->count())->toBe(1);
});

// ─── atomicity ──────────────────────────────────────────────────────────────────────────────────────────────────

it('rolls everything back when a mirror insert fails — including the last mirror of the last material', function (string $context, string $when) {
    kcm()->statement("CREATE TRIGGER kcm_fail BEFORE INSERT ON nuke_islamic_mirror WHEN {$when} BEGIN SELECT RAISE(ABORT, 'forced failure'); END");
    $before = kcmState();

    $this->withSession(H::session($this->boss))->post(kcmUrls($this, $context)[0], kcmForm(['mirrors' => [kcmMirror('a'), kcmMirror('b'), kcmMirror('last')], 'additional_authors' => [8, 9]]))
        ->assertStatus(500);

    expect(kcmState())->toBe($before);
})->with([
    'first mirror, author flow' => ['author', "NEW.link = '".KCM_M."a.mp4'"],
    'last mirror of the last material, group flow' => ['group', "NEW.link = '".KCM_M."last.mp4' AND NEW.khid = (SELECT MAX(id) FROM nuke_islamic_khotab)"],
    'last mirror of the last material, series flow' => ['series', "NEW.link = '".KCM_M."last.mp4' AND NEW.khid = (SELECT MAX(id) FROM nuke_islamic_khotab)"],
]);

it('rolls everything back when the parent counter or an audit row of a mirror fails', function (string $table, string $when) {
    kcm()->statement('CREATE TRIGGER kcm_fail BEFORE '.($table === 'nuke_islamic_khotab' ? 'UPDATE' : 'INSERT')." ON {$table} WHEN {$when} BEGIN SELECT RAISE(ABORT, 'forced failure'); END");
    $before = kcmState();

    $this->withSession(H::session($this->boss))->post(kcmUrls($this, 'author')[0], kcmForm(['mirrors' => [kcmMirror('a'), kcmMirror('b')], 'additional_authors' => [8]]))->assertStatus(500);

    expect(kcmState())->toBe($before);
})->with([
    'counter of the last material' => ['nuke_islamic_khotab', 'NEW.mirror = 2 AND NEW.author = 8'],
    'last audit row' => ['admin_audit_log', "NEW.action = 'add_mirror' AND NEW.entity_type = 'item' AND (SELECT COUNT(*) FROM admin_audit_log WHERE action = 'add_mirror') = 7"],
]);

// ─── after creation: historical behaviour and independence ──────────────────────────────────────────────────────

it('leaves historical materials and the single-mirror page as they were', function () {
    $old = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'قديمة', 'vedio' => 1, 'link' => 'https://x/old.mp4', 'channel_id' => 0, 'mirror' => 1]);
    H::insert('nuke_islamic_mirror', ['khid' => $old, 'link' => KCM_M.'old.mp4', 'vedio' => 1]);
    kcmCreate($this, 'author', [kcmMirror('a')], [8]);

    expect(kcmMirrorsOf($old))->toHaveCount(1)->and((int) kcm()->table('nuke_islamic_khotab')->where('id', $old)->value('mirror'))->toBe(1);

    $this->withSession(H::session($this->boss))->post(route('admin.mirrors.khotab.store', $old), ['link' => KCM_M.'a.mp4', 'vedio' => '1'])
        ->assertSessionHasErrors('link');                                           // author 7 now has it (on the new material)
    $this->withSession(H::session($this->boss))->post(route('admin.mirrors.khotab.store', $old), ['link' => KCM_M.'new.mp4', 'vedio' => '1'])
        ->assertSessionHasNoErrors();
    expect(kcmMirrorsOf($old))->toHaveCount(2);
});

it('keeps every created mirror independent: editing or deleting one changes no other material or mirror', function () {
    [$primary, $copy] = kcmCreate($this, 'author', [kcmMirror('a'), kcmMirror('b')], [8]);
    $copyMirror = (int) kcm()->table('nuke_islamic_mirror')->where('khid', $copy)->orderBy('id')->value('id');
    $primaryMirror = (int) kcm()->table('nuke_islamic_mirror')->where('khid', $primary)->orderBy('id')->value('id');
    $primaryBefore = kcmMirrorsOf($primary);

    $this->withSession(H::session($this->boss))->put(route('admin.mirrors.khotab.update', $copyMirror), ['link' => KCM_M.'edited.mp4', 'comment' => 'معدل', 'vedio' => '0'])->assertRedirect();
    expect(kcmMirrorsOf($primary))->toBe($primaryBefore)
        ->and(kcmMirrorsOf($copy)[0]['link'])->toBe(KCM_M.'edited.mp4');

    $this->withSession(H::session($this->boss))->delete(route('admin.mirrors.khotab.destroy', $primaryMirror))->assertRedirect();
    expect(kcmMirrorsOf($primary))->toHaveCount(1)
        ->and(kcmMirrorsOf($copy))->toHaveCount(2)
        ->and((int) kcm()->table('nuke_islamic_khotab')->where('id', $primary)->value('mirror'))->toBe(1)
        ->and((int) kcm()->table('nuke_islamic_khotab')->where('id', $copy)->value('mirror'))->toBe(2);
});

// ─── the form after a refusal ───────────────────────────────────────────────────────────────────────────────────

it('re-renders the submitted rows with their values and the error on the right row', function () {
    $p = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'عند محمد', 'vedio' => 1, 'link' => 'https://x/p.mp4', 'channel_id' => 0]);
    H::insert('nuke_islamic_mirror', ['khid' => $p, 'link' => KCM_M.'b.mp4', 'vedio' => 1]);
    [$store, $create] = kcmUrls($this, 'series');

    $this->withSession(H::session($this->boss))->from($create)
        ->post($store, kcmForm(['mirrors' => [kcmMirror('a', ['vedio' => '0', 'backupme' => '1']), kcmMirror('b')]]))->assertRedirect($create);
    $html = $this->get($create)->assertOk()->getContent();

    expect($html)->toContain('value="'.KCM_M.'a.mp4"')->toContain('value="'.KCM_M.'b.mp4"')->toContain('value="تعليق a"')
        ->toContain('name="mirrors[0][vedio]" value="0" checked')
        ->toContain('name="mirrors[0][backupme]" value="1" checked');
    // the row with the conflict is marked and carries the message; the other is not
    preg_match_all('/<fieldset class="w2a-cm__row([^"]*)"/', $html, $rows);
    expect(array_map('trim', $rows[1]))->toBe(['', 'w2a-cm__row--invalid', ''])                  // two rows + the template
        ->and($html)->toContain('هذه الوصلة البديلة مضافة بالفعل لدى: محمد حسان');
});
