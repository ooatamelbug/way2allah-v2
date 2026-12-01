<?php

/*
 * Final verification — D37: the D36 protection extended to every stored text field of the Khotab creation and mirror
 * insertion workflows. The destination columns are `utf8` (utf8mb3); a 4-byte character (or invalid UTF-8) was a 500
 * on MySQL 5.7.44 and MariaDB 10.11.19 (1366 on the insert, 1267 on the material-link duplicate lookup). It is now
 * refused with a field-specific message, the form keeps every submitted value, and nothing is written; supported
 * Unicode is stored unchanged. The SQLite fixture is held to the production columns (`utf8mb3`); the real engines,
 * including a `utf8mb4` column that needs no restriction, run in tests/Concurrency (suite d37).
 */

use App\Domain\Admin\Actions\Khotab\InsertKhotabAuthorItemAction;
use App\Domain\Admin\Actions\Khotab\InsertKhotabItemAction;
use App\Domain\Admin\Actions\Khotab\InsertKhotabSeriesItemAction;
use App\Domain\Admin\Actions\Mirrors\InsertKhotabFamilyMirrorAction;
use App\Domain\Admin\Actions\Mirrors\InsertKhotabMirrorAction;
use App\Domain\Admin\Support\KhotabStorableText;
use App\Domain\Content\Models\Author;
use App\Domain\Content\Models\KhotabGroup;
use App\Domain\Content\Models\KhotabItem;
use App\Domain\Content\Models\Series;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\ContextualAdminHarness as H;
use Tests\Support\Fixtures\MainSchema;

uses(RefreshDatabase::class);

const KST = 'https://archive.org/download/kst/';
const KST_EMOJI = "\u{1F600}";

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
    config(['admin_khotab.media_root' => sys_get_temp_dir().'/w2a-kst-'.uniqid().'/media', 'media.base_url' => '/media']);
    Http::preventStrayRequests();
    foreach ([7 => 'محمد حسان', 8 => 'أحمد شاكر', 9 => 'إبراهيم الدويش'] as $id => $name) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => $name, 'prename' => '', 'vedio' => 0, 'audio' => 0, 'hidden' => 0]);
    }
    $this->boss = H::superAdmin('kst-boss');
    $this->group = H::insert('nuke_islamic_groups', ['author_id' => 7, 'title' => 'مجموعة', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 0]);
    $this->series = H::insert('nuke_islamic_series', ['author_id' => 7, 'group_id' => 0, 'title' => 'سلسلة', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 0, 'lastupdate' => 1]);
    $this->item = H::insert('nuke_islamic_khotab', ['author' => 9, 'title' => 'مادة', 'vedio' => 1, 'link' => 'https://x/m.mp4', 'channel_id' => 0, 'time' => 1600000000]);
});

function kst(): Connection
{
    return DB::connection('main');
}

function kstState(): array
{
    $all = fn (string $t) => kst()->table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

    return ['items' => $all('nuke_islamic_khotab'), 'mirrors' => $all('nuke_islamic_mirror'), 'families' => $all('khotab_material_families'),
        'members' => $all('khotab_material_family_members'), 'audit' => $all('admin_audit_log'), 'authors' => $all('nuke_islamic_authors'),
        'groups' => $all('nuke_islamic_groups'), 'series' => $all('nuke_islamic_series')];
}

/** @return array<string, array{0: string, 1: string}> entry point => [store url, create url] */
function kstEntries($test): array
{
    return [
        'author' => [route('admin.khotab.authors.items.store', [7, 'video']), route('admin.khotab.authors.items.create', [7, 'video'])],
        'group' => [route('admin.khotab.groups.items.store', $test->group), route('admin.khotab.groups.items.create', $test->group)],
        'series' => [route('admin.khotab.series.items.store', $test->series), route('admin.khotab.series.items.create', $test->series)],
    ];
}

function kstForm(array $override = []): array
{
    return array_replace([
        'link' => KST.'mat.mp4', 'title' => 'عنوان المادة', 'description' => 'وصف المادة', 'MoreInfo' => 'تعليق', 'size' => '1', 'Location' => 0,
        'meta_keywords' => 'كلمات', 'meta_description' => 'وصف دلالي', 'additional_authors' => [8],
        'mirrors' => [['link' => KST.'m1.mp4', 'comment' => 'تعليق الوصلة', 'linksize_mb' => '2', 'vedio' => '1']],
    ], $override);
}

it('decides from the column: 4-byte characters and invalid UTF-8 refused; Arabic, BMP and percent-encoding accepted', function () {
    $s = fn (string $v) => KhotabStorableText::supports('nuke_islamic_khotab', 'title', $v);
    expect([
        $s('خطبة الجمعة: «التقوى»'), $s('讲座 — ①'), $s('%F0%9F%98%80'), $s("\u{FFFD}"),
        $s('خطبة '.KST_EMOJI), $s("\u{20000}"), $s("bad-\xC3\x28"),
    ])->toBe([true, true, true, true, false, false, false]);
});

it('every creation entry point: each unstorable field is refused on its own key, every value is kept, nothing is written', function () {
    $fields = ['link' => KST.'mat-'.KST_EMOJI.'.mp4', 'title' => 'عنوان '.KST_EMOJI, 'description' => 'وصف '.KST_EMOJI, 'MoreInfo' => 'تعليق '.KST_EMOJI,
        'meta_keywords' => 'كلمة '.KST_EMOJI, 'meta_description' => 'وصف '.KST_EMOJI];
    foreach (kstEntries($this) as $entry => [$store, $create]) {
        foreach ($fields as $field => $value) {
            $before = kstState();
            $form = kstForm([$field => $value]);
            $this->withSession(H::session($this->boss))->from($create)->post($store, $form)->assertRedirect($create)
                ->assertSessionHasErrors([$field => KhotabStorableText::MATERIAL[$field][1]]);
            expect(kstState())->toBe($before, "{$entry}/{$field}")
                ->and(session()->getOldInput($field))->toBe($value)
                ->and(session()->getOldInput('additional_authors'))->toBe([8])
                ->and(session()->getOldInput('mirrors'))->toBe($form['mirrors']);
        }
        // the mirror comment of a creation row, on its own row
        $before = kstState();
        $this->withSession(H::session($this->boss))->from($create)->post($store, kstForm(['mirrors' => [
            ['link' => KST.'m1.mp4', 'vedio' => '1'], ['link' => KST.'m2.mp4', 'comment' => 'تعليق '.KST_EMOJI, 'vedio' => '0'],
        ]]))->assertRedirect($create)->assertSessionHasErrors(['mirrors.1.comment' => KhotabStorableText::MIRROR_COMMENT])
            ->assertSessionDoesntHaveErrors(['mirrors.0.comment', 'title', 'link']);
        expect(kstState())->toBe($before, "{$entry}/mirror comment");
    }
});

it('every creation entry point: the corrected resubmission succeeds and stores supported Unicode unchanged', function () {
    $text = 'خطبة «الإيمان» — 讲座 ① %F0%9F%98%80';
    foreach (kstEntries($this) as $entry => [$store, $create]) {
        $link = KST.$entry.'-محاضرة-%D9%85.mp4';
        $this->withSession(H::session($this->boss))->from($create)->post($store, kstForm(['title' => 'عنوان '.KST_EMOJI, 'link' => $link]))
            ->assertSessionHasErrors('title');
        $this->withSession(H::session($this->boss))->post($store, kstForm(['title' => $text, 'link' => $link, 'description' => $text, 'MoreInfo' => $text,
            'meta_keywords' => $text, 'meta_description' => $text, 'mirrors' => [['link' => KST.$entry.'-m.mp4', 'comment' => $text, 'vedio' => '1']]]))
            ->assertSessionHasNoErrors();
        $rows = kst()->table('nuke_islamic_khotab')->where('link', $link)->orderBy('id')->get();
        expect($rows)->toHaveCount(2, $entry);
        foreach ($rows as $row) {
            expect([$row->title, $row->description, $row->notes, $row->meta_keywords, $row->meta_description])->toBe(array_fill(0, 5, $text))
                ->and(kst()->table('nuke_islamic_mirror')->where('khid', $row->id)->value('comment'))->toBe($text);
        }
    }
});

it('mirror pages: the comment is refused with its message on the single and the family path; values and targets kept', function () {
    $before = kstState();
    $page = route('admin.mirrors.khotab.show', $this->item);
    $this->withSession(H::session($this->boss))->from($page)->post(route('admin.mirrors.khotab.store', $this->item),
        ['link' => KST.'s.mp4', 'comment' => 'تعليق '.KST_EMOJI, 'vedio' => '1'])->assertRedirect($page)
        ->assertSessionHasErrors(['comment' => KhotabStorableText::MIRROR_COMMENT])->assertSessionDoesntHaveErrors('link');
    expect(kstState())->toBe($before)->and(session()->getOldInput('comment'))->toBe('تعليق '.KST_EMOJI)->and(session()->getOldInput('link'))->toBe(KST.'s.mp4');

    $this->withSession(H::session($this->boss))->post(route('admin.khotab.authors.items.store', [7, 'video']), kstForm(['additional_authors' => [8, 9], 'mirrors' => []]))
        ->assertSessionHasNoErrors();
    [$a, , $c] = kst()->table('nuke_islamic_khotab')->where('link', KST.'mat.mp4')->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
    $before = kstState();
    $page = route('admin.mirrors.khotab.show', $a);
    $this->withSession(H::session($this->boss))->from($page)->post(route('admin.mirrors.khotab.store', $a),
        ['link' => KST.'f.mp4', 'comment' => KST_EMOJI, 'vedio' => '1', 'family_form' => '1', 'targets' => [$a, $c]])
        ->assertRedirect($page)->assertSessionHasErrors(['comment' => KhotabStorableText::MIRROR_COMMENT]);
    expect(kstState())->toBe($before)->and(session()->getOldInput('targets'))->toBe([$a, $c]);

    $this->withSession(H::session($this->boss))->post(route('admin.mirrors.khotab.store', $a),
        ['link' => KST.'f.mp4', 'comment' => 'تعليق ①', 'vedio' => '1', 'family_form' => '1', 'targets' => [$a, $c]])->assertSessionHasNoErrors();
    expect(kst()->table('nuke_islamic_mirror')->whereIn('khid', [$a, $c])->pluck('comment')->all())->toBe(['تعليق ①', 'تعليق ①']);
});

it('every action refuses it too when called directly, before any transaction, naming the field', function () {
    $this->withSession(H::session($this->boss))->post(route('admin.khotab.authors.items.store', [7, 'video']), kstForm(['mirrors' => []]))->assertSessionHasNoErrors();
    [$a, $b] = kst()->table('nuke_islamic_khotab')->where('link', KST.'mat.mp4')->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
    $before = kstState();
    $form = ['title' => 'مادة', 'link' => KST.'d.mp4', 'Location' => 0];
    $calls = [
        'title' => fn () => app(InsertKhotabAuthorItemAction::class)->execute($this->boss, Author::query()->findOrFail(7), 1, ['title' => 'مادة '.KST_EMOJI] + $form),
        'link' => fn () => app(InsertKhotabItemAction::class)->execute($this->boss, KhotabGroup::query()->findOrFail($this->group), ['link' => KST.KST_EMOJI] + $form),
        'MoreInfo' => fn () => app(InsertKhotabSeriesItemAction::class)->execute($this->boss, Series::query()->findOrFail($this->series), ['MoreInfo' => "\xC3\x28"] + $form),
        'mirrors.0.comment' => fn () => app(InsertKhotabAuthorItemAction::class)->execute($this->boss, Author::query()->findOrFail(7), 1,
            $form + ['mirrors' => [['link' => KST.'x.mp4', 'comment' => KST_EMOJI, 'vedio' => 1]]]),
        'comment' => fn () => app(InsertKhotabMirrorAction::class)->execute($this->boss, KhotabItem::query()->findOrFail($this->item), ['link' => KST.'y.mp4', 'comment' => KST_EMOJI, 'vedio' => 1]),
        'comment ' => fn () => app(InsertKhotabFamilyMirrorAction::class)->execute($this->boss, KhotabItem::query()->findOrFail($a), ['link' => KST.'z.mp4', 'comment' => KST_EMOJI, 'vedio' => 1], [$a, $b]),
    ];
    foreach ($calls as $key => $call) {
        try {
            $call();
            $this->fail("{$key}: an unstorable value must be refused");
        } catch (ValidationException $e) {
            expect(array_keys($e->errors()))->toBe([trim($key)]);
        }
    }
    expect(kstState())->toBe($before);
});
