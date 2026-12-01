<?php

use App\Support\Database\NonEmptyTableGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Khotab Material Family — Phase 2 (design `docs/reports/khotab-material-family-design.md` §3, §15; D1–D25).
 *
 * Two new, empty tables on `main`, next to the materials they describe, so that a later family write can join the
 * same transaction as the material and audit writes. Nothing else: no legacy table is altered, no row of any
 * existing table is read or written, and there is no backfill (I-5). Existing materials simply have no family.
 *
 * - **No foreign keys** (project rule for the shared legacy schema), and therefore no cascade of any kind between
 *   materials (I-1). Integrity comes from the two unique keys and from the identity guard below.
 * - **`material_time`** is the material's `nuke_islamic_khotab.time` at creation. A membership is valid only while
 *   `nuke_islamic_khotab.id = khotab_id AND time = material_time` (§3.3): a row left behind by a deletion outside
 *   Laravel, whose id was later reused by an unrelated material, is inert. It is used only to *ignore* a membership,
 *   never to grant one.
 * - Integer unix `created_at`, as `admin_audit_log`. Charset and collation explicit (the production schema default
 *   is `latin1`).
 *
 * **Skipped under `runningUnitTests()`**, exactly like `create_admin_audit_log`: `main` resolves to a real MySQL
 * database during tests, and creating a table there is not idempotent. Tests build the tables from
 * `MainSchema::khotabMaterialFamilies()` / `khotabMaterialFamilyMembers()`; `KhotabMaterialFamilySchemaTest`
 * keeps fixture and migration in exact column *and* index agreement.
 *
 * **`up()` leaves no half-created schema.** MySQL/MariaDB DDL is not transactional: if the second `CREATE` fails,
 * the first table already exists and the migration is not recorded, so every retry would fail on it. The table
 * this method created a moment earlier is therefore removed again (after proving it is still empty) and the
 * original error is re-thrown. A *pre-existing* table of either name still fails the migration loudly and is never
 * touched.
 *
 * **`down()` never removes data and never leaves a partial schema while either table holds rows.** Both tables are
 * checked by `NonEmptyTableGuard` *before either is dropped*; a populated table makes the rollback fail with a
 * clear message, nothing is dropped, and the migration stays recorded. Only two empty (or missing) tables are
 * dropped, for a failed fresh deployment. The normal release rollback is code-only and keeps both tables and
 * their data (§15); dropping populated family tables requires separate owner approval and a manual export first.
 */
return new class extends Migration
{
    private const CONNECTION = 'main';

    private const FAMILIES = 'khotab_material_families';

    private const MEMBERS = 'khotab_material_family_members';

    public function up(): void
    {
        // See the class docblock: `main` points at a real MySQL database during tests.
        if (app()->runningUnitTests()) {
            return;
        }

        $schema = Schema::connection(self::CONNECTION);

        $schema->create(self::FAMILIES, function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
            $table->engine = 'InnoDB';

            $table->bigIncrements('id');
            // Informational: the material created first (position 0). Same width as nuke_islamic_khotab.id.
            $table->unsignedBigInteger('primary_khotab_id');
            // nuke_authors.id of the creating admin (same width as admin_audit_log.actor_admin_id).
            $table->unsignedInteger('created_by_admin_id');
            $table->unsignedInteger('created_at');

            $table->index('primary_khotab_id', 'idx_kmf_primary');
        });

        try {
            $schema->create(self::MEMBERS, function (Blueprint $table) {
                $table->charset = 'utf8mb4';
                $table->collation = 'utf8mb4_unicode_ci';
                $table->engine = 'InnoDB';

                $table->bigIncrements('id');
                $table->unsignedBigInteger('family_id');
                $table->unsignedBigInteger('khotab_id');
                // 0 = primary, 1..n = copies in creation order (ascending author id).
                $table->unsignedTinyInteger('position');
                // nuke_islamic_khotab.time at creation — the identity guard (§3.3).
                $table->unsignedInteger('material_time');
                // History only; every display uses the material's current author.
                $table->unsignedInteger('author_id_at_creation');
                $table->unsignedInteger('created_at');

                // Unique membership: a material belongs to at most one family.
                $table->unique('khotab_id', 'uq_kmfm_khotab');
                // One member per position; also serves `WHERE family_id = ?` (leftmost prefix).
                $table->unique(['family_id', 'position'], 'uq_kmfm_family_position');
            });
        } catch (Throwable $e) {
            // Remove the table created above, so a retry starts clean. It is empty unless something wrote to it in
            // the last moment — the guard checks that first, and then it is kept and both errors are reported.
            try {
                NonEmptyTableGuard::assertSafeToDrop(DB::connection(self::CONNECTION), self::FAMILIES);
            } catch (Throwable $guard) {
                throw new RuntimeException($guard->getMessage().' (while undoing a failed creation of `'.self::MEMBERS.'`)', 0, $e);
            }
            $schema->dropIfExists(self::FAMILIES);

            throw $e;
        }
    }

    public function down(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        $main = DB::connection(self::CONNECTION);

        // Both checks before any drop: a populated table of either name leaves BOTH tables in place.
        NonEmptyTableGuard::assertSafeToDrop($main, self::MEMBERS);
        NonEmptyTableGuard::assertSafeToDrop($main, self::FAMILIES);

        Schema::connection(self::CONNECTION)->dropIfExists(self::MEMBERS);
        Schema::connection(self::CONNECTION)->dropIfExists(self::FAMILIES);
    }
};
