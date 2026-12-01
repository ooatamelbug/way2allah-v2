<?php

/*
 * Phase 6A — D36: a mirror link with characters the `utf8` link column cannot store (4-byte characters, invalid
 * UTF-8) is refused with a localized validation message on all three insertion paths — the single mirror page, the
 * creation forms and the family insertion — instead of the pre-existing 500. The SQLite fixture is held to the
 * production column (`utf8mb3`); the real engines run in tests/Concurrency (scenario D36).
 */

use App\Domain\Admin\Actions\Khotab\InsertKhotabAuthorItemAction;
use App\Domain\Admin\Actions\Mirrors\InsertKhotabFamilyMirrorAction;
use App\Domain\Admin\Actions\Mirrors\InsertKhotabMirrorAction;
use App\Domain\Admin\Actions\Mirrors\KhotabMirrorWriter;
use App\Domain\Content\Models\Author;
use App\Domain\Content\Models\KhotabItem;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\ContextualAdminHarness as H;
use Tests\Support\Fixtures\MainSchema;

uses(RefreshDatabase::class);

const KLV = 'https://archive.org/download/klv/';
const KLV_EMOJI = KLV."lecture-\u{1F600}.mp4";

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
    config(['admin_khotab.media_root' => sys_get_temp_dir().'/w2a-klv-'.uniqid().'/media', 'media.base_url' => '/media']);
    Http::preventStrayRequests();
    foreach ([7 => 'محمد حسان', 8 => 'أحمد شاكر', 9 => 'إبراهيم الدويش'] as $id => $name) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => $name, 'prename' => '', 'vedio' => 0, 'audio' => 0, 'hidden' => 0]);
    }
    $this->boss = H::superAdmin('klv-boss');
    $this->item = H::insert('nuke_islamic_khotab', ['author' => 9, 'title' => 'مادة', 'vedio' => 1, 'link' => 'https://x/m.mp4', 'channel_id' => 0, 'time' => 1600000000]);
});

function klv(): Connection
{
    return DB::connection('main');
}

function klvState(): array
{
    $all = fn (string $t) => klv()->table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

    return ['items' => $all('nuke_islamic_khotab'), 'mirrors' => $all('nuke_islamic_mirror'), 'families' => $all('khotab_material_families'),
        'members' => $all('khotab_material_family_members'), 'audit' => $all('admin_audit_log'), 'authors' => $all('nuke_islamic_authors')];
}

/** @return list<int> a three-member family (authors 7, 8, 9) made by the real creation */
function klvFamily($test): array
{
    $before = (int) klv()->table('nuke_islamic_khotab')->max('id');
    $test->withSession(H::session($test->boss))->post(route('admin.khotab.authors.items.store', [7, 'video']),
        ['link' => KLV.'family.mp4', 'title' => 'مادة مشتركة', 'size' => '1', 'Location' => 0, 'additional_authors' => [8, 9]])->assertSessionHasNoErrors();

    return klv()->table('nuke_islamic_khotab')->where('id', '>', $before)->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
}

it('decides storability from the column: 4-byte characters and invalid UTF-8 refused; Arabic, BMP and percent-encoding accepted', function () {
    $w = app(KhotabMirrorWriter::class);
    expect([
        $w->supportsLink(KLV.'محاضرة-الجمعة.mp4'),   // Arabic (2-byte)
        $w->supportsLink(KLV.'讲座.mp4'),            // CJK in the BMP (3-byte)
        $w->supportsLink(KLV.'lecture-%F0%9F%98%80.mp4'),
        $w->supportsLink(KLV.'%D9%85%D8%AD%D8%A7%D8%B6%D8%B1%D8%A9.mp4'),
        $w->supportsLink(KLV_EMOJI),
        $w->supportsLink(KLV."\u{20000}.mp4"),         // CJK extension B (4-byte)
        $w->supportsLink(KLV."bad-\xC3\x28.mp4"),     // invalid UTF-8
    ])->toBe([true, true, true, true, false, false, false]);
});

it('single page: refuses an unsupported link with the localized message, keeps the values, writes nothing', function () {
    $before = klvState();
    $page = route('admin.mirrors.khotab.show', $this->item);
    $this->withSession(H::session($this->boss))->from($page)->post(route('admin.mirrors.khotab.store', $this->item),
        ['link' => KLV_EMOJI, 'comment' => 'تعليق', 'vedio' => '1'])->assertRedirect($page)
        ->assertSessionHasErrors(['link' => KhotabMirrorWriter::UNSUPPORTED_LINK]);
    expect(klvState())->toBe($before)->and(session()->getOldInput('link'))->toBe(KLV_EMOJI)->and(session()->getOldInput('comment'))->toBe('تعليق');

    // the percent-encoded equivalent and an Arabic link are accepted as before
    foreach ([KLV.'lecture-%F0%9F%98%80.mp4', KLV.'محاضرة.mp4'] as $link) {
        $this->withSession(H::session($this->boss))->post(route('admin.mirrors.khotab.store', $this->item), ['link' => $link, 'vedio' => '1'])->assertSessionHasNoErrors();
    }
    expect(klv()->table('nuke_islamic_mirror')->pluck('link')->all())->toBe([KLV.'lecture-%F0%9F%98%80.mp4', KLV.'محاضرة.mp4']);
});

it('creation: refuses the unsupported row on its own key, keeps every row, writes nothing (atomic)', function () {
    $before = klvState();
    $create = route('admin.khotab.authors.items.create', [7, 'video']);
    $this->withSession(H::session($this->boss))->from($create)->post(route('admin.khotab.authors.items.store', [7, 'video']), [
        'link' => KLV.'c.mp4', 'title' => 'مادة جديدة', 'size' => '1', 'Location' => 0, 'additional_authors' => [8],
        'mirrors' => [['link' => KLV.'ok.mp4', 'vedio' => '1'], ['link' => KLV_EMOJI, 'comment' => 'ثانية', 'vedio' => '0']],
    ])->assertRedirect($create)->assertSessionHasErrors(['mirrors.1.link' => KhotabMirrorWriter::UNSUPPORTED_LINK])->assertSessionDoesntHaveErrors('mirrors.0.link');
    expect(klvState())->toBe($before)->and(session()->getOldInput('mirrors'))->toHaveCount(2);
});

it('family path: refuses an unsupported link, keeps the values and the selected targets, writes nothing', function () {
    [$a, $b, $c] = klvFamily($this);
    $before = klvState();
    $page = route('admin.mirrors.khotab.show', $a);
    $this->withSession(H::session($this->boss))->from($page)->post(route('admin.mirrors.khotab.store', $a),
        ['link' => KLV_EMOJI, 'vedio' => '1', 'family_form' => '1', 'targets' => [$a, $c]])
        ->assertRedirect($page)->assertSessionHasErrors(['link' => KhotabMirrorWriter::UNSUPPORTED_LINK]);
    expect(klvState())->toBe($before)->and(session()->getOldInput('targets'))->toBe([$a, $c]);

    $this->withSession(H::session($this->boss))->post(route('admin.mirrors.khotab.store', $a),
        ['link' => KLV.'محاضرة.mp4', 'vedio' => '1', 'family_form' => '1', 'targets' => [$a, $c]])->assertSessionHasNoErrors();
    expect(klv()->table('nuke_islamic_mirror')->whereIn('khid', [$a, $c])->count())->toBe(2);
});

it('every action refuses it too when called directly (no request), before any transaction or query on the data', function () {
    [$a, $b] = klvFamily($this);
    $before = klvState();
    $item = KhotabItem::query()->findOrFail($this->item);
    $calls = [
        fn () => app(InsertKhotabMirrorAction::class)->execute($this->boss, $item, ['link' => KLV_EMOJI, 'vedio' => 1]),
        fn () => app(InsertKhotabFamilyMirrorAction::class)->execute($this->boss, KhotabItem::query()->findOrFail($a), ['link' => KLV_EMOJI, 'vedio' => 1], [$a, $b]),
        fn () => app(InsertKhotabAuthorItemAction::class)->execute($this->boss, Author::query()->findOrFail(7), 1,
            ['title' => 'مادة', 'link' => KLV.'d.mp4', 'Location' => 0, 'mirrors' => [['link' => KLV."bad-\xC3\x28", 'vedio' => 1]]]),
    ];
    foreach ($calls as $call) {
        try {
            $call();
            $this->fail('an unsupported link must be refused');
        } catch (ValidationException $e) {
            expect(array_values($e->errors())[0])->toBe([KhotabMirrorWriter::UNSUPPORTED_LINK]);
        }
    }
    expect(klvState())->toBe($before);
});

it('keeps D31 duplicate detection for supported links: an Arabic duplicate refused, its percent-encoded form distinct', function () {
    H::insert('nuke_islamic_mirror', ['khid' => $this->item, 'link' => KLV.'محاضرة.mp4', 'vedio' => 1]);
    $other = H::insert('nuke_islamic_khotab', ['author' => 9, 'title' => 'أخرى', 'vedio' => 1, 'link' => 'https://x/o.mp4', 'channel_id' => 0]);

    $this->withSession(H::session($this->boss))->post(route('admin.mirrors.khotab.store', $other), ['link' => KLV.'محاضرة.mp4', 'vedio' => '1'])
        ->assertSessionHasErrors('link');
    $this->withSession(H::session($this->boss))->post(route('admin.mirrors.khotab.store', $other),
        ['link' => KLV.'%D9%85%D8%AD%D8%A7%D8%B6%D8%B1%D8%A9.mp4', 'vedio' => '1'])->assertSessionHasNoErrors();   // no canonicalization (D31)
});
