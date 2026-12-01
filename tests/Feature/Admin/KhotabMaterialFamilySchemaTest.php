<?php

/*
 * Khotab Material Family — Phase 2 migration (design §3.1, §15).
 *
 * The migration is skipped under unit tests (it targets the real `main` database), so these tests run its up()/down()
 * with the environment temporarily set to `local`, against an in-memory SQLite `main`. The same scenarios run on
 * MySQL 5.7 and MariaDB 10.11 in disposable databases (design §21).
 */

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Fixtures\MainSchema;
use Tests\Support\InMemoryConnection;

const KMF_MIGRATION = '2026_11_28_100000_create_khotab_material_family_tables.php';
const KMF_TABLES = ['khotab_material_families', 'khotab_material_family_members'];

function kmfMigration(): object
{
    return require database_path('migrations/'.KMF_MIGRATION);
}

/** Run the migration's up() or down() outside the unit-test short-circuit, then restore the environment. */
function kmfAsNonTest(object $migration, string $method): void
{
    $env = app()['env'];
    app()['env'] = 'local';
    try {
        $migration->{$method}();
    } finally {
        app()['env'] = $env;
    }
}

/** Columns (name, type, nullability, default, auto-increment) and indexes of one table on `main`. */
function kmfShape(string $table): array
{
    $schema = Schema::connection('main');
    $columns = collect($schema->getColumns($table))
        ->map(fn ($c) => [$c['name'], $c['type_name'], $c['nullable'], $c['default'], $c['auto_increment']])
        ->sortBy(0)->values()->all();
    $indexes = collect($schema->getIndexes($table))
        ->map(fn ($i) => [$i['name'], $i['columns'], $i['unique'], $i['primary']])
        ->sortBy(0)->values()->all();

    return ['columns' => $columns, 'indexes' => $indexes];
}

function kmfFixtures(): array
{
    return [
        'khotab_material_families' => MainSchema::khotabMaterialFamilies(),
        'khotab_material_family_members' => MainSchema::khotabMaterialFamilyMembers(),
    ];
}

function kmfHasTables(): array
{
    return array_map(fn ($t) => Schema::connection('main')->hasTable($t), KMF_TABLES);
}

it('creates exactly the two approved tables, with the columns and indexes of the fixtures', function () {
    InMemoryConnection::setup('main', []);
    kmfAsNonTest(kmfMigration(), 'up');
    $migrated = array_map('kmfShape', KMF_TABLES);

    InMemoryConnection::setup('main', kmfFixtures());
    $fixture = array_map('kmfShape', KMF_TABLES);

    expect($migrated)->toBe($fixture)
        ->and(collect($migrated[0]['columns'])->pluck(0)->all())->toBe(['created_at', 'created_by_admin_id', 'id', 'primary_khotab_id'])
        ->and(collect($migrated[1]['columns'])->pluck(0)->all())->toBe(['author_id_at_creation', 'created_at', 'family_id', 'id', 'khotab_id', 'material_time', 'position'])
        ->and(collect($migrated[1]['indexes'])->firstWhere(0, 'uq_kmfm_khotab'))->toBe(['uq_kmfm_khotab', ['khotab_id'], true, false])
        ->and(collect($migrated[1]['indexes'])->firstWhere(0, 'uq_kmfm_family_position'))->toBe(['uq_kmfm_family_position', ['family_id', 'position'], true, false])
        ->and(collect($migrated[0]['indexes'])->firstWhere(0, 'idx_kmf_primary'))->toBe(['idx_kmf_primary', ['primary_khotab_id'], false, false])
        // every column NOT NULL, no defaults (the writers of later phases must supply every value)
        ->and(collect([...$migrated[0]['columns'], ...$migrated[1]['columns']])->filter(fn ($c) => $c[2] || $c[3] !== null)->all())->toBe([]);
});

it('issues no statement against any other table, and declares no foreign key', function () {
    InMemoryConnection::setup('main', ['nuke_islamic_khotab' => MainSchema::nukeIslamicKhotab()]);
    $statements = [];
    DB::listen(function (QueryExecuted $q) use (&$statements) {
        $statements[] = strtolower($q->sql);
    });

    kmfAsNonTest(kmfMigration(), 'up');

    $writes = array_values(array_filter($statements, fn ($s) => preg_match('/^(create|alter|drop|insert|update|delete)/', $s)));
    expect($writes)->not->toBeEmpty();
    foreach ($writes as $sql) {
        expect($sql)->toMatch('/"?khotab_material_famil(y_members|ies)"?/')->not->toContain('nuke_')->not->toContain('foreign key');
    }
    expect(Schema::connection('main')->getForeignKeys('khotab_material_family_members'))->toBe([])
        ->and(Schema::connection('main')->getForeignKeys('khotab_material_families'))->toBe([]);

    $source = '';   // executable code only: comments and docblocks stripped
    foreach (token_get_all((string) file_get_contents(database_path('migrations/'.KMF_MIGRATION))) as $token) {
        $source .= is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : (is_array($token) ? $token[1] : $token);
    }
    expect($source)->toContain("private const CONNECTION = 'main';")
        ->toContain("\$table->charset = 'utf8mb4';")
        ->toContain("\$table->collation = 'utf8mb4_unicode_ci';")
        ->toContain("\$table->engine = 'InnoDB';")
        ->not->toMatch('/->foreign\(|->constrained\(|cascade/i');
});

it('under unit tests, up() and down() do nothing (they must never touch the real main database)', function () {
    InMemoryConnection::setup('main', []);
    kmfMigration()->up();
    expect(kmfHasTables())->toBe([false, false]);

    InMemoryConnection::setup('main', kmfFixtures());
    kmfMigration()->down();
    expect(kmfHasTables())->toBe([true, true]);
});

it('down() refuses while EITHER table holds rows and then drops neither (no partial schema, no data loss)', function (array $rows) {
    InMemoryConnection::setup('main', kmfFixtures());
    $main = DB::connection('main');
    if (in_array('families', $rows, true)) {
        $main->table('khotab_material_families')->insert(['id' => 5, 'primary_khotab_id' => 10, 'created_by_admin_id' => 1, 'created_at' => 1]);
    }
    if (in_array('members', $rows, true)) {
        $main->table('khotab_material_family_members')->insert(['family_id' => 5, 'khotab_id' => 10, 'position' => 0, 'material_time' => 1, 'author_id_at_creation' => 1, 'created_at' => 1]);
    }

    expect(fn () => kmfAsNonTest(kmfMigration(), 'down'))->toThrow(RuntimeException::class, 'Refusing to drop')
        ->and(kmfHasTables())->toBe([true, true])
        ->and($main->table('khotab_material_families')->count())->toBe(in_array('families', $rows, true) ? 1 : 0)
        ->and($main->table('khotab_material_family_members')->count())->toBe(in_array('members', $rows, true) ? 1 : 0);
})->with([
    'family rows only' => [['families']],
    'member rows only (orphan members)' => [['members']],
    'both' => [['families', 'members']],
]);

it('down() drops two empty tables, and is a no-op when they are already gone', function () {
    InMemoryConnection::setup('main', kmfFixtures());

    kmfAsNonTest(kmfMigration(), 'down');
    expect(kmfHasTables())->toBe([false, false]);

    kmfAsNonTest(kmfMigration(), 'down');
    expect(kmfHasTables())->toBe([false, false]);
});

it('up() → down() → up() round-trips on an empty database', function () {
    InMemoryConnection::setup('main', []);
    kmfAsNonTest(kmfMigration(), 'up');
    kmfAsNonTest(kmfMigration(), 'down');
    kmfAsNonTest(kmfMigration(), 'up');

    expect(kmfHasTables())->toBe([true, true]);
});

it('a failed second CREATE leaves no half-created schema, and never touches the pre-existing table', function () {
    // A hand-created members table (any shape) makes the second CREATE fail.
    InMemoryConnection::setup('main', ['khotab_material_family_members' => fn ($t) => $t->increments('id')]);
    DB::connection('main')->table('khotab_material_family_members')->insert(['id' => 7]);

    expect(fn () => kmfAsNonTest(kmfMigration(), 'up'))->toThrow(QueryException::class)
        ->and(kmfHasTables())->toBe([false, true])
        ->and(DB::connection('main')->table('khotab_material_family_members')->pluck('id')->all())->toBe([7]);

    // After the conflict is removed, a retry succeeds.
    Schema::connection('main')->drop('khotab_material_family_members');
    kmfAsNonTest(kmfMigration(), 'up');
    expect(kmfHasTables())->toBe([true, true]);
});

it('a pre-existing families table fails the migration loudly and is kept as it is', function () {
    InMemoryConnection::setup('main', ['khotab_material_families' => fn ($t) => $t->increments('id')]);
    DB::connection('main')->table('khotab_material_families')->insert(['id' => 3]);

    expect(fn () => kmfAsNonTest(kmfMigration(), 'up'))->toThrow(QueryException::class)
        ->and(kmfHasTables())->toBe([true, false])
        ->and(DB::connection('main')->table('khotab_material_families')->pluck('id')->all())->toBe([3]);
});
