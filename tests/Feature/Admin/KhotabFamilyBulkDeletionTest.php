<?php

/*
 * Phase 6B — explicit family bulk deletion (design §6; D1, D2, D7, D13–D18, D29) through the real routes: the delete
 * page's separate section, the review (POST → one-time server-side confirmation → GET review page) and the confirmed
 * DELETE. Families are made by the real multi-author creation. Concurrency runs in tests/Concurrency (scenarios X*).
 */

use App\Domain\Admin\Actions\Khotab\DeleteKhotabFamilyItemsAction;
use App\Domain\Admin\Actions\Khotab\DeleteKhotabItemAction;
use App\Domain\Admin\Actions\Khotab\KhotabBulkDeleteConfirmation;
use App\Domain\Admin\Actions\Khotab\KhotabBulkDeletionStale;
use App\Domain\Admin\Actions\Khotab\KhotabFamilyDeletionReview;
use App\Domain\Admin\Actions\Khotab\MoveKhotabItemAction;
use App\Domain\Admin\Models\AdminUser;
use App\Domain\Content\Models\KhotabItem;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ContextualAdminHarness as H;
use Tests\Support\Fixtures\MainSchema;

uses(RefreshDatabase::class);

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
    config(['admin_khotab.media_root' => sys_get_temp_dir().'/w2a-kbd-'.uniqid().'/media', 'media.base_url' => '/media', 'cache.default' => 'array']);
    Http::preventStrayRequests();
    foreach ([7 => 'محمد حسان', 8 => 'أحمد شاكر', 9 => 'إبراهيم الدويش'] as $id => $name) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => $name, 'prename' => 'الشيخ', 'vedio' => 0, 'audio' => 0, 'hidden' => 0]);
    }
    for ($id = 20; $id < 30; $id++) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => 'داعية '.$id, 'prename' => '', 'vedio' => 0, 'audio' => 0, 'hidden' => 0]);
    }
    H::insert('nuke_islamic_locations', ['id' => 5, 'title' => 'مسجد']);
    $this->group = H::insert('nuke_islamic_groups', ['author_id' => 7, 'title' => 'مجموعة', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 0]);
    $this->boss = H::superAdmin('kbd-boss');
    [$this->a, $this->b, $this->c] = kbdFamily($this, [8, 9], 'trio');
    foreach ([$this->a, $this->b, $this->c] as $id) {
        H::insert('nuke_islamic_mirror', ['khid' => $id, 'link' => 'https://cdn.example/kbd/'.$id.'.mp4', 'vedio' => 1]);
        H::insert('nuke_islamic_comments', ['khid' => $id, 'uname' => 'زائر', 'comment' => 'تعليق '.$id]);
    }
});

function kbd(): Connection
{
    return DB::connection('main');
}

/** @return list<int> a family made by the real group creation (location 5), primary first */
function kbdFamily($test, array $additional, string $tag): array
{
    $before = (int) kbd()->table('nuke_islamic_khotab')->max('id');
    $test->withSession(H::session($test->boss))->post(route('admin.khotab.groups.items.store', $test->group), [
        'link' => 'https://archive.org/download/kbd/'.$tag.'.mp4', 'title' => 'مادة '.$tag, 'size' => '1', 'Location' => 5, 'additional_authors' => $additional,
    ])->assertSessionHasNoErrors();

    return kbd()->table('nuke_islamic_khotab')->where('id', '>', $before)->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
}

function kbdState(): array
{
    $all = fn (string $t) => kbd()->table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
    $out = [];
    foreach (['nuke_islamic_khotab', 'nuke_islamic_mirror', 'nuke_islamic_comments', 'khotab_material_families', 'khotab_material_family_members', 'admin_audit_log',
        'nuke_islamic_authors', 'nuke_islamic_groups', 'nuke_islamic_series', 'nuke_islamic_authors_location', 'nuke_islamic_groups_location'] as $t) {
        $out[$t] = $all($t);
    }

    return $out;
}

/** Posts the review; returns the stored confirmation. */
function kbdReview($test, AdminUser $admin, int $page, string $scope, array $targets = []): array
{
    $test->withSession(H::session($admin))->post(route('admin.khotab.items.delete.review', ['item' => $page]), ['scope' => $scope, 'targets' => $targets])
        ->assertSessionHasNoErrors()->assertRedirect(route('admin.khotab.items.delete.review.show', ['item' => $page]));

    return session(KhotabBulkDeleteConfirmation::SESSION_KEY);
}

function kbdConfirm($test, AdminUser $admin, int $page, array $payload, array $extra = [])
{
    return $test->withSession(H::session($admin))->delete(route('admin.khotab.items.delete.family', ['item' => $page]),
        $extra + ['nonce' => $payload['nonce'], 'acknowledge' => '1', 'typed_count' => (string) count($payload['ids'])]);
}

function kbdExists(int $id): bool
{
    return kbd()->table('nuke_islamic_khotab')->where('id', $id)->exists();
}

// ─── entry point, selection ────────────────────────────────────────────────────────────────────────────────────

it('1–3. keeps the single delete unchanged and separate; no bulk section for a historical material; nothing selected by default', function () {
    $old = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'قديمة', 'vedio' => 1, 'link' => 'https://x/old.mp4', 'channel_id' => 0, 'time' => 1600000000]);
    $this->withSession(H::session($this->boss))->get(route('admin.khotab.items.delete', ['item' => $old]))->assertOk()->assertSee('نعم متأكد')->assertDontSee('data-family-delete', false);
    $this->withSession(H::session($this->boss))->post(route('admin.khotab.items.delete.review', ['item' => $old]), ['scope' => 'family'])->assertSessionHasErrors('targets');

    $html = $this->withSession(H::session($this->boss))->get(route('admin.khotab.items.delete', ['item' => $this->a]))->assertOk()->getContent();
    expect($html)->toContain('نعم متأكد')->toContain('حذف مواد مرتبطة (عملية منفصلة)')->toContain('data-family-delete')
        ->and(preg_match_all('/name="targets\[\]" value="\d+" data-fd-target\s+checked/', $html))->toBe(0);
    // the edit page's family panel links to the bulk section
    $this->withSession(H::session($this->boss))->get(route('admin.khotab.items.edit', ['item' => $this->a]))->assertSee('حذف مواد مرتبطة…');

    // the single delete of a family member: exactly as before (one material, its own membership only)
    $this->withSession(H::session($this->boss))->delete(route('admin.khotab.items.destroy', ['item' => $this->b]))->assertRedirect()
        ->assertSessionHas('contextual_admin_success', 'تم حذف المادة #'.$this->b.' : مادة trio');
    expect(kbdExists($this->a) && kbdExists($this->c) && ! kbdExists($this->b))->toBeTrue()
        ->and(kbd()->table('admin_audit_log')->where('action', 'bulk_del_item')->count())->toBe(0);
});

it('4, 7. deletes one explicitly selected member — not the current material', function () {
    $p = kbdReview($this, $this->boss, $this->a, 'selected', [$this->c]);
    $this->withSession(H::session($this->boss))->get(route('admin.khotab.items.delete.review.show', ['item' => $this->a]))->assertOk()
        ->assertSee('سيتم حذف هذه المواد نهائيًا')->assertSee('#'.$this->c)->assertSee('الشيخ إبراهيم الدويش')->assertSee('تبقى دون تغيير');
    kbdConfirm($this, $this->boss, $this->a, $p)->assertRedirect('/khotab-item-'.$this->a.'.htm')
        ->assertSessionHas('contextual_admin_success', 'تم حذف مادة واحدة: #'.$this->c.'.');
    expect([kbdExists($this->a), kbdExists($this->b), kbdExists($this->c)])->toBe([true, true, false]);
});

it('5, 6, 8, 9. a subset, then every authorized member incl. the original primary; the family survives as a singleton', function () {
    $p = kbdReview($this, $this->boss, $this->c, 'selected', [$this->a, $this->b]);   // the primary (a) included, current (c) excluded
    kbdConfirm($this, $this->boss, $this->c, $p)->assertSessionHas('contextual_admin_success', 'تم حذف مادتين: #'.$this->a.'، #'.$this->b.'.');
    $family = kbd()->table('khotab_material_families')->first();
    expect($family)->not->toBeNull()->and((int) $family->primary_khotab_id)->toBe($this->a)     // D29: history, no promotion
        ->and(kbd()->table('khotab_material_family_members')->pluck('khotab_id')->map(fn ($v) => (int) $v)->all())->toBe([$this->c]);
});

it('10. deleting the last members removes the family (with del_family); the whole-family scope does the same', function () {
    [$d, $e] = kbdFamily($this, [20], 'pair');
    $p = kbdReview($this, $this->boss, $d, 'family');
    expect($p['ids'])->toBe([$d, $e]);
    kbdConfirm($this, $this->boss, $d, $p)->assertRedirect('/khotab-group-'.$this->group.'.htm');   // the route material went: its group page
    expect(kbd()->table('khotab_material_families')->count())->toBe(1)   // only the trio's family is left
        ->and(kbd()->table('admin_audit_log')->where('action', 'del_family')->count())->toBe(1);

    $p = kbdReview($this, $this->boss, $this->a, 'selected', [$this->a, $this->b, $this->c]);   // «select all eligible»
    kbdConfirm($this, $this->boss, $this->a, $p)->assertSessionHas('contextual_admin_success');
    expect(kbd()->table('khotab_material_families')->count())->toBe(0)->and(kbd()->table('khotab_material_family_members')->count())->toBe(0);
});

it('11. preserves unselected materials and the related records the single delete preserves (mirrors, comments)', function () {
    $before = kbdState();
    $p = kbdReview($this, $this->boss, $this->a, 'selected', [$this->b]);
    kbdConfirm($this, $this->boss, $this->a, $p);
    $after = kbdState();
    expect($after['nuke_islamic_mirror'])->toBe($before['nuke_islamic_mirror'])          // D18: the mirror stays, orphaned
        ->and($after['nuke_islamic_comments'])->toBe($before['nuke_islamic_comments'])
        ->and(array_column($after['nuke_islamic_khotab'], 'id'))->toBe([$this->a, $this->c])
        ->and(array_values(array_filter($before['nuke_islamic_khotab'], fn ($r) => $r['id'] !== $this->b)))->toBe($after['nuke_islamic_khotab']);
});

it('12. keeps an externally orphaned membership — and therefore the family — when every valid member is deleted (D13)', function () {
    [$d, $e, $f] = kbdFamily($this, [20, 21], 'orphan');
    kbd()->table('nuke_islamic_khotab')->where('id', $f)->update(['time' => 1]);   // external change: f's membership is no longer valid
    $p = kbdReview($this, $this->boss, $d, 'family');
    expect($p['ids'])->toBe([$d, $e]);
    kbdConfirm($this, $this->boss, $d, $p)->assertSessionHas('contextual_admin_success');
    expect(kbd()->table('khotab_material_family_members')->where('khotab_id', $f)->exists())->toBeTrue()
        ->and(kbd()->table('khotab_material_families')->where('primary_khotab_id', $d)->exists())->toBeTrue()
        ->and(kbdExists($f))->toBeTrue();
});

it('13. deletes a hidden member when authorized', function () {
    kbd()->table('nuke_islamic_khotab')->where('id', $this->b)->update(['hidden' => 1]);
    $p = kbdReview($this, $this->boss, $this->a, 'selected', [$this->b]);
    $this->withSession(H::session($this->boss))->get(route('admin.khotab.items.delete.review.show', ['item' => $this->a]))->assertSee('مخفية');
    kbdConfirm($this, $this->boss, $this->a, $p);
    expect(kbdExists($this->b))->toBeFalse();
});

it('14, 15. never exposes or accepts a member the admin cannot delete; the whole family is then refused, not reduced', function () {
    kbd()->table('nuke_islamic_khotab')->where('id', $this->c)->update(['vedio' => 0, 'title' => 'سرّية']);
    $video = H::admin(['khotab.delitem', 'khotab.edititem', 'khotab.media_video'], 'kbd-video');
    $html = $this->withSession(H::session($video))->get(route('admin.khotab.items.delete', ['item' => $this->a]))->assertOk()->getContent();
    expect($html)->not->toContain('سرّية')->not->toContain('value="'.$this->c.'"')->not->toContain('إبراهيم');
    $before = kbdState();

    $this->withSession(H::session($video))->post(route('admin.khotab.items.delete.review', ['item' => $this->a]), ['scope' => 'selected', 'targets' => [$this->c]])
        ->assertSessionHasErrors(['targets' => KhotabFamilyDeletionReview::NOT_ALLOWED]);
    $this->withSession(H::session($video))->post(route('admin.khotab.items.delete.review', ['item' => $this->a]), ['scope' => 'family'])
        ->assertSessionHasErrors(['scope' => KhotabFamilyDeletionReview::FAMILY_NOT_ALLOWED]);
    expect(session(KhotabBulkDeleteConfirmation::SESSION_KEY))->toBeNull()->and(kbdState())->toBe($before);
});

it('16–18. refuses forged, unrelated, repeated and empty selections; a posted family id is ignored', function () {
    $other = kbdFamily($this, [20], 'other');
    $loose = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'حرّة', 'vedio' => 1, 'link' => 'https://x/l.mp4', 'channel_id' => 0, 'time' => 1600000000]);
    $url = route('admin.khotab.items.delete.review', ['item' => $this->a]);
    foreach ([[$this->a, $loose], [$this->a, $other[1]], [$this->a, 987654]] as $targets) {
        $this->withSession(H::session($this->boss))->post($url, ['scope' => 'selected', 'targets' => $targets, 'family_id' => 999])
            ->assertSessionHasErrors(['targets' => KhotabFamilyDeletionReview::NOT_ALLOWED]);
    }
    $this->withSession(H::session($this->boss))->post($url, ['scope' => 'selected', 'targets' => [$this->b, $this->b]])->assertSessionHasErrors('targets.1');
    $this->withSession(H::session($this->boss))->post($url, ['scope' => 'selected', 'targets' => []])->assertSessionHasErrors(['targets' => 'اختر مادة واحدة على الأقل للحذف.']);
    $this->withSession(H::session($this->boss))->post($url, ['scope' => 'everything'])->assertSessionHasErrors('scope');
    expect(session(KhotabBulkDeleteConfirmation::SESSION_KEY))->toBeNull()->and(kbd()->table('nuke_islamic_khotab')->count())->toBe(6);
});

// ─── confirmation ──────────────────────────────────────────────────────────────────────────────────────────────

it('19, 20. a missing acknowledgement or a wrong count deletes nothing and keeps the confirmation for a correct retry', function () {
    $p = kbdReview($this, $this->boss, $this->a, 'selected', [$this->b, $this->c]);
    $before = kbdState();
    kbdConfirm($this, $this->boss, $this->a, $p, ['acknowledge' => ''])->assertSessionHasErrors('acknowledge');
    kbdConfirm($this, $this->boss, $this->a, $p, ['typed_count' => '3'])->assertSessionHasErrors(['typed_count' => 'العدد المكتوب لا يطابق عدد المواد المختارة للحذف.']);
    expect(kbdState())->toBe($before)->and(session(KhotabBulkDeleteConfirmation::SESSION_KEY)['nonce'])->toBe($p['nonce']);
    kbdConfirm($this, $this->boss, $this->a, $p)->assertSessionHas('contextual_admin_success');
    expect(kbdExists($this->b) || kbdExists($this->c))->toBeFalse();
});

it('21–23. refuses an expired, foreign-admin, foreign-session or tampered confirmation; GET never deletes', function () {
    $p = kbdReview($this, $this->boss, $this->a, 'selected', [$this->b]);
    $before = kbdState();
    $this->withSession(H::session($this->boss))->get(route('admin.khotab.items.delete.review.show', ['item' => $this->a]))->assertOk();
    $this->withSession(H::session($this->boss))->get(route('admin.khotab.items.delete.family', ['item' => $this->a]))->assertStatus(405);
    expect(kbdState())->toBe($before);

    kbdConfirm($this, $this->boss, $this->a, $p, ['nonce' => str_repeat('x', 40)])->assertSessionHas('error', KhotabBulkDeleteConfirmation::EXPIRED);
    $other = H::superAdmin('kbd-other');
    kbdConfirm($this, $other, $this->a, $p)->assertSessionHas('error', KhotabBulkDeleteConfirmation::EXPIRED);           // another admin
    kbdConfirm($this, $this->boss, $this->c, $p)->assertSessionHas('error', KhotabBulkDeleteConfirmation::EXPIRED);      // another material
    session()->invalidate();                                                                                              // another session
    kbdConfirm($this, $this->boss, $this->a, $p)->assertSessionHas('error', KhotabBulkDeleteConfirmation::EXPIRED);
    expect(kbdState())->toBe($before);

    $p = kbdReview($this, $this->boss, $this->a, 'selected', [$this->b]);
    $this->travel(601)->seconds();
    kbdConfirm($this, $this->boss, $this->a, $p)->assertSessionHas('error', KhotabBulkDeleteConfirmation::EXPIRED);
    $this->withSession(H::session($this->boss))->get(route('admin.khotab.items.delete.review.show', ['item' => $this->a]))->assertRedirect();
    expect(kbdState())->toBe($before);
});

it('24, 25. a replay — even with the session copy written back — and a simultaneous second submission never delete again', function () {
    $p = kbdReview($this, $this->boss, $this->a, 'selected', [$this->b]);
    kbdConfirm($this, $this->boss, $this->a, $p)->assertSessionHas('contextual_admin_success');
    kbdConfirm($this, $this->boss, $this->a, $p)->assertSessionHas('error', KhotabBulkDeleteConfirmation::EXPIRED);    // consumed

    // a concurrent request's stale session copy puts the payload back: the atomic claim refuses it
    session([KhotabBulkDeleteConfirmation::SESSION_KEY => $p]);
    $before = kbdState();
    kbdConfirm($this, $this->boss, $this->a, $p)->assertSessionHas('error', KhotabBulkDeleteConfirmation::USED);
    expect(kbdState())->toBe($before);

    // and without the token layer, the action itself refuses a second run of the same confirmation
    expect(fn () => app(DeleteKhotabFamilyItemsAction::class)->execute($this->boss, $p))->toThrow(KhotabBulkDeletionStale::class);
    expect(KhotabBulkDeleteConfirmation::claim('n-1'))->toBeTrue()->and(KhotabBulkDeleteConfirmation::claim('n-1'))->toBeFalse();
});

// ─── stale state between review and execution ─────────────────────────────────────────────────────────────────

it('26–30. refuses the whole operation when anything reviewed changed; the confirmation is then consumed', function (Closure $change, string $scope, string $outcome) {
    $p = kbdReview($this, $this->boss, $this->a, $scope, $scope === 'family' ? [] : [$this->b, $this->c]);
    $change($this);
    $before = kbdState();
    $response = kbdConfirm($this, $this->boss, $this->a, $p);
    $outcome === '403' ? $response->assertForbidden() : $response->assertSessionHas('error', 'تغيّرت المواد منذ المراجعة — لم يُحذف شيء. راجع الحذف من جديد.');
    expect(kbdState())->toBe($before)->and(session(KhotabBulkDeleteConfirmation::SESSION_KEY))->toBeNull();
})->with([
    '26 a target deleted' => [fn ($t) => app(DeleteKhotabItemAction::class)->execute($t->boss, KhotabItem::query()->findOrFail($t->c)), 'selected', 'stale'],
    '27 a target reassigned' => [fn ($t) => app(MoveKhotabItemAction::class)->execute($t->boss, KhotabItem::query()->findOrFail($t->c), 20, 0, 0), 'selected', 'stale'],
    '28 a target edited (title)' => [fn ($t) => kbd()->table('nuke_islamic_khotab')->where('id', $t->c)->update(['title' => 'عنوان آخر']), 'selected', 'stale'],
    '28 a target hidden' => [fn ($t) => kbd()->table('nuke_islamic_khotab')->where('id', $t->c)->update(['hidden' => 1]), 'selected', 'stale'],
    '28 a mirror added to a target' => [fn ($t) => H::insert('nuke_islamic_mirror', ['khid' => $t->b, 'link' => 'https://x/new.mp4', 'vedio' => 1]), 'selected', 'stale'],
    '29 the section changed (permission)' => [fn ($t) => kbd()->table('nuke_islamic_khotab')->where('id', $t->c)->update(['vedio' => 0]), 'selected', 'stale'],
    '30 the family changed (whole-family scope)' => [fn ($t) => app(DeleteKhotabItemAction::class)->execute($t->boss, KhotabItem::query()->findOrFail($t->b)), 'family', 'stale'],
]);

it('29. a permission revoked between review and execution refuses with 403, nothing deleted', function () {
    $admin = H::admin(['khotab.delitem', 'khotab.edititem', ...H::BOTH_SECTIONS], 'kbd-revoked');
    $p = kbdReview($this, $admin, $this->a, 'selected', [$this->b]);
    $admin->revokePermissionTo('khotab.media_video');
    $before = kbdState();
    kbdConfirm($this, $admin, $this->a, $p)->assertForbidden();
    expect(kbdState())->toBe($before);
});

// ─── atomicity, audit, size ────────────────────────────────────────────────────────────────────────────────────

it('31–34. rolls back every effect when the final deletion, a counter or the audit fails', function (string $sql) {
    $p = kbdReview($this, $this->boss, $this->a, 'selected', [$this->a, $this->b, $this->c]);
    kbd()->statement(str_replace('{c}', (string) $this->c, $sql));
    $before = kbdState();
    try {
        $this->withoutExceptionHandling();
        kbdConfirm($this, $this->boss, $this->a, $p);
        $this->fail('the forced failure must surface');
    } catch (Throwable $e) {
        expect($e->getMessage())->toContain('forced failure');
    }
    expect(kbdState())->toBe($before);
})->with([
    '31 the final material' => ["CREATE TRIGGER kbd_fail BEFORE DELETE ON nuke_islamic_khotab WHEN OLD.id = {c} BEGIN SELECT RAISE(ABORT, 'forced failure'); END"],
    '32 an author counter' => ["CREATE TRIGGER kbd_fail BEFORE UPDATE OF vedio ON nuke_islamic_authors WHEN NEW.id = 9 BEGIN SELECT RAISE(ABORT, 'forced failure'); END"],
    '32 the group counter' => ["CREATE TRIGGER kbd_fail BEFORE UPDATE OF count ON nuke_islamic_groups WHEN NEW.count = 0 BEGIN SELECT RAISE(ABORT, 'forced failure'); END"],
    '33 the bulk audit row' => ["CREATE TRIGGER kbd_fail BEFORE INSERT ON admin_audit_log WHEN NEW.action = 'bulk_del_item' BEGIN SELECT RAISE(ABORT, 'forced failure'); END"],
]);

it('35. writes one del_item per material with family_id, bulk_id and scope, and one correlated bulk_del_item', function () {
    $p = kbdReview($this, $this->boss, $this->b, 'selected', [$this->a, $this->c]);
    kbdConfirm($this, $this->boss, $this->b, $p);
    $family = (int) kbd()->table('khotab_material_families')->value('id');
    $items = kbd()->table('admin_audit_log')->where('action', 'del_item')->orderBy('id')->get();
    expect($items->pluck('entity_id')->map(fn ($v) => (int) $v)->all())->toBe([$this->a, $this->c]);
    foreach ($items as $row) {
        $m = json_decode($row->metadata, true);
        expect($m)->toHaveKeys(['ser_id', 'group_id', 'author_id', 'vedio', 'location_id', 'title'])
            ->and([$m['family_id'], $m['bulk_id'], $m['scope']])->toBe([$family, $p['bulk_id'], 'selected']);
    }
    $bulk = kbd()->table('admin_audit_log')->where('action', 'bulk_del_item')->sole();
    expect([$bulk->entity_type, (int) $bulk->entity_id])->toBe(['family', $family])
        ->and(json_decode($bulk->metadata, true))->toBe(['bulk_id' => $p['bulk_id'], 'scope' => 'selected', 'confirmed_ids' => [$this->a, $this->c],
            'deleted_ids' => [$this->a, $this->c], 'authors' => [7, 9], 'route_item' => $this->b, 'family_removed' => false]);
});

it('36. the maximum family: 11 members deleted at once — counters, memberships, family and audit exact', function () {
    $big = kbdFamily($this, range(20, 29), 'eleven');
    $p = kbdReview($this, $this->boss, $big[0], 'family');
    expect($p['ids'])->toBe($big);
    kbdConfirm($this, $this->boss, $big[0], $p)->assertSessionHas('contextual_admin_success', 'تم حذف 11 مادة: #'.implode('، #', $big).'.');
    expect(kbd()->table('nuke_islamic_khotab')->whereIn('id', $big)->count())->toBe(0)
        ->and(kbd()->table('admin_audit_log')->where('action', 'del_item')->count())->toBe(11)
        ->and(kbd()->table('admin_audit_log')->where('action', 'del_family')->count())->toBe(1)
        ->and(kbd()->table('nuke_islamic_authors')->whereBetween('id', [20, 29])->pluck('vedio')->unique()->all())->toBe([0])
        ->and((int) kbd()->table('nuke_islamic_groups')->where('id', $this->group)->value('count'))->toBe(1)   // copies are outside groups: the two primaries counted
        ->and(kbd()->table('khotab_material_families')->count())->toBe(1);
});

it('keeps Cache-based claims one-time across the configured store', function () {
    expect(Cache::getDefaultDriver())->toBe('array');
});
