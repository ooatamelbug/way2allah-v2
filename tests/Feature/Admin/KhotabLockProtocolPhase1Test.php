<?php

/*
 * Material Family design — Phase 1: locking and concurrency foundation (docs/reports/khotab-material-family-design.md
 * §8, owner decisions D9, D17, D19 — 2026-11-28).
 *
 * SQLite ignores FOR UPDATE, so these tests prove the ORDER of the lock statements (every lock taken through
 * KhotabLockProtocol, ascending, before the first plain read) and the single-mirror fix's current-author semantics.
 * Real InnoDB locking, waits, deadlocks and retries are proven on disposable MySQL 5.7 and MariaDB 10.11.19 databases
 * (scratch harness, report §18).
 */

use App\Domain\Admin\Actions\Khotab\DeleteKhotabItemAction;
use App\Domain\Admin\Actions\Khotab\MoveKhotabItemAction;
use App\Domain\Admin\Actions\Khotab\UpdateKhotabItemAction;
use App\Domain\Admin\Actions\Mirrors\InsertKhotabMirrorAction;
use App\Domain\Admin\Actions\Mirrors\KhotabMirrorTargetMissing;
use App\Domain\Admin\Actions\Mirrors\MoveKhotabMirrorAction;
use App\Domain\Admin\Support\KhotabLockProtocol;
use App\Domain\Content\Models\KhotabItem;
use App\Domain\Content\Models\Mirror;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\Support\Fixtures\MainSchema;
use Tests\Support\MirrorAdminHarness as H;

uses(RefreshDatabase::class);

beforeEach(function () {
    H::setUp();
    foreach ([
        'nuke_islamic_series' => MainSchema::nukeIslamicSeries(),
        'nuke_islamic_groups' => MainSchema::nukeIslamicGroups(),
        'nuke_islamic_authors_location' => MainSchema::nukeIslamicAuthorsLocation(),
        'nuke_islamic_groups_location' => MainSchema::nukeIslamicGroupsLocation(),
        'nuke_islamic_series_location' => MainSchema::nukeIslamicSeriesLocation(),
        'nuke_islamic_locations' => MainSchema::nukeIslamicLocations(),
    ] as $table => $schema) {
        if (! Schema::connection('main')->hasTable($table)) {
            Schema::connection('main')->create($table, $schema);
        }
    }
    $m = DB::connection('main');
    foreach ([7 => 'أ', 8 => 'ب', 9 => 'ج'] as $id => $name) {
        $m->table('nuke_islamic_authors')->insert(['id' => $id, 'name' => $name, 'prename' => '', 'vedio' => 5, 'audio' => 5, 'hidden' => 0]);
    }
    $m->table('nuke_islamic_groups')->insert(['id' => 30, 'author_id' => 7, 'title' => 'g30', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 3]);
    $m->table('nuke_islamic_groups')->insert(['id' => 31, 'author_id' => 8, 'title' => 'g31', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 3]);
    $m->table('nuke_islamic_series')->insert(['id' => 40, 'author_id' => 7, 'group_id' => 30, 'title' => 's40', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 3, 'lastupdate' => 1]);
    $m->table('nuke_islamic_series')->insert(['id' => 41, 'author_id' => 8, 'group_id' => 31, 'title' => 's41', 'vedio' => 1, 'hidden' => 0, 'channel_id' => 0, 'count' => 3, 'lastupdate' => 1]);
    $this->actor = H::superAdmin();
});

/** The statements run on `main` while $run executes, lower-cased, quotes removed. */
function lpStatements(Closure $run): array
{
    $sql = [];
    DB::connection('main')->listen(function ($q) use (&$sql) {
        $sql[] = strtolower(str_replace(['"', '`'], '', $q->sql));
    });
    $run();

    return $sql;
}

/** Index of the first statement starting with $prefix, or -1. */
function lpIndex(array $sql, string $prefix, int $from = 0): int
{
    foreach ($sql as $i => $statement) {
        if ($i >= $from && str_starts_with($statement, $prefix)) {
            return $i;
        }
    }

    return -1;
}

/** The tables of the protocol's lock statements, in execution order. */
function lpLockTables(array $sql): array
{
    $tables = [];
    foreach ($sql as $statement) {
        if (preg_match('/^select .* from (nuke_islamic_\w+) where id in \([^)]*\) order by id asc/', $statement, $m) && end($tables) !== $m[1]) {
            $tables[] = $m[1];   // one entry per level (a level may take several point / chunk statements)
        }
    }

    return $tables;
}

// ─── the protocol itself ───────────────────────────────────────────────────────────────────────────────────────

it('refuses to lock outside a transaction on main', function () {
    KhotabLockProtocol::begin();
})->throws(LogicException::class, 'inside a transaction');

it('enforces the canonical order and each level once', function (Closure $calls) {
    DB::connection('main')->transaction(fn () => $calls(KhotabLockProtocol::begin()));
})->with([
    'materials after authors' => [fn (KhotabLockProtocol $l) => [$l->authors([7]), $l->items([1])]],
    'series after groups' => [fn (KhotabLockProtocol $l) => [$l->groups([30]), $l->series([40])]],
    'authors twice' => [fn (KhotabLockProtocol $l) => [$l->authors([7]), $l->authors([8])]],
    'mirrors after materials' => [fn (KhotabLockProtocol $l) => [$l->items([1]), $l->acquire(KhotabLockProtocol::MIRRORS, fn () => null)]],
])->throws(LogicException::class, 'cannot be locked after');

it('locks positive unique ids ascending — one point statement per id for short lists — and returns rows by id', function () {
    $bindings = [];
    DB::connection('main')->listen(function ($q) use (&$bindings) {
        if (str_starts_with(strtolower($q->sql), 'select')) {
            $bindings[] = [$q->sql, $q->bindings];
        }
    });
    DB::connection('main')->transaction(function () use (&$rows) {
        $rows = KhotabLockProtocol::begin()->authors([9, '7', 0, null, -3, 9], ['name']);
    });

    expect(array_keys($rows))->toBe([7, 9])
        ->and($rows[9]->name)->toBe('ج')
        ->and(array_column($bindings, 1))->toBe([[7], [9]])                       // ascending, single-value
        ->and($bindings[0][0])->toContain('where "id" in (?) order by "id" asc');
});

it('locks long id lists in ascending IN chunks of at most 500', function () {
    $chunks = [];
    DB::connection('main')->listen(function ($q) use (&$chunks) {
        if (str_starts_with(strtolower($q->sql), 'select')) {
            $chunks[] = $q->bindings;
        }
    });
    DB::connection('main')->transaction(fn () => KhotabLockProtocol::begin()->items(range(1200, 1)));

    expect(array_map('count', $chunks))->toBe([500, 500, 200])
        ->and($chunks[0][0])->toBe(1)->and($chunks[2][199])->toBe(1200);
});

it('takes no lock for an empty id list but still advances the level', function () {
    DB::connection('main')->transaction(function () {
        $locks = KhotabLockProtocol::begin();
        expect($locks->series([0]))->toBe([]);
        $locks->authors([7]);
        expect(fn () => $locks->groups([30]))->toThrow(LogicException::class);
    });
});

// ─── single-mirror insert (D9) ──────────────────────────────────────────────────────────────────────────────────

it('locks the material, then its author, before the duplicate check (D9)', function () {
    $item = KhotabItem::findOrFail(H::khotabItem(['author' => 7]));
    $action = app(InsertKhotabMirrorAction::class);

    $sql = lpStatements(fn () => $action->execute($this->actor, $item, ['link' => 'https://x.test/a.mp3', 'vedio' => 1]));

    $guard = lpIndex($sql, 'select m.id, m.khid from nuke_islamic_mirror');
    expect(lpLockTables($sql))->toBe(['nuke_islamic_khotab', 'nuke_islamic_authors'])
        ->and($guard)->toBeGreaterThan(lpIndex($sql, 'select id, author from nuke_islamic_khotab'))
        ->and($guard)->toBeGreaterThan(lpIndex($sql, 'select id from nuke_islamic_authors'));
    // no plain read of a content table precedes the guard (authorization reads its own tables, before the transaction)
    $before = array_filter(array_slice($sql, 0, $guard), fn ($s) => preg_match('/ from nuke_islamic_/', $s));
    expect(array_values($before))->toHaveCount(2)->each->toMatch('/where id in \(\?\) order by id asc$/');
});

it('checks duplicates against the CURRENT author of the material, not the one loaded with the page (D9)', function () {
    $item = H::khotabItem(['author' => 7]);
    $other = H::khotabItem(['author' => 8]);
    H::khotabMirror($other, ['link' => 'https://x.test/shared.mp3']);
    $stale = KhotabItem::findOrFail($item);                                     // loaded while the author was 7
    DB::connection('main')->table('nuke_islamic_khotab')->where('id', $item)->update(['author' => 8]);   // moved meanwhile

    expect(fn () => app(InsertKhotabMirrorAction::class)->execute($this->actor, $stale, ['link' => 'https://x.test/shared.mp3', 'vedio' => 1]))
        ->toThrow(ValidationException::class);
    expect(DB::connection('main')->table('nuke_islamic_mirror')->where('khid', $item)->count())->toBe(0);
});

it('refuses a mirror for a material deleted since the page loaded, writing nothing (D21)', function () {
    $item = H::khotabItem(['author' => 7, 'mirror' => 0]);
    $stale = KhotabItem::findOrFail($item);
    DB::connection('main')->table('nuke_islamic_khotab')->where('id', $item)->delete();
    $audit = DB::connection('main')->table('admin_audit_log')->count();

    expect(fn () => app(InsertKhotabMirrorAction::class)->execute($this->actor, $stale, ['link' => 'https://x.test/o.mp3', 'vedio' => 1]))
        ->toThrow(KhotabMirrorTargetMissing::class, 'المادة #'.$item.' لم تعد موجودة');
    expect(DB::connection('main')->table('nuke_islamic_mirror')->count())->toBe(0)
        ->and(DB::connection('main')->table('admin_audit_log')->count())->toBe($audit);
});

it('answers a mirror POST for a deleted material with the localized error on the mirror lookup page (D21)', function () {
    $item = H::khotabItem(['author' => 7]);
    $this->actingAs($this->actor, 'admin');
    $url = route('admin.mirrors.khotab.store', $item);
    // the route binding still finds the material; it is deleted between binding and the action's lock
    KhotabItem::retrieved(function (KhotabItem $m) use ($item) {
        if ((int) $m->id === $item) {
            DB::connection('main')->table('nuke_islamic_khotab')->where('id', $item)->delete();
        }
    });

    $this->post($url, ['link' => 'https://x.test/p.mp3', 'vedio' => '1'])
        ->assertRedirect(route('admin.mirrors.khotab.index'))
        ->assertSessionHas('error', 'لم تتم إضافة الوصلة البديلة: المادة #'.$item.' لم تعد موجودة (ربما حُذفت للتو).');
    expect(DB::connection('main')->table('nuke_islamic_mirror')->count())->toBe(0);
});

it('still refuses a link the same author already has on another material', function () {
    $a = H::khotabItem(['author' => 7]);
    $b = H::khotabItem(['author' => 7]);
    H::khotabMirror($b, ['link' => 'https://x.test/dup.mp3']);

    expect(fn () => app(InsertKhotabMirrorAction::class)->execute($this->actor, KhotabItem::findOrFail($a), ['link' => 'https://x.test/dup.mp3', 'vedio' => 1]))
        ->toThrow(ValidationException::class, 'هذه الوصلة مضافة بقاعدة بيانات الموقع في المادة #'.$b);
});

// ─── material delete / move / edit, mirror move (D19) ───────────────────────────────────────────────────────────

it('deletes: material → series → group → author locks before any write; results unchanged', function () {
    $item = H::khotabItem(['author' => 7, 'ser_id' => 40, 'group_id' => 30, 'vedio' => 1, 'location_id' => 0]);

    $sql = lpStatements(fn () => app(DeleteKhotabItemAction::class)->execute($this->actor, KhotabItem::findOrFail($item)));

    expect(lpLockTables($sql))->toBe(['nuke_islamic_khotab', 'nuke_islamic_series', 'nuke_islamic_groups', 'nuke_islamic_authors'])
        ->and(lpIndex($sql, 'delete from nuke_islamic_khotab'))->toBeGreaterThan(lpIndex($sql, 'select id from nuke_islamic_authors'));
    $m = DB::connection('main');
    expect($m->table('nuke_islamic_khotab')->where('id', $item)->exists())->toBeFalse()
        ->and((int) $m->table('nuke_islamic_series')->where('id', 40)->value('count'))->toBe(2)
        ->and((int) $m->table('nuke_islamic_groups')->where('id', 30)->value('count'))->toBe(2)
        ->and((int) $m->table('nuke_islamic_authors')->where('id', 7)->value('vedio'))->toBe(4);
});

it('moves: material → old/new series → old/new groups → old/new authors, ascending, before any write; results unchanged', function () {
    $item = H::khotabItem(['author' => 8, 'ser_id' => 41, 'group_id' => 31, 'vedio' => 1, 'location_id' => 0]);

    $sql = lpStatements(fn () => app(MoveKhotabItemAction::class)->execute($this->actor, KhotabItem::findOrFail($item), 7, 30, 40));

    expect(lpLockTables($sql))->toBe(['nuke_islamic_khotab', 'nuke_islamic_series', 'nuke_islamic_groups', 'nuke_islamic_authors'])
        ->and(collect($sql)->filter(fn ($s) => str_contains($s, 'from nuke_islamic_authors where id in (?)'))->count())->toBe(2)   // old and new, one point lock each
        ->and(lpIndex($sql, 'update'))->toBeGreaterThan(lpIndex($sql, 'select id from nuke_islamic_authors'));
    $m = DB::connection('main');
    expect((array) $m->table('nuke_islamic_khotab')->where('id', $item)->first(['author', 'ser_id', 'group_id']))->toEqual(['author' => 7, 'ser_id' => 40, 'group_id' => 30])
        ->and($m->table('nuke_islamic_series')->orderBy('id')->pluck('count')->map(fn ($c) => (int) $c)->all())->toBe([4, 2])
        ->and($m->table('nuke_islamic_groups')->orderBy('id')->pluck('count')->map(fn ($c) => (int) $c)->all())->toBe([4, 2])
        ->and($m->table('nuke_islamic_authors')->whereIn('id', [7, 8])->orderBy('id')->pluck('vedio')->map(fn ($c) => (int) $c)->all())->toBe([6, 4]);
});

it('keeps OLD move refusals, messages and their order, from the locked rows', function (array $target, array $messages) {
    $item = H::khotabItem(['author' => 7, 'ser_id' => 40, 'group_id' => 30, 'vedio' => 1]);
    try {
        app(MoveKhotabItemAction::class)->execute($this->actor, KhotabItem::findOrFail($item), ...$target);
        $this->fail('no refusal');
    } catch (ValidationException $e) {
        expect($e->errors()['author_id'])->toBe($messages);
    }
    expect((int) DB::connection('main')->table('nuke_islamic_khotab')->where('id', $item)->value('author'))->toBe(7);
})->with([
    'missing author' => [[99, 0, 0], ['خطأ في الداعية المختار']],
    'series not in that group' => [[8, 30, 41], ['خطأ في السلسلة المختارة']],
    'everything wrong' => [[0, 99, 98], ['خطأ في الداعية المختار', 'خطأ في المجموعة المختارة', 'خطأ في السلسلة المختارة']],
]);

it('edits: owners locked before the location recount only when the location changes', function () {
    $m = DB::connection('main');
    $m->table('nuke_islamic_locations')->insert(['id' => 5, 'title' => 'x']);
    $item = H::khotabItem(['author' => 7, 'ser_id' => 40, 'group_id' => 30, 'location_id' => 0]);
    $data = ['title' => 'درس', 'Location' => 5];

    $changed = lpStatements(fn () => app(UpdateKhotabItemAction::class)->execute($this->actor, KhotabItem::findOrFail($item), $data));
    $same = lpStatements(fn () => app(UpdateKhotabItemAction::class)->execute($this->actor, KhotabItem::findOrFail($item), $data));

    expect(lpLockTables($changed))->toBe(['nuke_islamic_khotab', 'nuke_islamic_series', 'nuke_islamic_groups', 'nuke_islamic_authors'])
        ->and(lpLockTables($same))->toBe(['nuke_islamic_khotab'])
        ->and((int) $m->table('nuke_islamic_authors_location')->where('author_id', 7)->where('location_id', 5)->value('count'))->toBe(1);
});

it('moves a mirror: mirror, then both parents ascending, before the counters', function () {
    // Mirror on the LOWER id moved to the HIGHER one: before, the target was locked first (descending order).
    $source = H::khotabItem(['author' => 7, 'mirror' => 1]);
    $target = H::khotabItem(['author' => 7, 'mirror' => 0]);
    $mirror = Mirror::findOrFail(H::khotabMirror($source));

    $sql = lpStatements(fn () => app(MoveKhotabMirrorAction::class)->execute($this->actor, $mirror, KhotabItem::findOrFail($target)));

    $parents = collect($sql)->filter(fn ($s) => preg_match('/from nuke_islamic_khotab where id in \(\?\) order by id asc/', $s));
    expect($parents)->toHaveCount(2)
        ->and(lpIndex($sql, 'select * from nuke_islamic_mirror'))->toBeLessThan(lpIndex($sql, 'select id from nuke_islamic_khotab'))
        ->and(lpIndex($sql, 'update nuke_islamic_khotab'))->toBeGreaterThan(lpIndex($sql, 'select id from nuke_islamic_khotab'))
        ->and((int) DB::connection('main')->table('nuke_islamic_mirror')->where('id', $mirror->id)->value('khid'))->toBe($target)
        ->and([H::khotabCounter($source), H::khotabCounter($target)])->toBe([0, 1]);
});
