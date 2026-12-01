<?php

/*
 * Khotab Material Family — Phase 2 models, relationships, membership integrity and the identity guard
 * (design §3.1–3.5, D1, D2, D13). In-memory SQLite `main` built from the MainSchema fixtures; the same guarantees
 * are re-checked on MySQL 5.7 and MariaDB 10.11 in disposable databases (design §21).
 */

use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Models\KhotabMaterialFamily;
use App\Domain\Admin\Models\KhotabMaterialFamilyMember;
use App\Domain\Content\Models\KhotabItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Fixtures\MainSchema;
use Tests\Support\InMemoryConnection;

beforeEach(function () {
    InMemoryConnection::setup('main', [
        'nuke_authors' => MainSchema::nukeAuthors(),
        'nuke_islamic_khotab' => MainSchema::nukeIslamicKhotab(),
        'khotab_material_families' => MainSchema::khotabMaterialFamilies(),
        'khotab_material_family_members' => MainSchema::khotabMaterialFamilyMembers(),
    ]);
});

function kmfItem(int $id, int $author, ?int $time = 1_764_300_000): KhotabItem
{
    DB::connection('main')->table('nuke_islamic_khotab')->insert(['id' => $id, 'title' => "m{$id}", 'author' => $author, 'time' => $time]);

    return KhotabItem::query()->findOrFail($id);
}

/** A family as Multi-Author creation builds it: primary 101 (author 7), copies 102 (8) and 103 (9). */
function kmfFamily(): KhotabMaterialFamily
{
    return KhotabMaterialFamily::factory()->forMaterials(kmfItem(101, 7), kmfItem(102, 8), kmfItem(103, 9))->create();
}

/** Remove a material the way OLD or direct SQL would: no Laravel code, no family write. */
function kmfExternalDelete(int $id): void
{
    DB::connection('main')->table('nuke_islamic_khotab')->where('id', $id)->delete();
}

// ================================================================ relationships and fixtures

it('builds a family like creation does: contiguous positions, the materials\' own time and author', function () {
    $family = kmfFamily();

    expect($family->primary_khotab_id)->toBe(101)
        ->and($family->members->map(fn ($m) => [$m->position, $m->khotab_id, $m->material_time, $m->author_id_at_creation])->all())
        ->toBe([[0, 101, 1_764_300_000, 7], [1, 102, 1_764_300_000, 8], [2, 103, 1_764_300_000, 9]]);
});

it('relates family → members (position order) → family and material, primary member and creating admin', function () {
    $admin = AdminUser::query()->create(['aid' => 'kmf-admin', 'name' => 'kmf', 'pwd' => 'x', 'email' => 'kmf@example.test']);
    kmfItem(101, 7);
    kmfItem(102, 8);
    $family = KhotabMaterialFamily::factory()->create(['primary_khotab_id' => 101, 'created_by_admin_id' => $admin->id]);
    // rows inserted out of position order on purpose: the relation still reads in position order
    KhotabMaterialFamilyMember::factory()->create(['family_id' => $family->id, 'khotab_id' => 102, 'position' => 1]);
    KhotabMaterialFamilyMember::factory()->create(['family_id' => $family->id, 'khotab_id' => 101, 'position' => 0]);

    $member = KhotabMaterialFamilyMember::query()->where('khotab_id', 102)->firstOrFail();

    expect($family->members()->pluck('khotab_id')->all())->toBe([101, 102])
        ->and($member->family->is($family))->toBeTrue()
        ->and($member->material?->id)->toBe(102)
        ->and($family->primaryMember?->khotab_id)->toBe(101)
        ->and($family->createdBy?->is($admin))->toBeTrue()
        ->and($family->members->first()?->getConnectionName())->toBe('main');
});

// ================================================================ membership integrity

it('enforces unique membership: a material can never be in two families', function () {
    kmfFamily();
    $other = KhotabMaterialFamily::factory()->create();

    expect(fn () => KhotabMaterialFamilyMember::factory()->create(['family_id' => $other->id, 'khotab_id' => 102, 'position' => 0]))
        ->toThrow(UniqueConstraintViolationException::class);
    expect(KhotabMaterialFamilyMember::query()->where('khotab_id', 102)->pluck('family_id')->all())->toBe([1]);
});

it('enforces one member per position within a family, and allows the same position in another family', function () {
    $family = kmfFamily();

    expect(fn () => KhotabMaterialFamilyMember::factory()->create(['family_id' => $family->id, 'khotab_id' => 999, 'position' => 1]))
        ->toThrow(UniqueConstraintViolationException::class);

    $other = KhotabMaterialFamily::factory()->create();
    KhotabMaterialFamilyMember::factory()->create(['family_id' => $other->id, 'khotab_id' => 999, 'position' => 1]);
    expect(KhotabMaterialFamilyMember::query()->count())->toBe(4);
});

// ================================================================ identity verification (§3.3)

it('verifies every member whose material still has its creation identity', function () {
    $family = kmfFamily();

    $verified = $family->verifiedMembers();

    expect($verified->pluck('khotab_id')->all())->toBe([101, 102, 103])
        ->and($verified->map(fn ($m) => $m->relationLoaded('material') && $m->verifiedMaterial()?->id === $m->khotab_id)->unique()->all())->toBe([true])
        ->and(KhotabMaterialFamilyMember::forMaterial(KhotabItem::query()->findOrFail(102))?->family_id)->toBe($family->id);
});

it('ignores a member whose material was deleted outside Laravel — and changes nothing (D13)', function () {
    $family = kmfFamily();
    kmfExternalDelete(102);

    $stale = KhotabMaterialFamilyMember::query()->where('khotab_id', 102)->firstOrFail();

    expect($family->verifiedMembers()->pluck('khotab_id')->all())->toBe([101, 103])
        ->and($stale->material)->toBeNull()
        ->and($stale->verifiedMaterial())->toBeNull()
        ->and($stale->matches(null))->toBeFalse()
        // the row is inert, not repaired or removed
        ->and($family->members()->count())->toBe(3)
        ->and(KhotabMaterialFamily::query()->count())->toBe(1);
});

it('treats a reused id with a different time as an unrelated material, not a member', function () {
    $family = kmfFamily();
    kmfExternalDelete(102);
    $reused = kmfItem(102, 44, 1_764_399_999);   // MySQL 5.7 can hand out the same id again after a restart

    $stale = KhotabMaterialFamilyMember::query()->where('khotab_id', 102)->firstOrFail();

    expect(KhotabMaterialFamilyMember::forMaterial($reused))->toBeNull()
        ->and($family->verifiedMembers()->pluck('khotab_id')->all())->toBe([101, 103])
        ->and($stale->matches($reused))->toBeFalse()
        ->and($stale->verifiedMaterial())->toBeNull()
        // documented: the raw relation is unverified and returns the unrelated material
        ->and($stale->material?->author)->toBe(44)
        ->and(KhotabMaterialFamilyMember::query()->where('khotab_id', 102)->value('material_time'))->toBe(1_764_300_000);
});

it('documented limitation: a reused id created in the SAME second as the original is indistinguishable', function () {
    $family = kmfFamily();
    kmfExternalDelete(102);
    $reused = kmfItem(102, 44, 1_764_300_000);

    expect(KhotabMaterialFamilyMember::forMaterial($reused)?->family_id)->toBe($family->id)
        ->and($family->verifiedMembers()->pluck('khotab_id')->all())->toBe([101, 102, 103]);
});

it('never verifies a material whose time is NULL, or an id that does not match', function () {
    $family = kmfFamily();
    DB::connection('main')->table('nuke_islamic_khotab')->where('id', 103)->update(['time' => null]);
    $member = KhotabMaterialFamilyMember::query()->where('khotab_id', 103)->firstOrFail();

    expect($family->verifiedMembers()->pluck('khotab_id')->all())->toBe([101, 102])
        ->and($member->matches(KhotabItem::query()->findOrFail(103)))->toBeFalse()
        ->and($member->matches(KhotabItem::query()->findOrFail(101)))->toBeFalse()
        ->and($member->matches(new KhotabItem))->toBeFalse();
});

it('verifies against the instance it is given, so a stale in-memory material is re-checked by the caller', function () {
    kmfFamily();
    $loaded = KhotabItem::query()->findOrFail(101);
    DB::connection('main')->table('nuke_islamic_khotab')->where('id', 101)->update(['time' => 5]);

    expect(KhotabMaterialFamilyMember::forMaterial($loaded))->not->toBeNull()
        ->and(KhotabMaterialFamilyMember::forMaterial($loaded->fresh()))->toBeNull()
        ->and(KhotabMaterialFamilyMember::query()->verified()->pluck('khotab_id')->all())->toBe([102, 103]);
});

it('the verified scope composes with other constraints', function () {
    $family = kmfFamily();
    KhotabMaterialFamily::factory()->forMaterials(kmfItem(201, 7), kmfItem(202, 8))->create();
    kmfExternalDelete(201);

    expect(KhotabMaterialFamilyMember::query()->verified()->where('family_id', $family->id)->orderBy('position')->pluck('khotab_id')->all())->toBe([101, 102, 103])
        ->and(KhotabMaterialFamilyMember::query()->verified()->where('position', 0)->pluck('khotab_id')->all())->toBe([101])
        ->and(KhotabMaterialFamilyMember::query()->verified()->count())->toBe(4);
});

// ================================================================ historical materials, singletons, no cascade

it('a material without a membership row — every historical material — has no family', function () {
    kmfFamily();
    $historical = kmfItem(55, 7);

    expect(KhotabMaterialFamilyMember::forMaterial($historical))->toBeNull()
        ->and(KhotabMaterialFamilyMember::query()->where('khotab_id', 55)->exists())->toBeFalse();
});

it('a family with one remaining valid member is a normal singleton family (D2)', function () {
    $family = kmfFamily();
    kmfExternalDelete(101);
    kmfExternalDelete(103);

    $single = $family->verifiedMembers();

    expect($single->pluck('khotab_id')->all())->toBe([102])
        ->and($single->first()?->position)->toBe(1)
        ->and(KhotabMaterialFamilyMember::forMaterial(KhotabItem::query()->findOrFail(102))?->family->is($family))->toBeTrue()
        ->and(KhotabMaterialFamily::query()->whereKey($family->id)->exists())->toBeTrue();
});

it('a family whose members are all invalid reads as empty and is not removed by a reader', function () {
    $family = kmfFamily();
    foreach ([101, 102, 103] as $id) {
        kmfExternalDelete($id);
    }

    expect($family->verifiedMembers())->toHaveCount(0)
        ->and($family->members()->count())->toBe(3)
        ->and(KhotabMaterialFamily::query()->count())->toBe(1);
});

it('has no cascade in either direction: deleting a material or a family row deletes nothing else', function () {
    $family = kmfFamily();

    KhotabItem::query()->findOrFail(102)->delete();
    expect(KhotabMaterialFamilyMember::query()->count())->toBe(3)
        ->and(KhotabItem::query()->pluck('id')->all())->toBe([101, 103]);

    $family->delete();
    expect(KhotabItem::query()->pluck('id')->all())->toBe([101, 103])
        ->and(KhotabMaterialFamilyMember::query()->count())->toBe(3);
});

it('loading or serialising a material is unchanged by the family tables', function () {
    kmfFamily();
    $item = KhotabItem::query()->findOrFail(101);

    $row = (array) DB::connection('main')->table('nuke_islamic_khotab')->where('id', 101)->first();

    expect(array_keys($item->toArray()))->toBe(array_keys($row))
        ->and($item->getRelations())->toBe([]);
});
