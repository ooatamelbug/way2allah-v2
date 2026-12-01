<?php

/*
 * Phase 5 — the Material Family panel (mirror page, material edit page) and post-creation family mirror insertion,
 * through the real routes and actions on the SQLite `main` fixture. Families are made by the real multi-author
 * creation. Concurrency of the same paths runs in tests/Concurrency (scenarios F1–F12).
 */

use App\Domain\Admin\Actions\Khotab\DeleteKhotabItemAction;
use App\Domain\Admin\Actions\Khotab\KhotabFamilyPanel;
use App\Domain\Admin\Actions\Khotab\MoveKhotabItemAction;
use App\Domain\Admin\Actions\Khotab\UpdateKhotabItemAction;
use App\Domain\Admin\Actions\Mirrors\InsertKhotabFamilyMirrorAction;
use App\Domain\Admin\Actions\Mirrors\KhotabMirrorTargetMissing;
use App\Domain\Admin\Actions\Mirrors\UpdateKhotabMirrorAction;
use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\AdminRecordConstraint;
use App\Domain\Admin\Support\Constraints\KhotabMediaScopeConstraint;
use App\Domain\Admin\Support\Constraints\KhotabMediaTarget;
use App\Domain\Content\Models\KhotabItem;
use App\Domain\Content\Models\Mirror;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\ContextualAdminHarness as H;
use Tests\Support\Fixtures\MainSchema;

uses(RefreshDatabase::class);

const KFP_M = 'https://cdn.example/kfp/';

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
    config(['admin_khotab.media_root' => sys_get_temp_dir().'/w2a-kfp-'.uniqid().'/media', 'media.base_url' => '/media']);
    Http::preventStrayRequests();
    foreach ([7 => 'محمد حسان', 8 => 'أحمد شاكر', 9 => 'إبراهيم الدويش'] as $id => $name) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => $name, 'prename' => 'الشيخ', 'vedio' => 0, 'audio' => 0, 'hidden' => 0]);
    }
    for ($id = 20; $id < 30; $id++) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => 'داعية '.$id, 'prename' => '', 'vedio' => 0, 'audio' => 0, 'hidden' => 0]);
    }
    $this->boss = H::superAdmin('kfp-boss');
    // A family of three, made by the real multi-author creation: A (author 7), B (8), C (9).
    [$this->a, $this->b, $this->c] = kfpFamily($this, [8, 9], 'trio');
});

function kfp(): Connection
{
    return DB::connection('main');
}

/** @return list<int> the new materials, primary first */
function kfpFamily($test, array $additional, string $tag, int $author = 7): array
{
    $before = (int) (kfp()->table('nuke_islamic_khotab')->max('id') ?? 0);
    $test->withSession(H::session($test->boss))->post(route('admin.khotab.authors.items.store', [$author, 'video']), [
        'link' => 'https://archive.org/download/kfp/'.$tag.'.mp4', 'title' => 'مادة '.$tag, 'size' => '1', 'Location' => 0, 'additional_authors' => $additional,
    ])->assertSessionHasNoErrors();

    return kfp()->table('nuke_islamic_khotab')->where('id', '>', $before)->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
}

function kfpPost($test, AdminUser $admin, int $page, array|string $targets, array $extra = [])
{
    return $test->withSession(H::session($admin))->post(route('admin.mirrors.khotab.store', $page),
        $extra + ['link' => KFP_M.'new.mp4', 'comment' => 'جودة عالية', 'linksize_mb' => '2', 'vedio' => '1', 'family_form' => '1', 'targets' => $targets]);
}

function kfpMirrors(int $khid): array
{
    return kfp()->table('nuke_islamic_mirror')->where('khid', $khid)->orderBy('id')->pluck('link')->all();
}

function kfpState(): array
{
    $all = fn (string $t) => kfp()->table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

    return ['items' => $all('nuke_islamic_khotab'), 'mirrors' => $all('nuke_islamic_mirror'), 'families' => $all('khotab_material_families'),
        'members' => $all('khotab_material_family_members'), 'audit' => $all('admin_audit_log'), 'authors' => $all('nuke_islamic_authors')];
}

/** The panel's row ids in the page, in order. */
function kfpPanelIds(string $html): array
{
    preg_match_all('/data-fam-member="(\d+)"/', $html, $m);

    return array_map('intval', $m[1]);
}

/** A material-level restriction applied by the authorizer (D14): no new mirror on audio materials. */
function kfpDenyAudioMirrors(): void
{
    app()->forgetInstance(AdminRecordAuthorizer::class);
    app()->instance(AdminRecordAuthorizer::class, new AdminRecordAuthorizer([new KhotabMediaScopeConstraint, new class implements AdminRecordConstraint
    {
        public function appliesTo(string $permission, object $record): bool
        {
            return $permission === 'khotab.addmirror' && $record instanceof KhotabMediaTarget;
        }

        public function permits(AdminUser $admin, string $permission, object $record): bool
        {
            return $record->vedio === 1;
        }
    }]));
}

// ─── 1–7: discovery and the panel ──────────────────────────────────────────────────────────────────────────────

it('1. leaves a historical material without a family exactly as before (both pages, single insert)', function () {
    $old = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'قديمة', 'vedio' => 1, 'link' => 'https://x/old.mp4', 'channel_id' => 0, 'time' => 1600000000]);

    $this->withSession(H::session($this->boss))->get(route('admin.mirrors.khotab.show', $old))->assertOk()->assertDontSee('data-family-panel', false)->assertDontSee('family_form', false);
    $this->withSession(H::session($this->boss))->get(route('admin.khotab.items.edit', ['item' => $old]))->assertOk()->assertDontSee('data-family-panel', false);
    $this->withSession(H::session($this->boss))->post(route('admin.mirrors.khotab.store', $old), ['link' => KFP_M.'h.mp4', 'vedio' => '1'])
        ->assertSessionHasNoErrors()->assertSessionHas('success', 'تمت إضافة الوصلة البديلة #'.kfp()->table('nuke_islamic_mirror')->max('id'));
    expect(app(KhotabFamilyPanel::class)->discover(KhotabItem::query()->findOrFail($old)))->toBeNull();
});

it('2. discovers the same family, with the same verified members, from every member', function () {
    $found = array_map(fn (int $id) => app(KhotabFamilyPanel::class)->discover(KhotabItem::query()->findOrFail($id)), [$this->a, $this->b, $this->c]);

    foreach ($found as $f) {
        expect($f['family']->id)->toBe($found[0]['family']->id)
            ->and(array_map(fn ($m) => $m->khotab_id, $f['members']))->toBe([$this->a, $this->b, $this->c]);
    }
    foreach ([$this->a, $this->b, $this->c] as $id) {
        $html = $this->withSession(H::session($this->boss))->get(route('admin.mirrors.khotab.show', $id))->assertOk()->getContent();
        expect(kfpPanelIds($html))->toBe([$this->a, $this->b, $this->c]);
    }
});

it('3. still finds the family after the original primary is deleted (D29), and 4. keeps a singleton family', function () {
    app(DeleteKhotabItemAction::class)->execute($this->boss, KhotabItem::query()->findOrFail($this->a));
    $f = app(KhotabFamilyPanel::class)->discover(KhotabItem::query()->findOrFail($this->c));
    expect(array_map(fn ($m) => $m->khotab_id, $f['members']))->toBe([$this->b, $this->c])
        ->and($f['family']->primary_khotab_id)->toBe($this->a);
    expect(kfpPanelIds($this->withSession(H::session($this->boss))->get(route('admin.mirrors.khotab.show', $this->b))->getContent()))->toBe([$this->b, $this->c]);

    app(DeleteKhotabItemAction::class)->execute($this->boss, KhotabItem::query()->findOrFail($this->b));
    $single = app(KhotabFamilyPanel::class)->discover(KhotabItem::query()->findOrFail($this->c));
    expect(array_map(fn ($m) => $m->khotab_id, $single['members']))->toBe([$this->c])
        ->and(kfp()->table('khotab_material_families')->count())->toBe(1);
    // A singleton has no other member: both pages are exactly as for a historical material.
    $this->withSession(H::session($this->boss))->get(route('admin.mirrors.khotab.show', $this->c))->assertDontSee('data-family-panel', false);
    $this->withSession(H::session($this->boss))->get(route('admin.khotab.items.edit', ['item' => $this->c]))->assertDontSee('data-family-panel', false);
});

it('5. ignores invalid and externally orphaned memberships, and never removes them', function () {
    [$d, $e, $f] = kfpFamily($this, [8, 9], 'second');
    kfp()->table('nuke_islamic_khotab')->where('id', $e)->delete();                          // external delete
    kfp()->table('nuke_islamic_khotab')->where('id', $f)->update(['time' => 1]);              // identity mismatch
    $members = kfp()->table('khotab_material_family_members')->count();

    expect(kfpPanelIds($this->withSession(H::session($this->boss))->get(route('admin.mirrors.khotab.show', $d))->getContent()))->toBe([]);
    expect(array_map(fn ($m) => $m->khotab_id, app(KhotabFamilyPanel::class)->discover(KhotabItem::query()->findOrFail($d))['members']))->toBe([$d]);
    // The identity-mismatched material itself has no valid family; a member row without its family row is ignored.
    expect(app(KhotabFamilyPanel::class)->discover(KhotabItem::query()->findOrFail($f)))->toBeNull();
    kfp()->table('khotab_material_families')->where('id', kfp()->table('khotab_material_family_members')->where('khotab_id', $this->a)->value('family_id'))->delete();
    expect(app(KhotabFamilyPanel::class)->discover(KhotabItem::query()->findOrFail($this->a)))->toBeNull();
    expect(kfp()->table('khotab_material_family_members')->count())->toBe($members);   // nothing removed (D13)
    // A forged post naming the orphaned rows is refused.
    kfpPost($this, $this->boss, $d, [$d, $f])->assertSessionHasErrors('targets');
    expect(kfpMirrors($d))->toBe([]);
});

it('6. shows the CURRENT author after a reassignment, never the creation-time author', function () {
    app(MoveKhotabItemAction::class)->execute($this->boss, KhotabItem::query()->findOrFail($this->b), 20, 0, 0);
    kfp()->table('nuke_islamic_authors')->where('id', 9)->update(['hidden' => 1]);

    $this->withSession(H::session($this->boss))->get(route('admin.mirrors.khotab.show', $this->a))
        ->assertSee('داعية 20')->assertDontSee('الشيخ أحمد شاكر')->assertSee('(داعية مخفي)', false);
    expect((int) kfp()->table('khotab_material_family_members')->where('khotab_id', $this->b)->value('author_id_at_creation'))->toBe(8);
});

it('7. shows the actual mirror counts from one grouped query, not the stored counters', function () {
    foreach ([[$this->a, 2], [$this->c, 3]] as [$id, $n]) {
        for ($i = 0; $i < $n; $i++) {
            H::insert('nuke_islamic_mirror', ['khid' => $id, 'link' => KFP_M.$id.'-'.$i.'.mp4', 'vedio' => 1]);
        }
    }
    kfp()->table('nuke_islamic_khotab')->update(['mirror' => 99]);   // stale stored counters
    $html = $this->withSession(H::session($this->boss))->get(route('admin.khotab.items.edit', ['item' => $this->a]))->assertOk()->getContent();

    foreach ([$this->a => 2, $this->b => 0, $this->c => 3] as $id => $n) {
        expect(preg_match('#data-fam-member="'.$id.'".*?<td>(?:مرئية|صوتية)</td>\s*<td>'.$n.'</td>#s', $html))->toBe(1, "member {$id}");
    }
});

// ─── 8–12: selection ───────────────────────────────────────────────────────────────────────────────────────────

it('8. selects only the current material by default, on the mirror page only (the edit page is read-only)', function () {
    $html = $this->withSession(H::session($this->boss))->get(route('admin.mirrors.khotab.show', $this->b))->getContent();
    preg_match_all('/name="targets\[\]" value="(\d+)"[^>]*?(checked)?\s*aria-label/s', $html, $m, PREG_SET_ORDER);
    expect(array_map(fn ($x) => [(int) $x[1], ($x[2] ?? '') === 'checked'], $m))->toBe([[$this->a, false], [$this->b, true], [$this->c, false]]);
    expect($html)->toContain('المادة الحالية')->toContain('تحديد الكل');

    $this->withSession(H::session($this->boss))->get(route('admin.khotab.items.edit', ['item' => $this->b]))
        ->assertSee('data-family-panel', false)->assertDontSee('name="targets[]"', false)->assertDontSee('family_form', false);
});

it('9–11. adds the mirror to all, to a subset, or only to other members (current deselected)', function () {
    kfpPost($this, $this->boss, $this->a, [$this->a, $this->b, $this->c], ['link' => KFP_M.'all.mp4'])->assertSessionHasNoErrors()
        ->assertSessionHas('success', fn ($m) => str_starts_with($m, 'تمت إضافة الوصلة البديلة إلى 3 مواد: #'.$this->a.' (الوصلة #'));
    kfpPost($this, $this->boss, $this->a, [$this->a, $this->c], ['link' => KFP_M.'sub.mp4'])->assertSessionHasNoErrors()
        ->assertSessionHas('success', fn ($m) => str_starts_with($m, 'تمت إضافة الوصلة البديلة إلى مادتين: '));
    kfpPost($this, $this->boss, $this->a, [$this->b], ['link' => KFP_M.'other.mp4'])->assertSessionHasNoErrors()
        ->assertRedirect(route('admin.mirrors.khotab.show', $this->a))
        ->assertSessionHas('success', fn ($m) => str_starts_with($m, 'تمت إضافة الوصلة البديلة إلى مادة واحدة: #'.$this->b));

    expect(kfpMirrors($this->a))->toBe([KFP_M.'all.mp4', KFP_M.'sub.mp4'])
        ->and(kfpMirrors($this->b))->toBe([KFP_M.'all.mp4', KFP_M.'other.mp4'])
        ->and(kfpMirrors($this->c))->toBe([KFP_M.'all.mp4', KFP_M.'sub.mp4']);
});

it('12. refuses an empty selection, keeping the values; refuses more targets than a family can have', function () {
    $before = kfpState();
    $this->withSession(H::session($this->boss))->post(route('admin.mirrors.khotab.store', $this->a),
        ['link' => KFP_M.'e.mp4', 'comment' => 'تعليق', 'vedio' => '1', 'family_form' => '1'])
        ->assertSessionHasErrors(['targets' => 'اختر مادة واحدة على الأقل لإضافة الوصلة إليها.']);
    expect(session()->getOldInput('comment'))->toBe('تعليق');
    kfpPost($this, $this->boss, $this->a, range(1, 12))->assertSessionHasErrors('targets');
    expect(kfpState())->toBe($before);
    expect(fn () => app(InsertKhotabFamilyMirrorAction::class)->execute($this->boss, KhotabItem::query()->findOrFail($this->a), ['link' => 'x', 'vedio' => 1], []))
        ->toThrow(ValidationException::class);
});

// ─── 13–19: authorization, tampering, staleness ────────────────────────────────────────────────────────────────

it('13. lists hidden members marked «مخفية», selectable when authorized, and keeps them hidden', function () {
    kfp()->table('nuke_islamic_khotab')->where('id', $this->c)->update(['hidden' => 1]);
    $this->withSession(H::session($this->boss))->get(route('admin.mirrors.khotab.show', $this->a))->assertSee('مخفية');

    kfpPost($this, $this->boss, $this->a, [$this->c])->assertSessionHasNoErrors();
    expect(kfpMirrors($this->c))->toBe([KFP_M.'new.mp4'])->and((int) kfp()->table('nuke_islamic_khotab')->where('id', $this->c)->value('hidden'))->toBe(1);
});

it('14. never exposes a member the admin cannot view, and refuses it as a target', function () {
    kfp()->table('nuke_islamic_khotab')->where('id', $this->c)->update(['vedio' => 0, 'title' => 'سرّية جدًا']);
    $videoOnly = H::admin(['khotab.addmirror', 'khotab.edititem', 'khotab.media_video'], 'kfp-video');

    foreach ([route('admin.mirrors.khotab.show', $this->a), route('admin.khotab.items.edit', ['item' => $this->a])] as $url) {
        $html = $this->withSession(H::session($videoOnly))->get($url)->assertOk()->getContent();
        expect(kfpPanelIds($html))->toBe([$this->a, $this->b])
            ->and($html)->not->toContain('سرّية جدًا')->not->toContain('إبراهيم الدويش')->not->toContain('value="'.$this->c.'"')
            ->not->toContain('khotab-item-'.$this->c.'.htm')->not->toContain('/items/'.$this->c);
    }
    $before = kfpState();
    kfpPost($this, $videoOnly, $this->a, [$this->a, $this->c])->assertForbidden();
    expect(kfpState())->toBe($before);
});

it('15. shows a visible member that cannot receive a mirror as disabled, and refuses it', function () {
    kfp()->table('nuke_islamic_khotab')->where('id', $this->c)->update(['vedio' => 0]);
    kfpDenyAudioMirrors();
    $admin = H::admin(['khotab.addmirror', ...H::BOTH_SECTIONS], 'kfp-both');

    $html = $this->withSession(H::session($admin))->get(route('admin.mirrors.khotab.show', $this->a))->assertOk()->getContent();
    expect(preg_match('#value="'.$this->c.'"[^>]*disabled#s', $html))->toBe(1)->and($html)->toContain('لا تملك صلاحية');
    $before = kfpState();
    kfpPost($this, $admin, $this->a, [$this->a, $this->c])->assertForbidden();
    expect(kfpState())->toBe($before);
});

it('16–18. refuses forged, unrelated and repeated targets, writing nothing', function (Closure $targets, string $message) {
    $other = kfpFamily($this, [20], 'other');
    $loose = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'حرّة', 'vedio' => 1, 'link' => 'https://x/loose.mp4', 'channel_id' => 0, 'time' => 1600000000]);
    $before = kfpState();

    kfpPost($this, $this->boss, $this->a, $targets($this, $other, $loose), ['family_id' => $other[0]])->assertSessionHasErrors(['targets' => $message]);
    expect(kfpState())->toBe($before);
})->with([
    'a historical material' => [fn ($t, $o, $l) => [$t->a, $l], 'إحدى المواد المختارة لم تعد ضمن المواد المرتبطة بهذه المادة أو لم تعد متاحة — لم يُحفظ شيء. حدّث الصفحة واختر من جديد.'],
    'a non-existent id' => [fn ($t, $o, $l) => [$t->a, 987654], 'إحدى المواد المختارة لم تعد ضمن المواد المرتبطة بهذه المادة أو لم تعد متاحة — لم يُحفظ شيء. حدّث الصفحة واختر من جديد.'],
    'a member of another family' => [fn ($t, $o, $l) => [$t->a, $o[1]], 'إحدى المواد المختارة لم تعد ضمن المواد المرتبطة بهذه المادة أو لم تعد متاحة — لم يُحفظ شيء. حدّث الصفحة واختر من جديد.'],
]);

it('17b–18. refuses a repeated id and non-integer ids in the request', function () {
    $before = kfpState();
    kfpPost($this, $this->boss, $this->a, [$this->b, $this->b])->assertSessionHasErrors(['targets.1' => 'تكررت إحدى المواد المختارة — لم يُحفظ شيء.']);
    kfpPost($this, $this->boss, $this->a, [$this->b, 'x'])->assertSessionHasErrors('targets.1');
    kfpPost($this, $this->boss, $this->a, 'abc')->assertSessionHasErrors('targets');
    expect(kfpState())->toBe($before);
});

it('19. refuses a deleted or identity-mismatched target, and a deleted current material', function () {
    app(DeleteKhotabItemAction::class)->execute($this->boss, KhotabItem::query()->findOrFail($this->c));
    $before = kfpState();
    kfpPost($this, $this->boss, $this->a, [$this->a, $this->c])->assertSessionHasErrors('targets');
    expect(kfpState())->toBe($before);

    kfp()->table('nuke_islamic_khotab')->where('id', $this->b)->update(['time' => 5]);
    kfpPost($this, $this->boss, $this->a, [$this->a, $this->b])->assertSessionHasErrors('targets');
    expect(kfpMirrors($this->a))->toBe([]);

    $a = KhotabItem::query()->findOrFail($this->a);
    kfp()->table('nuke_islamic_khotab')->where('id', $this->a)->delete();
    expect(fn () => app(InsertKhotabFamilyMirrorAction::class)->execute($this->boss, $a, ['link' => KFP_M.'z.mp4', 'vedio' => 1], [$this->b]))
        ->toThrow(KhotabMirrorTargetMissing::class);   // D21: the page's own material is gone — nothing written
});

// ─── 20–21: duplicates ─────────────────────────────────────────────────────────────────────────────────────────

it('20. reports every conflict, on its target, against one or several selected authors — and writes nothing', function () {
    $p8 = H::insert('nuke_islamic_khotab', ['author' => 8, 'title' => 'أخرى', 'vedio' => 1, 'link' => 'https://x/8.mp4', 'channel_id' => 0]);
    $m8 = H::insert('nuke_islamic_mirror', ['khid' => $p8, 'link' => KFP_M.'new.mp4', 'vedio' => 1]);
    $m9 = H::insert('nuke_islamic_mirror', ['khid' => $this->c, 'link' => KFP_M.'new.mp4', 'vedio' => 1]);
    $before = kfpState();

    $page = route('admin.mirrors.khotab.show', $this->a);
    $form = ['link' => KFP_M.'new.mp4', 'comment' => 'جودة عالية', 'vedio' => '1', 'family_form' => '1', 'targets' => [$this->a, $this->b, $this->c]];

    // The page the admin is sent back to: the selection and values kept, the conflicting rows marked with their messages.
    $this->withSession(H::session($this->boss))->from($page)->post(route('admin.mirrors.khotab.store', $this->a), $form)->assertRedirect($page);
    $html = $this->get($page)->assertOk()->getContent();
    preg_match_all('/<tr class="([^"]*)" data-fam-member="(\d+)"/', $html, $rows, PREG_SET_ORDER);
    expect(array_map(fn ($r) => [(int) $r[2], str_contains($r[1], 'w2a-fam__row--invalid')], $rows))->toBe([[$this->a, false], [$this->b, true], [$this->c, true]])
        ->and(preg_match_all('#name="targets\[\]" value="\d+" data-fam-target\s+checked#', $html))->toBe(3)
        ->and($html)->toContain('value="'.KFP_M.'new.mp4"')->toContain('value="جودة عالية"')->toContain('لم تُضف الوصلة إلى أي مادة');

    // Every conflict, exactly, on its target — none on A, whose author has no such mirror.
    $this->withSession(H::session($this->boss))->post(route('admin.mirrors.khotab.store', $this->a), $form)->assertSessionHasErrors([
        'link' => 'لم تُضف الوصلة إلى أي مادة — صحّح اختيار المواد المعلّمة أو الوصلة ثم أعد المحاولة.',
        'target.'.$this->b => 'المادة #'.$this->b.': هذه الوصلة مضافة بالفعل لدى الشيخ أحمد شاكر (المادة #'.$p8.'، الوصلة #'.$m8.').',
        'target.'.$this->c => 'المادة #'.$this->c.': هذه الوصلة مضافة بالفعل لدى الشيخ إبراهيم الدويش (المادة #'.$this->c.'، الوصلة #'.$m9.').',
    ])->assertSessionDoesntHaveErrors('target.'.$this->a);
    expect(kfpState())->toBe($before)->and(session()->getOldInput('targets'))->toBe([$this->a, $this->b, $this->c]);

    // An unselected member's conflict does not block: A alone is accepted.
    kfpPost($this, $this->boss, $this->b, [$this->a])->assertSessionHasNoErrors();
    expect(kfpMirrors($this->a))->toBe([KFP_M.'new.mp4']);
});

it('21. refuses two selected members that now share an author, naming both, and keeps the per-author rule', function () {
    app(MoveKhotabItemAction::class)->execute($this->boss, KhotabItem::query()->findOrFail($this->c), 8, 0, 0);
    $before = kfpState();

    $message = 'المادتان #'.$this->b.' و#'.$this->c.' للداعية نفسه (الشيخ أحمد شاكر) — قاعدة التكرار الحالية تمنع تكرار الوصلة لدى الداعية، فاختر واحدة منها فقط.';
    kfpPost($this, $this->boss, $this->a, [$this->a, $this->b, $this->c])->assertSessionHasErrors(['target.'.$this->b => $message, 'target.'.$this->c => $message]);
    expect(kfpState())->toBe($before);

    kfpPost($this, $this->boss, $this->a, [$this->a, $this->b])->assertSessionHasNoErrors();
    // C now shares B's author, who has the link: refused on C, as the single page would.
    kfpPost($this, $this->boss, $this->a, [$this->c])->assertSessionHasErrors('target.'.$this->c);
    expect(kfpMirrors($this->c))->toBe([]);
});

// ─── 22–25: writes, atomicity, independence ────────────────────────────────────────────────────────────────────

it('22. writes the mirror page\'s fields and defaults, counters, lastmirror and the audit pair with source family_bulk', function () {
    kfp()->table('nuke_islamic_khotab')->update(['mirror' => 0, 'lastmirror' => 1]);
    kfpPost($this, $this->boss, $this->a, [$this->a, $this->c], ['vedio' => '0', 'backupme' => '1', 'linksize_mb' => '1.5'])->assertSessionHasNoErrors();
    // The defaults a single-path mirror gets (the table's own — production `down = 2, trial = 0`).
    $single = H::insert('nuke_islamic_khotab', ['author' => 21, 'title' => 'x', 'vedio' => 1, 'link' => 'https://x/s.mp4', 'channel_id' => 0]);
    $this->withSession(H::session($this->boss))->post(route('admin.mirrors.khotab.store', $single), ['link' => KFP_M.'s.mp4', 'vedio' => '1'])->assertSessionHasNoErrors();
    $defaults = kfp()->table('nuke_islamic_mirror')->where('khid', $single)->first(['down', 'trial', 'hits', 'online', 'percent', 'booking', 'downloader', 'checktime']);
    $familyId = (int) kfp()->table('khotab_material_family_members')->where('khotab_id', $this->a)->value('family_id');

    foreach ([$this->a, $this->c] as $id) {
        $m = kfp()->table('nuke_islamic_mirror')->where('khid', $id)->first();
        expect([$m->link, $m->comment, (int) $m->linksize, (int) $m->vedio, (int) $m->backupme])->toBe([KFP_M.'new.mp4', 'جودة عالية', 1572864, 0, 1])
            ->and(array_intersect_key((array) $m, (array) $defaults))->toEqual((array) $defaults);
        $k = kfp()->table('nuke_islamic_khotab')->where('id', $id)->first();
        expect((int) $k->mirror)->toBe(1)->and((int) $k->lastmirror)->toBe((int) $m->time);
        $audit = kfp()->table('admin_audit_log')->where('action', 'add_mirror')->where(fn ($q) => $q->where(fn ($w) => $w->where('entity_type', 'mirror')->where('entity_id', $m->id))
            ->orWhere(fn ($w) => $w->where('entity_type', 'item')->where('entity_id', $id)))->orderBy('id')->get();
        expect($audit)->toHaveCount(2);
        $extra = ['source' => 'family_bulk', 'family_id' => $familyId, 'batch_targets' => [$this->a, $this->c]];
        expect(json_decode($audit[0]->metadata, true))->toBe(['item_id' => $id, 'link' => KFP_M.'new.mp4', 'comment' => 'جودة عالية', 'linksize' => 1572864, 'vedio' => 0, 'backupme' => 1] + $extra)
            ->and(json_decode($audit[1]->metadata, true))->toBe(['mirror_id' => (int) $m->id] + $extra);
    }
    expect(kfp()->table('nuke_islamic_khotab')->where('id', $this->b)->value('mirror'))->toBe(0)
        ->and(kfp()->table('khotab_material_families')->count())->toBe(1)->and(kfp()->table('nuke_islamic_khotab')->count())->toBe(4);   // the trio + the single-path material
});

it('23–24. rolls the whole operation back when the last target, its counter or its last audit row fails', function (string $sql) {
    kfp()->statement(str_replace(['{c}'], [$this->c], $sql));
    $before = kfpState();
    try {
        $this->withoutExceptionHandling();
        kfpPost($this, $this->boss, $this->a, [$this->a, $this->b, $this->c]);
        $this->fail('the forced failure must surface');
    } catch (Throwable $e) {
        expect($e->getMessage())->toContain('forced failure');
    }
    expect(kfpState())->toBe($before);
})->with([
    'the last mirror' => ["CREATE TRIGGER kfp_fail BEFORE INSERT ON nuke_islamic_mirror WHEN NEW.khid = {c} BEGIN SELECT RAISE(ABORT, 'forced failure'); END"],
    'the last counter' => ["CREATE TRIGGER kfp_fail BEFORE UPDATE OF mirror ON nuke_islamic_khotab WHEN NEW.id = {c} BEGIN SELECT RAISE(ABORT, 'forced failure'); END"],
    'the last audit row' => ["CREATE TRIGGER kfp_fail BEFORE INSERT ON admin_audit_log WHEN NEW.entity_type = 'item' AND NEW.entity_id = {c} BEGIN SELECT RAISE(ABORT, 'forced failure'); END"],
]);

it('25. keeps every new mirror and material independent afterwards (edit, delete, material edit, material delete)', function () {
    kfpPost($this, $this->boss, $this->a, [$this->a, $this->b, $this->c])->assertSessionHasNoErrors();
    $mirrorOf = fn (int $id) => Mirror::query()->where('khid', $id)->firstOrFail();

    app(UpdateKhotabMirrorAction::class)->execute($this->boss, $mirrorOf($this->b), ['link' => KFP_M.'edited.mp4', 'comment' => 'معدلة', 'vedio' => 1]);
    expect(kfpMirrors($this->a))->toBe([KFP_M.'new.mp4'])->and(kfpMirrors($this->b))->toBe([KFP_M.'edited.mp4'])->and(kfpMirrors($this->c))->toBe([KFP_M.'new.mp4']);

    $this->withSession(H::session($this->boss))->delete(route('admin.mirrors.khotab.destroy', $mirrorOf($this->c)))->assertSessionHasNoErrors();
    expect(kfpMirrors($this->a))->toBe([KFP_M.'new.mp4'])->and(kfpMirrors($this->c))->toBe([])
        ->and((int) kfp()->table('nuke_islamic_khotab')->where('id', $this->a)->value('mirror'))->toBe(1);

    app(UpdateKhotabItemAction::class)->execute($this->boss, KhotabItem::query()->findOrFail($this->a), ['title' => 'عنوان جديد', 'Location' => 0]);
    expect(kfp()->table('nuke_islamic_khotab')->whereIn('id', [$this->b, $this->c])->pluck('title')->unique()->all())->toBe(['مادة trio']);

    app(DeleteKhotabItemAction::class)->execute($this->boss, KhotabItem::query()->findOrFail($this->b));
    expect(kfp()->table('nuke_islamic_khotab')->whereIn('id', [$this->a, $this->c])->count())->toBe(2)
        ->and(kfpMirrors($this->a))->toBe([KFP_M.'new.mp4'])
        ->and(kfp()->table('khotab_material_family_members')->pluck('khotab_id')->map(fn ($v) => (int) $v)->all())->toBe([$this->a, $this->c]);
});

// ─── 26–28: single parity, queries, maximum size ───────────────────────────────────────────────────────────────

it('26. the default selection (only this material) is the ordinary single path, with source: single', function () {
    kfpPost($this, $this->boss, $this->b, [$this->b])->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'تمت إضافة الوصلة البديلة #'.kfp()->table('nuke_islamic_mirror')->max('id'));
    $meta = kfp()->table('admin_audit_log')->where('action', 'add_mirror')->orderBy('id')->pluck('metadata')->map(fn ($m) => json_decode($m, true))->all();
    expect($meta[0]['source'])->toBe('single')->and($meta[0])->not->toHaveKey('family_id')->and($meta[1])->toBe(['mirror_id' => (int) kfp()->table('nuke_islamic_mirror')->max('id'), 'source' => 'single']);

    // The single path's own duplicate message, unchanged.
    kfpPost($this, $this->boss, $this->b, [$this->b])->assertSessionHasErrors(['link' => 'هذه الوصلة مضافة بقاعدة بيانات الموقع في المادة #'.$this->b.' (الوصلة #'.kfp()->table('nuke_islamic_mirror')->max('id').').']);
});

it('27. builds the panel with a constant number of queries, whatever the family size', function () {
    $big = kfpFamily($this, range(20, 29), 'eleven');
    $count = function (int $id) {
        $item = KhotabItem::query()->findOrFail($id);
        kfp()->flushQueryLog();
        kfp()->enableQueryLog();
        $panel = app(KhotabFamilyPanel::class)->for($this->boss, $item);
        $queries = count(kfp()->getQueryLog());
        kfp()->disableQueryLog();

        return [$queries, count($panel->members)];
    };
    [$small, $smallMembers] = $count($this->a);
    [$large, $largeMembers] = $count($big[0]);
    expect($smallMembers)->toBe(3)->and($largeMembers)->toBe(11)->and($large)->toBe($small)->and($small)->toBeLessThanOrEqual(6);
});

it('28. the maximum family: 11 members, all selected — 11 mirrors, 22 audit rows; one more target is refused', function () {
    $big = kfpFamily($this, range(20, 29), 'eleven');
    kfpPost($this, $this->boss, $big[0], $big, ['link' => KFP_M.'max.mp4'])->assertSessionHasNoErrors();
    expect(kfp()->table('nuke_islamic_mirror')->where('link', KFP_M.'max.mp4')->count())->toBe(11)
        ->and(kfp()->table('admin_audit_log')->where('action', 'add_mirror')->count())->toBe(22);
    kfpPost($this, $this->boss, $big[0], [...$big, $this->a], ['link' => KFP_M.'more.mp4'])->assertSessionHasErrors('targets');
});

it('keeps the family out of public pages and off KhotabItem (D27)', function () {
    expect(method_exists(KhotabItem::class, 'family'))->toBeFalse()->and(method_exists(KhotabItem::class, 'familyMember'))->toBeFalse();
    foreach (glob(app_path('Domain/Content').'/**/*.php') ?: [] as $file) {
        expect(file_get_contents($file))->not->toContain('KhotabMaterialFamily')->not->toContain('KhotabFamilyPanel');
    }
    expect(fn () => app(InsertKhotabFamilyMirrorAction::class)->execute($this->boss, KhotabItem::query()->findOrFail($this->a), ['link' => 'x', 'vedio' => 1], [$this->b, 0]))
        ->toThrow(ValidationException::class);
    expect(KhotabMirrorTargetMissing::class)->toBeString();
});
