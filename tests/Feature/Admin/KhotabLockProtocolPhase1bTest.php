<?php

/*
 * Material Family design — Phase 1B (D20, 2026-11-28): the container operations follow KhotabLockProtocol —
 * targets discovered outside the transaction, locked by primary key in the canonical order (materials → series →
 * groups → authors), the target set re-read after the locks, the round restarted when a material joined meanwhile.
 *
 * SQLite ignores FOR UPDATE: these tests prove the statement order, the transaction boundary, the restart and the
 * unchanged results. Real InnoDB behaviour is proven on disposable MySQL 5.7 / MariaDB 10.11.19 databases (report §19).
 */

use App\Domain\Admin\Actions\Khotab\DeleteKhotabGroupAction;
use App\Domain\Admin\Actions\Khotab\DetachKhotabSeriesAction;
use App\Domain\Admin\Actions\Khotab\ReArrangeKhotabItemsAction;
use App\Domain\Admin\Actions\Khotab\ReArrangeKhotabSeriesItemsAction;
use App\Domain\Admin\Actions\Khotab\RepairKhotabAuthorCountersAction;
use App\Domain\Content\Models\Author;
use App\Domain\Content\Models\KhotabGroup;
use App\Domain\Content\Models\Series;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Fixtures\MainSchema;
use Tests\Support\MirrorAdminHarness as H;

uses(RefreshDatabase::class);

beforeEach(function () {
    H::setUp();
    foreach ([
        'nuke_islamic_series' => MainSchema::nukeIslamicSeries(),
        'nuke_islamic_groups' => MainSchema::nukeIslamicGroups(),
    ] as $table => $schema) {
        if (! Schema::connection('main')->hasTable($table)) {
            Schema::connection('main')->create($table, $schema);
        }
    }
    $m = DB::connection('main');
    foreach ([7 => 'أ', 8 => 'ب'] as $id => $name) {
        $m->table('nuke_islamic_authors')->insert(['id' => $id, 'name' => $name, 'prename' => '', 'vedio' => 50, 'audio' => 50, 'hidden' => 0]);
    }
    $m->table('nuke_islamic_groups')->insert(['id' => 30, 'author_id' => 7, 'title' => 'g30', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 9]);
    $m->table('nuke_islamic_groups')->insert(['id' => 31, 'author_id' => 8, 'title' => 'g31', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 9]);
    $m->table('nuke_islamic_series')->insert(['id' => 40, 'author_id' => 7, 'group_id' => 30, 'title' => 's40', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 3, 'count' => 9, 'lastupdate' => 1]);
    $m->table('nuke_islamic_series')->insert(['id' => 41, 'author_id' => 8, 'group_id' => 31, 'title' => 's41', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 9, 'lastupdate' => 1]);
    // 101-103: series 40 / group 30 (author 7); 104-105: direct items of group 30; 201: series 41 / group 31 (author 8)
    foreach ([101 => [7, 40, 30], 102 => [7, 40, 30], 103 => [8, 40, 30], 104 => [7, 0, 30], 105 => [7, 0, 30], 201 => [8, 41, 31]] as $id => [$a, $s, $g]) {
        $m->table('nuke_islamic_khotab')->insert(['id' => $id, 'author' => $a, 'ser_id' => $s, 'group_id' => $g, 'title' => 'm'.$id, 'vedio' => 1, 'channel_id' => 0, 'weight' => 0]);
    }
    $this->actor = H::superAdmin();
});

/** Statements on `main` while $run executes (lower-cased, unquoted), with «begin» where each transaction starts. */
function lbStatements(Closure $run): array
{
    $sql = [];
    DB::connection('main')->listen(function ($q) use (&$sql) {
        $sql[] = strtolower(str_replace(['"', '`'], '', $q->sql));
    });
    Event::listen(TransactionBeginning::class, function ($e) use (&$sql) {
        if ($e->connectionName === 'main' && $e->connection->transactionLevel() === 1) {
            $sql[] = 'begin';
        }
    });
    $run();

    return $sql;
}

/** The protocol lock statements (`… where id in (…) order by id asc`) after the LAST «begin», by table. */
function lbLocks(array $sql): array
{
    $from = (int) array_key_last(array_filter($sql, fn ($s) => $s === 'begin'));
    $tables = [];
    foreach (array_slice($sql, $from) as $s) {
        if (preg_match('/^select .* from (nuke_islamic_\w+) where id in \([^)]*\) order by id asc/', $s, $m)) {
            $tables[] = $m[1];
        }
    }

    return array_values(array_unique($tables));
}

/** Inside the last transaction: no plain read of a content table before the last lock statement. */
function lbNoReadBeforeLastLock(array $sql): bool
{
    $from = (int) array_key_last(array_filter($sql, fn ($s) => $s === 'begin'));
    $tail = array_slice($sql, $from + 1);
    $lastLock = (int) array_key_last(array_filter($tail, fn ($s) => (bool) preg_match('/ where id in \([^)]*\) order by id asc$/', $s)));
    foreach (array_slice($tail, 0, $lastLock) as $s) {
        if (str_starts_with($s, 'select') && str_contains($s, ' from nuke_islamic_') && ! preg_match('/ where id in \([^)]*\) order by id asc$/', $s)) {
            return false;
        }
    }

    return true;
}

/** Inserts a material into group 30 right after the N-th discovery read of the group's materials. */
function lbJoinAfterDiscovery(array $rounds): void
{
    $seen = 0;
    DB::connection('main')->listen(function ($q) use (&$seen, $rounds) {
        if (str_contains(str_replace(['"', '`'], '', $q->sql), 'from nuke_islamic_khotab where group_id = ? order by id asc')
            && DB::connection('main')->transactionLevel() === 0) {
            $seen++;
            if (in_array($seen, $rounds, true)) {
                DB::connection('main')->table('nuke_islamic_khotab')->insert(['id' => 900 + $seen, 'author' => 7, 'ser_id' => 0, 'group_id' => 30, 'title' => 'late', 'vedio' => 1, 'channel_id' => 0]);
            }
        }
    });
}

// ─── group deletion ────────────────────────────────────────────────────────────────────────────────────────────

it('deletes a group: materials → series → group locked by id, verified after the locks, writes unchanged', function () {
    $group = KhotabGroup::findOrFail(30);
    $sql = lbStatements(fn () => app(DeleteKhotabGroupAction::class)->execute($this->actor, $group));

    $m = DB::connection('main');
    expect(lbLocks($sql))->toBe(['nuke_islamic_khotab', 'nuke_islamic_series', 'nuke_islamic_groups'])
        ->and(lbNoReadBeforeLastLock($sql))->toBeTrue()
        ->and(collect($sql)->filter(fn ($s) => str_starts_with($s, 'update nuke_islamic_khotab'))->every(fn ($s) => str_contains($s, 'where id in')))->toBeTrue()
        ->and($m->table('nuke_islamic_groups')->where('id', 30)->exists())->toBeFalse()
        ->and($m->table('nuke_islamic_khotab')->where('group_id', 30)->count())->toBe(0)
        ->and($m->table('nuke_islamic_khotab')->whereIn('id', [101, 102, 103, 104, 105])->pluck('ser_id')->map(fn ($v) => (int) $v)->all())->toBe([40, 40, 40, 0, 0])
        ->and((int) $m->table('nuke_islamic_series')->where('id', 40)->value('group_id'))->toBe(0)
        ->and((int) $m->table('nuke_islamic_khotab')->where('id', 201)->value('group_id'))->toBe(31);
    $audit = json_decode((string) $m->table('admin_audit_log')->where('action', 'del_group')->value('metadata'), true);
    expect($audit)->toBe(['author_id' => 7, 'vedio' => 1, 'items_detached' => [101, 102, 103, 104, 105], 'series_detached' => [40]]);
});

it('restarts the round when a material joins the group between discovery and locking (phantom), then covers it', function () {
    lbJoinAfterDiscovery([1]);
    app(DeleteKhotabGroupAction::class)->execute($this->actor, KhotabGroup::findOrFail(30));

    $m = DB::connection('main');
    expect($m->table('nuke_islamic_khotab')->where('group_id', 30)->count())->toBe(0)
        ->and(json_decode((string) $m->table('admin_audit_log')->where('action', 'del_group')->value('metadata'), true)['items_detached'])->toBe([101, 102, 103, 104, 105, 901])
        ->and($m->table('admin_audit_log')->where('action', 'del_group')->count())->toBe(1);
});

it('gives up after three changed rounds with a localized 409, writing nothing', function () {
    lbJoinAfterDiscovery([1, 2, 3]);
    try {
        app(DeleteKhotabGroupAction::class)->execute($this->actor, KhotabGroup::findOrFail(30));
        $this->fail('no refusal');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(409)->and($e->getMessage())->toContain('لم يُحفظ أي تغيير');
    }
    $m = DB::connection('main');
    expect($m->table('nuke_islamic_groups')->where('id', 30)->exists())->toBeTrue()
        ->and($m->table('nuke_islamic_khotab')->whereIn('id', [101, 104])->pluck('group_id')->map(fn ($v) => (int) $v)->all())->toBe([30, 30])
        ->and($m->table('admin_audit_log')->where('action', 'del_group')->count())->toBe(0);
});

it('refuses to run a set-based operation inside an open transaction on main', function () {
    DB::connection('main')->transaction(fn () => app(DeleteKhotabGroupAction::class)->execute($this->actor, KhotabGroup::findOrFail(30)));
})->throws(LogicException::class, 'must not run inside an open transaction');

// ─── series detachment ─────────────────────────────────────────────────────────────────────────────────────────

it('detaches a series: materials → series → its group, verified, writes and audit unchanged', function () {
    DB::connection('main')->table('nuke_islamic_khotab')->where('id', 102)->update(['group_id' => 0]);   // already outside
    $sql = lbStatements(fn () => expect(app(DetachKhotabSeriesAction::class)->execute($this->actor, Series::findOrFail(40)))->toBe(30));

    $m = DB::connection('main');
    expect(lbLocks($sql))->toBe(['nuke_islamic_khotab', 'nuke_islamic_series', 'nuke_islamic_groups'])
        ->and(lbNoReadBeforeLastLock($sql))->toBeTrue()
        ->and($m->table('nuke_islamic_khotab')->where('ser_id', 40)->pluck('group_id')->map(fn ($v) => (int) $v)->unique()->all())->toBe([0])
        ->and((int) $m->table('nuke_islamic_series')->where('id', 40)->value('group_id'))->toBe(0)
        ->and((int) $m->table('nuke_islamic_khotab')->where('id', 104)->value('group_id'))->toBe(30)
        ->and(json_decode((string) $m->table('admin_audit_log')->where('action', 'detach_series')->value('metadata'), true))
        ->toBe(['group_id_before' => 30, 'items_detached' => [101, 103]]);
});

// ─── re-arrange ────────────────────────────────────────────────────────────────────────────────────────────────

it('re-arranges a group: existing submitted materials locked before the group; weights, count and audit unchanged', function () {
    $submitted = ['105' => '2', '104' => '1', '999999' => '3', '201' => '4'];   // a missing id and another group's id
    $sql = lbStatements(fn () => expect(app(ReArrangeKhotabItemsAction::class)->execute($this->actor, KhotabGroup::findOrFail(30), $submitted))->toBe(2));

    $m = DB::connection('main');
    expect(lbLocks($sql))->toBe(['nuke_islamic_khotab', 'nuke_islamic_groups'])
        ->and(collect($sql)->first(fn ($s) => str_starts_with($s, 'select') && str_contains($s, 'for update') === false && str_contains($s, 'from nuke_islamic_khotab where id in')))
        ->not->toBeNull()
        ->and($m->table('nuke_islamic_khotab')->whereIn('id', [104, 105, 201])->orderBy('id')->pluck('weight')->map(fn ($v) => (int) $v)->all())->toBe([1, 2, 0])
        ->and(json_decode((string) $m->table('admin_audit_log')->where('action', 'rearrange_item')->value('metadata'), true))
        ->toBe(['weights' => [['id' => 104, 'weight' => 1], ['id' => 105, 'weight' => 2], ['id' => 999999, 'weight' => 3], ['id' => 201, 'weight' => 4]], 'rows_matched' => 2]);
    // the missing id is neither locked nor written
    expect(collect($sql)->filter(fn ($s) => str_contains($s, 'update nuke_islamic_khotab'))->count())->toBe(3);
});

it('re-arranges a series: materials → series → its group; a missing group means group 0, as before', function () {
    DB::connection('main')->table('nuke_islamic_groups')->where('id', 30)->delete();
    DB::connection('main')->table('nuke_islamic_khotab')->whereIn('id', [101, 102])->update(['group_id' => 0]);
    $sql = lbStatements(fn () => expect(app(ReArrangeKhotabSeriesItemsAction::class)->execute($this->actor, Series::findOrFail(40), ['102' => '1', '101' => '2', '103' => '3']))->toBe(2));

    $m = DB::connection('main');
    expect(lbLocks($sql))->toBe(['nuke_islamic_khotab', 'nuke_islamic_series', 'nuke_islamic_groups'])
        ->and($m->table('nuke_islamic_khotab')->whereIn('id', [101, 102, 103])->orderBy('id')->pluck('weight')->map(fn ($v) => (int) $v)->all())->toBe([2, 1, 0]);   // 103 still says group 30
});

// ─── author-counter repair ─────────────────────────────────────────────────────────────────────────────────────

it('repairs an author: materials → series → groups → author, verified; counts, propagation and audit as before', function () {
    $sql = lbStatements(fn () => expect(app(RepairKhotabAuthorCountersAction::class)->execute($this->actor, Author::findOrFail(7)))
        ->toBe(['audio' => 0, 'vedio' => 4, 'series' => 1, 'groups' => 1]));

    $m = DB::connection('main');
    expect(lbLocks($sql))->toBe(['nuke_islamic_khotab', 'nuke_islamic_series', 'nuke_islamic_groups', 'nuke_islamic_authors'])
        ->and(lbNoReadBeforeLastLock($sql))->toBeTrue()
        ->and((int) $m->table('nuke_islamic_series')->where('id', 40)->value('count'))->toBe(3)
        ->and($m->table('nuke_islamic_khotab')->where('ser_id', 40)->pluck('channel_id')->map(fn ($v) => (int) $v)->unique()->all())->toBe([3])
        ->and((int) $m->table('nuke_islamic_groups')->where('id', 30)->value('count'))->toBe(5)
        ->and((int) $m->table('nuke_islamic_authors')->where('id', 7)->value('vedio'))->toBe(4)
        ->and(json_decode((string) $m->table('admin_audit_log')->where('action', 'repair_counts')->value('metadata'), true))
        ->toBe(['audio' => ['from' => 50, 'to' => 0], 'vedio' => ['from' => 50, 'to' => 4], 'series' => [40 => ['from' => 9, 'to' => 3]], 'groups' => [30 => ['from' => 9, 'to' => 5]]]);
});

it('locks the group a repaired series takes its materials from (membership change)', function () {
    // 102 sits in group 31 but belongs to series 40 (group 30): the repair moves it, so group 31 is locked too
    DB::connection('main')->table('nuke_islamic_khotab')->where('id', 102)->update(['group_id' => 31]);
    $sql = lbStatements(fn () => app(RepairKhotabAuthorCountersAction::class)->execute($this->actor, Author::findOrFail(7)));

    expect(collect($sql)->filter(fn ($s) => str_contains($s, 'from nuke_islamic_groups where id in (?)'))->count())->toBe(2)   // groups 30 and 31
        ->and((int) DB::connection('main')->table('nuke_islamic_khotab')->where('id', 102)->value('group_id'))->toBe(30);
});

it('answers 404 for a missing author and writes nothing', function () {
    $ghost = new Author;
    $ghost->forceFill(['id' => 77]);
    $ghost->exists = true;

    expect(fn () => app(RepairKhotabAuthorCountersAction::class)->execute($this->actor, $ghost))->toThrow(HttpException::class);
    expect(DB::connection('main')->table('admin_audit_log')->where('action', 'repair_counts')->count())->toBe(0);
});
