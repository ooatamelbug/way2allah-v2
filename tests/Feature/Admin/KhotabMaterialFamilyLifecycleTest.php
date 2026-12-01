<?php

/*
 * Material Family — Phase 3: family creation in the three Multi-Author creation flows, membership cleanup in the
 * single delete, and membership through edit / move (design §3.2–3.4, §8, §10; D1, D2, D13, D26–D29). Through the
 * real routes, on in-memory SQLite; database invariants, not only responses. Real concurrency (cases 17–19) runs on
 * disposable MySQL 5.7 / MariaDB 10.11.19 databases (design §22).
 */

use App\Domain\Admin\Models\KhotabMaterialFamily;
use App\Domain\Admin\Models\KhotabMaterialFamilyMember;
use App\Domain\Admin\Support\KhotabLockProtocol;
use App\Domain\Content\Models\KhotabItem;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ContextualAdminHarness as H;
use Tests\Support\Fixtures\MainSchema;

uses(RefreshDatabase::class);

const KFL_LINK = 'https://archive.org/download/kfl/lecture.mp4';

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
    config(['admin_khotab.media_root' => sys_get_temp_dir().'/w2a-kfl-'.uniqid().'/media', 'media.base_url' => '/media']);
    Http::preventStrayRequests();

    foreach ([7 => 'محمد حسان', 8 => 'أحمد شاكر', 9 => 'إبراهيم الدويش', 10 => 'مصطفى العدوي'] as $id => $name) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => $name, 'prename' => '', 'vedio' => 10, 'audio' => 5, 'hidden' => 0]);
    }
    H::insert('nuke_sat_channels', ['id' => 3, 'title' => 'قناة']);
    H::insert('nuke_islamic_locations', ['id' => 5, 'title' => 'مسجد']);
    $this->group = H::insert('nuke_islamic_groups', ['author_id' => 7, 'title' => 'مجموعة', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 0]);
    $this->series = H::insert('nuke_islamic_series', ['author_id' => 7, 'group_id' => 0, 'title' => 'سلسلة', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 3, 'count' => 0, 'lastupdate' => 1]);
    $this->boss = H::superAdmin('kfl-boss');
});

function kflMain(): Connection
{
    return DB::connection('main');
}

function kflStore($test, string $context): string
{
    return match ($context) {
        'author' => route('admin.khotab.authors.items.store', [7, 'video']),
        'group' => route('admin.khotab.groups.items.store', $test->group),
        'series' => route('admin.khotab.series.items.store', $test->series),
    };
}

function kflForm(array $extra = []): array
{
    return $extra + ['link' => KFL_LINK, 'title' => 'لقاء مشترك', 'description' => 'وصف', 'size' => '2', 'Location' => 5, 'Channel' => 3];
}

/** Creates a family through the route; returns the material ids in creation order (primary first). */
function kflCreate($test, array $additional = [8, 9], string $context = 'group', string $link = KFL_LINK): array
{
    $before = kflMain()->table('nuke_islamic_khotab')->max('id') ?? 0;
    $test->withSession(H::session($test->boss))->post(kflStore($test, $context), kflForm(['link' => $link, 'additional_authors' => $additional]))
        ->assertSessionHasNoErrors()->assertRedirect();

    return kflMain()->table('nuke_islamic_khotab')->where('id', '>', $before)->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
}

function kflDelete($test, int $id): void
{
    $test->withSession(H::session($test->boss))->delete(route('admin.khotab.items.destroy', $id))->assertRedirect();
}

/** Every family and member row, to prove a refusal or a rollback changed nothing. */
function kflFamilyState(): array
{
    return [
        kflMain()->table('khotab_material_families')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
        kflMain()->table('khotab_material_family_members')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
    ];
}

function kflState(): array
{
    return [
        'items' => kflMain()->table('nuke_islamic_khotab')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
        'authors' => kflMain()->table('nuke_islamic_authors')->orderBy('id')->get(['id', 'vedio', 'audio'])->map(fn ($r) => (array) $r)->all(),
        'audit' => kflMain()->table('admin_audit_log')->count(),
        'families' => kflFamilyState(),
    ];
}

function kflAudit(string $action): array
{
    return kflMain()->table('admin_audit_log')->where('action', $action)->orderBy('id')->get()
        ->map(fn ($r) => ['entity' => (int) $r->entity_id] + (json_decode((string) $r->metadata, true) ?? []))->all();
}

function kflMembers(int $familyId): array
{
    return kflMain()->table('khotab_material_family_members')->where('family_id', $familyId)->orderBy('position')
        ->get()->map(fn ($m) => [(int) $m->position, (int) $m->khotab_id])->all();
}

// ─── 1, 14: single-author creation and historical materials ─────────────────────────────────────────────────────

it('1. single-author creation creates no family, and its audit row is unchanged', function (string $context) {
    $this->withSession(H::session($this->boss))->post(kflStore($this, $context), kflForm())->assertSessionHasNoErrors();

    expect(kflFamilyState())->toBe([[], []])
        ->and(kflAudit('add_item'))->toHaveCount(1)
        ->and(kflAudit('add_item')[0])->not->toHaveKey('family_id')
        ->and(kflAudit('add_family'))->toBe([]);
})->with(['author', 'group', 'series']);

it('14. deleting a historical material (no family) behaves exactly as before', function () {
    $id = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'قديمة', 'vedio' => 1, 'link' => KFL_LINK, 'channel_id' => 0, 'time' => 1_600_000_000]);
    $other = kflCreate($this, [8], 'author', KFL_LINK.'?f');
    $families = kflFamilyState();

    kflDelete($this, $id);

    expect(kflMain()->table('nuke_islamic_khotab')->where('id', $id)->exists())->toBeFalse()
        ->and(kflAudit('del_item')[0])->toBe(['entity' => $id, 'ser_id' => 0, 'group_id' => 0, 'author_id' => 7, 'vedio' => 1, 'location_id' => 0, 'title' => kflAudit('del_item')[0]['title']])
        ->and(kflAudit('del_family'))->toBe([])
        ->and(kflFamilyState())->toBe($families)
        ->and(KhotabMaterialFamilyMember::forMaterial(KhotabItem::query()->findOrFail($other[0])))->not->toBeNull();
});

// ─── 2, 3, 4: multi-author creation ─────────────────────────────────────────────────────────────────────────────

it('2/4. multi-author creation makes exactly one family: primary first, copies by ascending author, real identity', function (string $context) {
    $ids = kflCreate($this, [9, 8], $context);   // posted out of order on purpose
    [$primary, $copy8, $copy9] = $ids;
    $items = kflMain()->table('nuke_islamic_khotab')->whereIn('id', $ids)->get()->keyBy('id');
    $family = KhotabMaterialFamily::query()->sole();

    expect(kflMain()->table('khotab_material_families')->count())->toBe(1)
        ->and($family->primary_khotab_id)->toBe($primary)
        ->and($family->created_by_admin_id)->toBe((int) $this->boss->id)
        ->and($family->members->map(fn ($m) => [$m->position, $m->khotab_id, $m->author_id_at_creation, $m->material_time])->all())->toBe([
            [0, $primary, 7, (int) $items[$primary]->time],
            [1, $copy8, 8, (int) $items[$copy8]->time],
            [2, $copy9, 9, (int) $items[$copy9]->time],
        ])
        ->and($family->verifiedMembers()->pluck('khotab_id')->all())->toBe($ids);

    // audit (design §10): add_item per material with family_id, then one add_family
    expect(collect(kflAudit('add_item'))->pluck('family_id')->all())->toBe([$family->id, $family->id, $family->id])
        ->and(kflAudit('add_family'))->toBe([['entity' => $family->id, 'primary' => $primary, 'members' => $ids, 'authors' => [7, 8, 9]]]);
})->with(['author', 'group', 'series']);

it('3. the maximum number of additional sheikhs gives an 11-member family, positions 0..10', function () {
    for ($id = 20; $id < 30; $id++) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => 'داعية '.$id, 'prename' => '', 'hidden' => 0]);
    }
    expect(config('admin_khotab.additional_authors.max'))->toBe(10);

    $ids = kflCreate($this, range(20, 29), 'author');

    $family = KhotabMaterialFamily::query()->sole();
    expect($ids)->toHaveCount(11)
        ->and($family->members->pluck('position')->all())->toBe(range(0, 10))
        ->and($family->members->pluck('khotab_id')->all())->toBe($ids)
        ->and($family->members->pluck('author_id_at_creation')->all())->toBe([7, ...range(20, 29)]);
});

// ─── 5, 6, 7: atomic rollback ───────────────────────────────────────────────────────────────────────────────────

it('5/6/7. a failure in a material, the family or a membership rolls back the whole creation', function (string $table, string $when) {
    kflMain()->statement("CREATE TRIGGER kfl_fail BEFORE INSERT ON {$table} WHEN {$when} BEGIN SELECT RAISE(ABORT, 'forced failure'); END");
    $before = kflState();

    $this->withSession(H::session($this->boss))->post(kflStore($this, 'series'), kflForm(['additional_authors' => [8, 9]]))->assertStatus(500);

    expect(kflState())->toBe($before)
        ->and(kflMain()->table('nuke_islamic_authors_location')->count() + kflMain()->table('nuke_islamic_series_location')->count())->toBe(0)
        ->and((int) kflMain()->table('nuke_islamic_series')->where('id', $this->series)->value('count'))->toBe(0);
})->with([
    '5. second copy (material)' => ['nuke_islamic_khotab', 'NEW.author = 9'],
    '6. family row' => ['khotab_material_families', '1'],
    '7. last membership' => ['khotab_material_family_members', 'NEW.position = 2'],
]);

// ─── 8: duplicate detection and authorization ───────────────────────────────────────────────────────────────────

it('8. a duplicate-link or authorization refusal creates no family and writes nothing', function () {
    $a = H::insert('nuke_islamic_khotab', ['author' => 9, 'title' => 'عند إبراهيم', 'vedio' => 1, 'link' => KFL_LINK, 'channel_id' => 0]);
    $before = kflState();

    $this->withSession(H::session($this->boss))->post(kflStore($this, 'group'), kflForm(['additional_authors' => [8, 9]]))
        ->assertSessionHasErrors(['link' => 'هذه الوصلة مضافة بالفعل لدى: إبراهيم الدويش (المادة #'.$a.' عند إبراهيم)']);
    expect(kflState())->toBe($before);

    $audioOnly = H::admin(['khotab.additem', 'khotab.media_audio'], 'kfl-audio');
    $this->withSession(H::session($audioOnly))->post(route('admin.khotab.authors.items.store', [7, 'video']), kflForm(['link' => KFL_LINK.'?x', 'additional_authors' => [8]]))
        ->assertStatus(403);
    expect(kflState())->toBe($before);
});

// ─── 9–12: single delete ────────────────────────────────────────────────────────────────────────────────────────

it('9. deleting an additional member removes only that material and its membership', function () {
    [$primary, $copy8, $copy9] = kflCreate($this);
    $family = (int) kflMain()->table('khotab_material_families')->value('id');
    // things that belong to other members, which must not move
    H::insert('nuke_islamic_mirror', ['khid' => $primary, 'link' => 'https://archive.org/download/kfl/m.mp4', 'vedio' => 1]);
    kflMain()->table('nuke_islamic_khotab')->where('id', $copy8)->update(['hidden' => 1, 'mirror' => 4]);
    $others = fn () => [
        kflMain()->table('nuke_islamic_khotab')->whereIn('id', [$primary, $copy8])->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
        kflMain()->table('nuke_islamic_mirror')->get()->map(fn ($r) => (array) $r)->all(),
        kflMain()->table('nuke_islamic_authors')->whereIn('id', [7, 8])->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
    ];
    $before = $others();

    kflDelete($this, $copy9);

    expect(kflMain()->table('nuke_islamic_khotab')->where('id', $copy9)->exists())->toBeFalse()
        ->and($others())->toBe($before)
        ->and(kflMembers($family))->toBe([[0, $primary], [1, $copy8]])
        ->and(kflAudit('del_item')[0]['family_id'])->toBe($family)
        ->and(kflAudit('del_family'))->toBe([]);
});

it('10/20. deleting the original primary keeps a working family: no promotion, history kept, found from any member', function () {
    [$primary, $copy8, $copy9] = kflCreate($this);
    $family = KhotabMaterialFamily::query()->sole();

    kflDelete($this, $primary);

    $family->refresh();
    expect($family->primary_khotab_id)->toBe($primary)                                    // creation history (D29)
        ->and(kflMembers($family->id))->toBe([[1, $copy8], [2, $copy9]])                  // no member promoted to 0
        ->and($family->primaryMember)->toBeNull()
        ->and($family->verifiedMembers()->pluck('khotab_id')->all())->toBe([$copy8, $copy9]);
    foreach ([$copy8, $copy9] as $id) {                                                    // discovered from any survivor
        expect(KhotabMaterialFamilyMember::forMaterial(KhotabItem::query()->findOrFail($id))?->family_id)->toBe($family->id);
    }

    // a reused primary id is never proof of identity (D29): an unrelated material with that id is not a member
    kflMain()->table('nuke_islamic_khotab')->insert(['id' => $primary, 'author' => 10, 'title' => 'غريبة', 'vedio' => 1, 'link' => KFL_LINK.'?r', 'channel_id' => 0, 'time' => 1]);
    expect(KhotabMaterialFamilyMember::forMaterial(KhotabItem::query()->findOrFail($primary)))->toBeNull()
        ->and($family->verifiedMembers()->pluck('khotab_id')->all())->toBe([$copy8, $copy9]);
});

it('11/12. a family is kept with one member and removed with its last membership (del_family audited)', function () {
    [$primary, $copy] = kflCreate($this, [8]);
    $family = (int) kflMain()->table('khotab_material_families')->value('id');

    kflDelete($this, $primary);
    expect(kflMembers($family))->toBe([[1, $copy]])
        ->and(kflMain()->table('khotab_material_families')->where('id', $family)->exists())->toBeTrue();

    kflDelete($this, $copy);
    expect(kflFamilyState())->toBe([[], []])
        ->and(collect(kflAudit('del_item'))->pluck('family_id')->all())->toBe([$family, $family])
        ->and(kflAudit('del_family'))->toBe([['entity' => $family, 'item_id' => $copy]]);
    $order = kflMain()->table('admin_audit_log')->orderBy('id')->pluck('action')->all();
    expect(array_slice($order, -2))->toBe(['del_item', 'del_family']);
});

// ─── 13: edit and reassignment ──────────────────────────────────────────────────────────────────────────────────

it('13. editing and moving members keeps their membership, identity and creation author; display uses the current author', function () {
    [$primary, $copy8] = kflCreate($this, [8]);
    $members = kflFamilyState()[1];
    $time = kflMain()->table('nuke_islamic_khotab')->whereIn('id', [$primary, $copy8])->pluck('time', 'id')->all();

    $this->withSession(H::session($this->boss))->put(route('admin.khotab.items.update', $copy8), ['title' => 'عنوان جديد', 'Location' => 0])->assertRedirect();
    $this->withSession(H::session($this->boss))->put(route('admin.khotab.items.move.save', $copy8), ['author_id' => 10, 'group_id' => 0, 'ser_id' => 0])->assertSessionHasNoErrors();
    $this->withSession(H::session($this->boss))->put(route('admin.khotab.items.move.save', $primary), ['author_id' => 9, 'group_id' => 0, 'ser_id' => 0])->assertSessionHasNoErrors();

    $family = KhotabMaterialFamily::query()->sole();
    expect(kflFamilyState()[1])->toBe($members)                                               // rows untouched
        ->and(kflMain()->table('nuke_islamic_khotab')->whereIn('id', [$primary, $copy8])->pluck('time', 'id')->all())->toBe($time)
        ->and($family->verifiedMembers()->map(fn ($m) => [$m->khotab_id, (int) $m->material?->author, $m->author_id_at_creation])->all())
        ->toBe([[$primary, 9, 7], [$copy8, 10, 8]]);
});

// ─── 15, 16: invalid memberships and reused ids ─────────────────────────────────────────────────────────────────

it('15. an externally orphaned membership is never removed and keeps its family (D13)', function () {
    [$primary, $copy8, $copy9] = kflCreate($this);
    $family = (int) kflMain()->table('khotab_material_families')->value('id');
    kflMain()->table('nuke_islamic_khotab')->where('id', $copy8)->delete();   // outside Laravel: no family write

    kflDelete($this, $primary);
    kflDelete($this, $copy9);

    expect(kflMembers($family))->toBe([[1, $copy8]])                                           // the orphan row stays
        ->and(kflMain()->table('khotab_material_families')->where('id', $family)->exists())->toBeTrue()
        ->and(kflAudit('del_family'))->toBe([])
        ->and(KhotabMaterialFamily::query()->findOrFail($family)->verifiedMembers())->toHaveCount(0);
});

it('15. deleting a material whose id is held by an old, invalid membership leaves that row untouched', function () {
    [$primary, $copy8] = kflCreate($this, [8]);
    kflMain()->table('nuke_islamic_khotab')->where('id', $copy8)->delete();                  // external delete
    kflMain()->table('nuke_islamic_khotab')->insert(['id' => $copy8, 'author' => 10, 'title' => 'معرّف مُعاد', 'vedio' => 1, 'link' => KFL_LINK.'?z', 'channel_id' => 0, 'time' => 5]);
    $families = kflFamilyState();

    kflDelete($this, $copy8);

    expect(kflFamilyState())->toBe($families)
        ->and(kflAudit('del_item')[0])->not->toHaveKey('family_id')
        ->and(kflMain()->table('nuke_islamic_khotab')->where('id', $copy8)->exists())->toBeFalse();
});

it('16. a new material receiving an id held by an invalid membership fails the whole creation safely (D28)', function () {
    // the id the next copy will receive, held by a stale membership of an old family (as after a MySQL 5.7 restart)
    $seed = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'x', 'vedio' => 1, 'link' => 'https://archive.org/download/kfl/seed.mp4', 'channel_id' => 0]);
    kflMain()->table('nuke_islamic_khotab')->where('id', $seed)->delete();
    $old = KhotabMaterialFamily::factory()->create(['primary_khotab_id' => 1]);
    KhotabMaterialFamilyMember::factory()->create(['family_id' => $old->id, 'khotab_id' => $seed + 2, 'position' => 1, 'material_time' => 1]);
    $before = kflState();

    $this->withSession(H::session($this->boss))->post(kflStore($this, 'author'), kflForm(['additional_authors' => [8]]))
        ->assertSessionHasErrors(['additional_authors']);

    $error = session('errors')->first('additional_authors');
    expect($error)->toContain('#'.($seed + 2))->toContain('لم يُحفظ أي شيء')
        ->and(kflState())->toBe($before);                                                      // nothing saved, old row untouched
});

// ─── 20: discovery; L5 lock order ───────────────────────────────────────────────────────────────────────────────

it('20. every valid member discovers the same family; other families and historical materials stay apart', function () {
    $a = kflCreate($this, [8, 9]);
    $b = kflCreate($this, [10], 'author', KFL_LINK.'?b');
    $historical = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'قديمة', 'vedio' => 1, 'link' => KFL_LINK.'?h', 'channel_id' => 0, 'time' => 1]);

    $familyOf = fn (int $id) => KhotabMaterialFamilyMember::forMaterial(KhotabItem::query()->findOrFail($id))?->family_id;
    expect(array_unique(array_map($familyOf, $a)))->toHaveCount(1)
        ->and(array_unique(array_map($familyOf, $b)))->toHaveCount(1)
        ->and($familyOf($a[0]))->not->toBe($familyOf($b[0]))
        ->and($familyOf($historical))->toBeNull();
});

it('takes the family level last in the canonical order, by point locks', function () {
    kflMain()->transaction(function () {
        $locks = KhotabLockProtocol::begin();
        $locks->items([1]);
        $locks->authors([7]);
        expect($locks->familyMembers([]))->toBe([[], []]);
    });

    kflMain()->transaction(function () {
        $locks = KhotabLockProtocol::begin();
        $locks->familyMembers([]);
        expect(fn () => $locks->authors([7]))->toThrow(LogicException::class, 'authors cannot be locked after families');
    });
});
