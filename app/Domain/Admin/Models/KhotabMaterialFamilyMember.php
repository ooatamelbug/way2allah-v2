<?php

namespace App\Domain\Admin\Models;

use App\Domain\Content\Models\KhotabItem;
use Database\Factories\KhotabMaterialFamilyMemberFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One material's membership of a Khotab Material Family (design §3.1–3.3).
 *
 * **Integrity.** `UNIQUE(khotab_id)` — a material belongs to at most one family; `UNIQUE(family_id, position)` —
 * one member per position. No foreign keys and no cascade: deleting a material, inside or outside Laravel, never
 * deletes another material or mirror through this table.
 *
 * **Identity guard (§3.3).** A membership is valid only while its material exists with the same `id` **and** the
 * same `time` it had at creation (`material_time`). This is a defence-in-depth check, not a definitive identity
 * guarantee: it cannot detect a direct-SQL change of `time`, nor a reused id whose new material was created in the
 * same second as the original. It is used only to *ignore* a membership (D13), never to grant or repair one.
 * {@see material()} is the raw id relation and must not be used on its own to treat a material as a member: use
 * {@see scopeVerified()}, {@see verifiedMaterial()}, {@see matches()} or {@see forMaterial()}.
 *
 * `author_id_at_creation` is history only; every display uses the material's current author. Rows are written once
 * at creation and never updated.
 *
 * @property int $id
 * @property int $family_id
 * @property int $khotab_id
 * @property int $position
 * @property int $material_time
 * @property int $author_id_at_creation
 * @property int $created_at
 * @property-read KhotabMaterialFamily $family
 * @property-read KhotabItem|null $material
 */
class KhotabMaterialFamilyMember extends Model
{
    /** @use HasFactory<KhotabMaterialFamilyMemberFactory> */
    use HasFactory;

    protected $connection = 'main';

    protected $table = 'khotab_material_family_members';

    public $timestamps = false;

    protected $fillable = [
        'family_id',
        'khotab_id',
        'position',
        'material_time',
        'author_id_at_creation',
        'created_at',
    ];

    protected $casts = [
        'id' => 'integer',
        'family_id' => 'integer',
        'khotab_id' => 'integer',
        'position' => 'integer',
        'material_time' => 'integer',
        'author_id_at_creation' => 'integer',
        'created_at' => 'integer',
    ];

    /** @return BelongsTo<KhotabMaterialFamily, $this> */
    public function family(): BelongsTo
    {
        return $this->belongsTo(KhotabMaterialFamily::class, 'family_id');
    }

    /**
     * The material currently holding `khotab_id` — **unverified** (see the class docblock).
     *
     * @return BelongsTo<KhotabItem, $this>
     */
    public function material(): BelongsTo
    {
        return $this->belongsTo(KhotabItem::class, 'khotab_id');
    }

    /**
     * Only memberships whose material exists with its creation identity: `id = khotab_id AND time = material_time`.
     * A correlated `EXISTS` on the material's primary key, so it composes with any other constraint.
     *
     * @param  Builder<KhotabMaterialFamilyMember>  $query
     * @return Builder<KhotabMaterialFamilyMember>
     */
    public function scopeVerified(Builder $query): Builder
    {
        $members = $this->getTable();
        $materials = (new KhotabItem)->getTable();

        return $query->whereExists(function ($sub) use ($members, $materials) {
            $sub->selectRaw('1')
                ->from($materials)
                ->whereColumn("{$materials}.id", "{$members}.khotab_id")
                ->whereColumn("{$materials}.time", "{$members}.material_time");
        });
    }

    /** True only if `$item` is this membership's material with its creation identity. */
    public function matches(?KhotabItem $item): bool
    {
        return $item !== null
            && $item->getKey() !== null
            && (int) $item->getKey() === $this->khotab_id
            && $item->time !== null
            && (int) $item->time === $this->material_time;
    }

    /** The current material if it still passes the identity guard; null if it is missing or no longer the same. */
    public function verifiedMaterial(): ?KhotabItem
    {
        $item = $this->material;

        return $this->matches($item) ? $item : null;
    }

    /**
     * The valid membership of `$item`, or null: no row (every historical material), or a row left for an earlier
     * material that had the same id (identity mismatch — ignored, not repaired).
     */
    public static function forMaterial(KhotabItem $item): ?self
    {
        $member = static::query()->where('khotab_id', $item->getKey())->first();

        return $member !== null && $member->matches($item) ? $member : null;
    }

    protected static function newFactory(): KhotabMaterialFamilyMemberFactory
    {
        return KhotabMaterialFamilyMemberFactory::new();
    }
}
