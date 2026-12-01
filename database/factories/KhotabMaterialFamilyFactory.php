<?php

namespace Database\Factories;

use App\Domain\Admin\Models\KhotabMaterialFamily;
use App\Domain\Admin\Models\KhotabMaterialFamilyMember;
use App\Domain\Content\Models\KhotabItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test fixtures for Khotab Material Families (Phase 2). Not used by any production code path.
 *
 * `forMaterials(...)` builds a family exactly as Multi-Author creation will (design §3.2, §3.4): the first material
 * is the primary at position 0, the others follow at 1..n, and each member records its material's own `time` and
 * current author. The materials themselves must already exist; this factory never writes `nuke_islamic_khotab`.
 *
 * @extends Factory<KhotabMaterialFamily>
 */
class KhotabMaterialFamilyFactory extends Factory
{
    protected $model = KhotabMaterialFamily::class;

    public function definition(): array
    {
        return [
            'primary_khotab_id' => $this->faker->unique()->numberBetween(1, 4_000_000_000),
            'created_by_admin_id' => 1,
            'created_at' => 1_764_300_000,
        ];
    }

    public function forMaterials(KhotabItem ...$items): static
    {
        return $this->state(fn () => ['primary_khotab_id' => (int) $items[0]->getKey()])
            ->afterCreating(function (KhotabMaterialFamily $family) use ($items) {
                foreach (array_values($items) as $position => $item) {
                    KhotabMaterialFamilyMember::factory()->create([
                        'family_id' => $family->id,
                        'khotab_id' => (int) $item->getKey(),
                        'position' => $position,
                        'material_time' => (int) $item->time,
                        'author_id_at_creation' => (int) $item->author,
                        'created_at' => $family->created_at,
                    ]);
                }
            });
    }
}
