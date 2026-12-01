<?php

namespace Database\Factories;

use App\Domain\Admin\Models\KhotabMaterialFamily;
use App\Domain\Admin\Models\KhotabMaterialFamilyMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test fixtures for Khotab Material Family memberships (Phase 2). Not used by any production code path.
 * Prefer `KhotabMaterialFamily::factory()->forMaterials(...)`, which derives every value from real materials;
 * this factory alone writes a membership row without checking that its material exists (deliberately: the
 * identity-guard tests need such rows).
 *
 * @extends Factory<KhotabMaterialFamilyMember>
 */
class KhotabMaterialFamilyMemberFactory extends Factory
{
    protected $model = KhotabMaterialFamilyMember::class;

    public function definition(): array
    {
        return [
            'family_id' => KhotabMaterialFamily::factory(),
            'khotab_id' => $this->faker->unique()->numberBetween(1, 4_000_000_000),
            'position' => 0,
            'material_time' => 1_764_300_000,
            'author_id_at_creation' => 1,
            'created_at' => 1_764_300_000,
        ];
    }
}
