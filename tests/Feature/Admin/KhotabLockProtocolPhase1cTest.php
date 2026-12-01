<?php

/*
 * Material Family design — Phase 1C (D22, D23, D25 — 2026-11-28): the series edit follows the lock protocol; a
 * Khotab mirror is never moved onto a material that no longer exists; the all-authors counter repair runs one
 * transaction per author, within a time budget, and reports exactly what happened.
 *
 * SQLite ignores FOR UPDATE: these tests prove statement order, results, audit, reporting and resumption. Real InnoDB
 * behaviour is proven on disposable MySQL 5.7 / MariaDB 10.11.19 databases (report §20).
 */

use App\Domain\Admin\Actions\Khotab\RepairAllKhotabAuthorCountersAction;
use App\Domain\Admin\Actions\Khotab\UpdateKhotabSeriesAction;
use App\Domain\Admin\Actions\Mirrors\KhotabMirrorTargetMissing;
use App\Domain\Admin\Actions\Mirrors\MoveKhotabMirrorAction;
use App\Domain\Admin\Http\Controllers\KhotabMirrorController;
use App\Domain\Content\Models\KhotabItem;
use App\Domain\Content\Models\Mirror;
use App\Domain\Content\Models\Series;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\ContextualAdminHarness as H;
use Tests\Support\RepairSweepDriver;

uses(RefreshDatabase::class);

/** The Phase 1C fixture (three authors, three groups, two series, three materials) on a fresh `main`. */
function lcFixture(object $t): void
{
    H::setUp();
    foreach ([7 => 40, 8 => 0, 9 => 3] as $id => $vedio) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => 'a'.$id, 'prename' => '', 'vedio' => $vedio, 'audio' => 9]);
    }
    H::insert('nuke_sat_channels', ['id' => 5, 'title' => 'قناة']);
    $t->g1 = H::insert('nuke_islamic_groups', ['author_id' => 7, 'title' => 'g1', 'vedio' => 1, 'channel_id' => 0, 'count' => 2]);
    $t->g2 = H::insert('nuke_islamic_groups', ['author_id' => 7, 'title' => 'g2', 'vedio' => 1, 'channel_id' => 5, 'count' => 0]);
    $t->gOther = H::insert('nuke_islamic_groups', ['author_id' => 8, 'title' => 'g8', 'vedio' => 1, 'channel_id' => 0, 'count' => 0]);
    $t->s = H::insert('nuke_islamic_series', ['author_id' => 7, 'group_id' => $t->g1, 'title' => 's', 'vedio' => 1, 'channel_id' => 0, 'count' => 2]);
    $t->sFree = H::insert('nuke_islamic_series', ['author_id' => 7, 'group_id' => 0, 'title' => 'free', 'vedio' => 1, 'channel_id' => 0, 'count' => 1]);
    $t->i1 = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'i1', 'vedio' => 1, 'ser_id' => $t->s, 'group_id' => $t->g1, 'channel_id' => 0]);
    $t->i2 = H::insert('nuke_islamic_khotab', ['author' => 8, 'title' => 'i2', 'vedio' => 1, 'ser_id' => $t->s, 'group_id' => $t->g1, 'channel_id' => 0]);
    $t->i3 = H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'i3', 'vedio' => 1, 'ser_id' => $t->sFree, 'group_id' => 0, 'channel_id' => 0]);
    $t->boss = H::superAdmin();
}

beforeEach(function () {
    lcFixture($this);
});

/** Statements on `main` (lower-cased, unquoted) while $run executes. */
function lcStatements(Closure $run): array
{
    $sql = [];
    DB::connection('main')->listen(function ($q) use (&$sql) {
        $sql[] = strtolower(str_replace(['"', '`'], '', $q->sql));
    });
    $run();

    return $sql;
}

/** Tables of the protocol lock statements, one entry per level, in order. */
function lcLocks(array $sql): array
{
    $tables = [];
    foreach ($sql as $s) {
        if (preg_match('/^select .* from (nuke_islamic_\w+) where id in \([^)]*\) order by id asc/', $s, $m) && end($tables) !== $m[1]) {
            $tables[] = $m[1];
        }
    }

    return $tables;
}

function lcSeriesForm(int $group, array $more = []): array
{
    return ['title' => 'سلسلة', 'description' => '', 'meta_keywords' => '', 'meta_description' => '', 'group' => $group] + $more;
}

function lcAudit(string $action): ?array
{
    $raw = DB::connection('main')->table('admin_audit_log')->where('action', $action)->orderByDesc('id')->value('metadata');

    return $raw === null ? null : json_decode((string) $raw, true);
}

// ─── D23: series edit ──────────────────────────────────────────────────────────────────────────────────────────

it('moves a series to another group: materials → series → old and new group locked, cascade and audit as before', function () {
    $sql = lcStatements(fn () => app(UpdateKhotabSeriesAction::class)->execute($this->boss, Series::findOrFail($this->s), lcSeriesForm($this->g2)));

    $m = DB::connection('main');
    expect(lcLocks($sql))->toBe(['nuke_islamic_khotab', 'nuke_islamic_series', 'nuke_islamic_groups'])
        ->and(collect($sql)->filter(fn ($s) => str_contains($s, 'from nuke_islamic_groups where id in (?)'))->count())->toBe(2)
        ->and(collect($sql)->filter(fn ($s) => str_starts_with($s, 'update nuke_islamic_khotab'))->every(fn ($s) => str_contains($s, 'where id in')))->toBeTrue()
        ->and((array) $m->table('nuke_islamic_series')->where('id', $this->s)->first(['group_id', 'channel_id']))->toEqual(['group_id' => $this->g2, 'channel_id' => 5])
        ->and($m->table('nuke_islamic_khotab')->where('ser_id', $this->s)->get(['group_id', 'channel_id'])->map(fn ($r) => [(int) $r->group_id, (int) $r->channel_id])->unique()->values()->all())->toBe([[$this->g2, 5]])
        ->and(lcAudit('edit_series'))->toMatchArray(['branch' => 'moved_to_group', 'item_cascade' => ['set' => ['channel_id' => 5, 'group_id' => $this->g2], 'item_rows' => 2]]);
});

it('treats a group of another author as «no group», exactly as OLD', function () {
    app(UpdateKhotabSeriesAction::class)->execute($this->boss, Series::findOrFail($this->s), lcSeriesForm($this->gOther));

    $m = DB::connection('main');
    expect((int) $m->table('nuke_islamic_series')->where('id', $this->s)->value('group_id'))->toBe(0)
        ->and($m->table('nuke_islamic_khotab')->where('ser_id', $this->s)->pluck('group_id')->map(fn ($v) => (int) $v)->unique()->all())->toBe([0])
        ->and(lcAudit('edit_series')['branch'])->toBe('removed_from_group');
});

it('takes no material or group lock when the series keeps its group (branch 2)', function () {
    $sql = lcStatements(fn () => app(UpdateKhotabSeriesAction::class)->execute($this->boss, Series::findOrFail($this->s), lcSeriesForm($this->g1)));

    expect(lcLocks($sql))->toBe(['nuke_islamic_series'])
        ->and(lcAudit('edit_series'))->toMatchArray(['branch' => 'grouped', 'item_cascade' => ['set' => [], 'item_rows' => 0]]);
});

it('cascades the channel of a series without a group: materials and series locked, no group (branch 3)', function () {
    $sql = lcStatements(fn () => app(UpdateKhotabSeriesAction::class)->execute($this->boss, Series::findOrFail($this->sFree), lcSeriesForm(0, ['Channel' => 5])));

    expect(lcLocks($sql))->toBe(['nuke_islamic_khotab', 'nuke_islamic_series'])
        ->and((int) DB::connection('main')->table('nuke_islamic_khotab')->where('id', $this->i3)->value('channel_id'))->toBe(5)
        ->and(lcAudit('edit_series'))->toMatchArray(['branch' => 'ungrouped', 'item_cascade' => ['set' => ['channel_id' => 5], 'item_rows' => 1]]);
});

it('keeps OLD\'s unknown-channel refusal and writes nothing', function () {
    expect(fn () => app(UpdateKhotabSeriesAction::class)->execute($this->boss, Series::findOrFail($this->sFree), lcSeriesForm(0, ['Channel' => 99])))
        ->toThrow(ValidationException::class, 'القناة  غير موجودة بقواعد البيانات');
    expect(lcAudit('edit_series'))->toBeNull();
});

it('restarts when a material joins the series between discovery and locking, and covers it', function () {
    $joined = false;
    DB::connection('main')->listen(function ($q) use (&$joined) {
        if (! $joined && DB::connection('main')->transactionLevel() === 0 && str_contains(str_replace(['"', '`'], '', $q->sql), 'from nuke_islamic_khotab where ser_id = ? order by id asc')) {
            $joined = true;
            DB::connection('main')->table('nuke_islamic_khotab')->insert(['id' => 900, 'author' => 7, 'title' => 'late', 'vedio' => 1, 'ser_id' => $this->s, 'group_id' => $this->g1, 'channel_id' => 0]);
        }
    });

    app(UpdateKhotabSeriesAction::class)->execute($this->boss, Series::findOrFail($this->s), lcSeriesForm($this->g2));

    expect((int) DB::connection('main')->table('nuke_islamic_khotab')->where('id', 900)->value('group_id'))->toBe($this->g2)
        ->and(lcAudit('edit_series')['item_cascade']['item_rows'])->toBe(3)
        ->and(DB::connection('main')->table('admin_audit_log')->where('action', 'edit_series')->count())->toBe(1);
});

// ─── D25: mirror move ──────────────────────────────────────────────────────────────────────────────────────────

it('refuses to move a mirror onto a material deleted meanwhile: mirror, counters and audit untouched (D25)', function () {
    $mirrorId = H::insert('nuke_islamic_mirror', ['khid' => $this->i1, 'link' => 'https://x.test/m.mp3', 'comment' => '', 'linksize' => 0, 'vedio' => 1, 'backupme' => 0, 'time' => 1]);
    DB::connection('main')->table('nuke_islamic_khotab')->where('id', $this->i1)->update(['mirror' => 1]);
    $target = KhotabItem::findOrFail($this->i3);
    DB::connection('main')->table('nuke_islamic_khotab')->where('id', $this->i3)->delete();

    expect(fn () => app(MoveKhotabMirrorAction::class)->execute($this->boss, Mirror::findOrFail($mirrorId), $target))
        ->toThrow(KhotabMirrorTargetMissing::class, 'لم يتم نقل الوصلة البديلة: المادة #'.$this->i3.' لم تعد موجودة');

    $m = DB::connection('main');
    expect((int) $m->table('nuke_islamic_mirror')->where('id', $mirrorId)->value('khid'))->toBe($this->i1)
        ->and((int) $m->table('nuke_islamic_khotab')->where('id', $this->i1)->value('mirror'))->toBe(1)
        ->and(lcAudit('move_mirror'))->toBeNull();
});

it('answers that refusal on the mirror lookup page and keeps the mirror picked (D25)', function () {
    $mirrorId = H::insert('nuke_islamic_mirror', ['khid' => $this->i1, 'link' => 'https://x.test/n.mp3', 'comment' => '', 'linksize' => 0, 'vedio' => 1, 'backupme' => 0, 'time' => 1]);
    $session = H::session($this->boss) + ['khotab_mirror_clipboard' => $mirrorId];
    KhotabItem::retrieved(function (KhotabItem $item) {
        if ((int) $item->id === $this->i3) {
            DB::connection('main')->table('nuke_islamic_khotab')->where('id', $this->i3)->delete();   // deleted after the controller's lookup
        }
    });

    $this->withSession($session)->post(route('admin.mirrors.khotab.move', $mirrorId), ['target_item_id' => $this->i3])
        ->assertRedirect(route('admin.mirrors.khotab.index'))
        ->assertSessionHas('error', 'لم يتم نقل الوصلة البديلة: المادة #'.$this->i3.' لم تعد موجودة (ربما حُذفت للتو)، وبقيت الوصلة في مادتها الأصلية.');
    expect((int) DB::connection('main')->table('nuke_islamic_mirror')->where('id', $mirrorId)->value('khid'))->toBe($this->i1);
})->skip(fn () => ! defined(KhotabMirrorController::class.'::CLIPBOARD_KEY'), 'clipboard key');

// ─── D22: the all-authors repair ───────────────────────────────────────────────────────────────────────────────

function lcState(): array
{
    $m = DB::connection('main');

    return [
        'authors' => $m->table('nuke_islamic_authors')->orderBy('id')->get(['id', 'audio', 'vedio'])->toArray(),
        'series' => $m->table('nuke_islamic_series')->orderBy('id')->get(['id', 'count'])->toArray(),
        'groups' => $m->table('nuke_islamic_groups')->orderBy('id')->get(['id', 'count'])->toArray(),
        'items' => $m->table('nuke_islamic_khotab')->orderBy('id')->get(['id', 'ser_id', 'group_id', 'channel_id'])->toArray(),
        'audit' => $m->table('admin_audit_log')->where('action', 'repair_counts')->orderBy('entity_id')->orderBy('id')->get(['entity_id', 'metadata'])->map(fn ($r) => [(int) $r->entity_id, json_decode((string) $r->metadata, true)])->all(),
    ];
}

it('a sweep cut into one-author slices ends in exactly the state and audit of one uninterrupted sweep', function () {
    $full = app(RepairAllKhotabAuthorCountersAction::class)->execute($this->boss);   // one uninterrupted sweep
    $expected = lcState();
    lcFixture($this);                                                                 // the same data again

    $progress = null;
    $calls = 0;
    do {
        $s = app(RepairAllKhotabAuthorCountersAction::class)->execute($this->boss, null, $progress, 0.0);   // budget 0: one author per call
        $progress = $s['progress'];
        $calls++;
    } while (! $s['complete'] && $calls < 20);

    expect($s['complete'])->toBeTrue()->and($s['failed'])->toBe([])
        ->and(lcState())->toEqual($expected)
        ->and($calls)->toBe(3)   // one author per call; the last call also finds no stale group (phase 2)
        ->and(array_intersect_key($s, array_flip(['authors', 'authors_changed', 'series', 'series_changed', 'groups', 'groups_changed'])))
        ->toBe(array_intersect_key($full, array_flip(['authors', 'authors_changed', 'series', 'series_changed', 'groups', 'groups_changed'])));
});

it('reports a failed author, repairs the others, and never calls that complete success', function () {
    // author 8's counter write fails (simulated): its transaction rolls back, the sweep carries on
    DB::connection('main')->statement("CREATE TRIGGER p1c_fail BEFORE UPDATE ON nuke_islamic_authors WHEN NEW.id = 8 BEGIN SELECT RAISE(ABORT, 'simulated failure'); END");

    $s = app(RepairAllKhotabAuthorCountersAction::class)->execute($this->boss);

    $m = DB::connection('main');
    expect($s['complete'])->toBeTrue()->and(array_keys($s['failed']))->toBe([8])
        ->and((int) $m->table('nuke_islamic_authors')->where('id', 7)->value('vedio'))->toBe(2)      // repaired
        ->and((int) $m->table('nuke_islamic_authors')->where('id', 8)->value('vedio'))->toBe(0)      // untouched (failed)
        ->and((int) $m->table('nuke_islamic_authors')->where('id', 8)->value('audio'))->toBe(9)
        ->and($m->table('admin_audit_log')->where('action', 'repair_counts')->where('entity_id', 8)->count())->toBe(0);

    // Phase 6C: the same failure through the automatic run — reported, never called complete success.
    $run = RepairSweepDriver::run($this, $this->boss);
    expect($run['last']['status'])->toBe('complete_with_failures')->and($run['last']['failed'])->toBe([8])
        ->and($run['last']['message'])->toContain('#8')->not->toStartWith('اكتمل إصلاح العدادات بنجاح');
});

it('resumes an unfinished sweep step by step, one budget at a time, and only then reports success (Phase 6C run)', function () {
    config(['admin_khotab.repair_sweep_budget_seconds' => 0]);   // one author per step

    $run = RepairSweepDriver::run($this, $this->boss);

    expect(count($run['steps']))->toBeGreaterThan(1)
        ->and(array_column(array_slice($run['steps'], 0, -1), 'status'))->each->toBe('incomplete')
        ->and($run['last']['status'])->toBe('complete')->and($run['last']['message'])->toStartWith('اكتمل إصلاح العدادات بنجاح')
        ->and($run['last']['succeeded'])->toBe(3)
        ->and((int) DB::connection('main')->table('nuke_islamic_series')->where('id', $this->s)->value('count'))->toBe(2);
});

it('recounts in phase 2 a group a later author\'s series emptied, with a final_group_count audit row', function () {
    // author 7's group g1 holds author 8's series' material; 8's series has no group, so phase 1 for 8 takes it out
    $s8 = H::insert('nuke_islamic_series', ['author_id' => 8, 'group_id' => 0, 'title' => 's8', 'vedio' => 1, 'count' => 0]);
    H::insert('nuke_islamic_khotab', ['author' => 8, 'title' => 'x', 'vedio' => 1, 'ser_id' => $s8, 'group_id' => $this->g1]);

    app(RepairAllKhotabAuthorCountersAction::class)->execute($this->boss);

    $m = DB::connection('main');
    expect((int) $m->table('nuke_islamic_groups')->where('id', $this->g1)->value('count'))->toBe($m->table('nuke_islamic_khotab')->where('group_id', $this->g1)->count())
        ->and($m->table('admin_audit_log')->where('action', 'repair_counts')->where('entity_id', 7)->pluck('metadata')
            ->map(fn ($j) => json_decode((string) $j, true))->contains(fn ($a) => ($a['final_group_count'] ?? false) === true))->toBeTrue();
});
