<?php

namespace App\Domain\Admin\Models;

use Database\Factories\KhotabMaterialFamilyFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Khotab Material Family (design §3) — the persistent relationship between materials created together by
 * Multi-Author creation. Each member stays an independent material: nothing here synchronises, cascades or
 * deletes anything (I-1, I-2). On `main`, next to the materials, so family writes can share their transaction.
 *
 * Read with care: {@see members()} returns the stored member rows **as they are**, including rows whose material
 * was deleted outside Laravel or whose id now belongs to an unrelated material. Every reader that displays,
 * targets or deletes members must use {@see verifiedMembers()} (or `KhotabMaterialFamilyMember::verified()`),
 * which applies the identity guard of §3.3 (D13: invalid memberships are ignored safely, never repaired).
 *
 * A family whose only valid member is one material is a normal, kept family (D2): it reads as a one-member
 * collection and offers no other member. An empty family (no member rows) is removed by the write paths of later
 * phases, never by a reader.
 *
 * `$timestamps = false` with an integer unix `created_at`, as `admin_audit_log`. Phase 2 provides the schema and
 * the read side only; no production code path creates families yet.
 *
 * @property int $id
 * @property int $primary_khotab_id
 * @property int $created_by_admin_id
 * @property int $created_at
 * @property-read Collection<int, KhotabMaterialFamilyMember> $members
 */
class KhotabMaterialFamily extends Model
{
    /** @use HasFactory<KhotabMaterialFamilyFactory> */
    use HasFactory;

    protected $connection = 'main';

    protected $table = 'khotab_material_families';

    public $timestamps = false;

    protected $fillable = [
        'primary_khotab_id',
        'created_by_admin_id',
        'created_at',
    ];

    protected $casts = [
        'id' => 'integer',
        'primary_khotab_id' => 'integer',
        'created_by_admin_id' => 'integer',
        'created_at' => 'integer',
    ];

    /**
     * Every stored member row, in position order — unverified (see the class docblock).
     *
     * @return HasMany<KhotabMaterialFamilyMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(KhotabMaterialFamilyMember::class, 'family_id')->orderBy('position');
    }

    /**
     * The stored position-0 row — unverified; `primary_khotab_id` is informational only.
     *
     * @return HasOne<KhotabMaterialFamilyMember, $this>
     */
    public function primaryMember(): HasOne
    {
        return $this->hasOne(KhotabMaterialFamilyMember::class, 'family_id')->where('position', 0);
    }

    /** @return BelongsTo<AdminUser, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    /**
     * The members whose material still exists with its creation identity (§3.3), in position order, each with its
     * current material loaded. Members failing the guard (deleted outside Laravel, id reused) are left out.
     *
     * @return Collection<int, KhotabMaterialFamilyMember>
     */
    public function verifiedMembers(): Collection
    {
        return KhotabMaterialFamilyMember::query()
            ->verified()
            ->where('family_id', $this->getKey())
            ->orderBy('position')
            ->with('material')
            ->get();
    }

    protected static function newFactory(): KhotabMaterialFamilyFactory
    {
        return KhotabMaterialFamilyFactory::new();
    }
}
