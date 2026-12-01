<?php

/*
 * Phase 6C — the all-authors counter repair as one run of automatic sequential requests (KhotabRepairSweepRun) over
 * the unchanged, approved D22 algorithm (RepairAllKhotabAuthorCountersAction). The steps are driven as the progress
 * page's script drives them. Browser checks and the HTTP measurements run in tests/Concurrency/browser/phase6c.mjs.
 */

use App\Domain\Admin\Actions\Khotab\KhotabRepairSweepRun;
use App\Domain\Admin\Actions\Khotab\RepairAllKhotabAuthorCountersAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\ContextualAdminHarness as H;
use Tests\Support\RepairSweepDriver;

uses(RefreshDatabase::class);

beforeEach(function () {
    H::setUp();
    config(['cache.default' => 'array']);
    // 13 authors with wrong counters, a stale group only phase 2 can fix (author 7's group holds author 8's material).
    foreach ([7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19] as $id) {
        H::insert('nuke_islamic_authors', ['id' => $id, 'name' => 'a'.$id, 'prename' => '', 'vedio' => 40, 'audio' => 9]);
    }
    $this->g1 = H::insert('nuke_islamic_groups', ['author_id' => 7, 'title' => 'g1', 'vedio' => 1, 'channel_id' => 0, 'count' => 2]);
    $s8 = H::insert('nuke_islamic_series', ['author_id' => 8, 'group_id' => 0, 'title' => 's8', 'vedio' => 1, 'count' => 0]);
    H::insert('nuke_islamic_khotab', ['author' => 7, 'title' => 'i1', 'vedio' => 1, 'group_id' => $this->g1]);
    H::insert('nuke_islamic_khotab', ['author' => 8, 'title' => 'i2', 'vedio' => 1, 'ser_id' => $s8, 'group_id' => $this->g1]);
    $this->boss = H::superAdmin();
});

function rsState(): array
{
    $m = DB::connection('main');
    $rows = fn (string $t, array $c) => $m->table($t)->orderBy('id')->get($c)->map(fn ($r) => (array) $r)->all();

    return [
        'authors' => $rows('nuke_islamic_authors', ['id', 'vedio', 'audio']),
        'groups' => $rows('nuke_islamic_groups', ['id', 'count']),
        'series' => $rows('nuke_islamic_series', ['id', 'count', 'group_id']),
        'items' => $rows('nuke_islamic_khotab', ['id', 'group_id', 'channel_id']),
        'audit' => $m->table('admin_audit_log')->where('action', 'repair_counts')->orderBy('id')->get(['entity_type', 'entity_id', 'metadata'])->map(fn ($r) => (array) $r)->all(),
    ];
}

function rsStep($test, string $runId, int $seq)
{
    return $test->postJson(route('admin.khotab.main.repair-counts.step', ['media' => 'video']), ['run_id' => $runId, 'seq' => $seq]);
}

it('one explicit start opens the progress page; the steps then run both phases to the end with accurate progress', function () {
    config(['admin_khotab.repair_sweep_budget_seconds' => 0]);   // one author per step: many requests
    $run = RepairSweepDriver::run($this, $this->boss);

    $run['start']->assertRedirect(route('admin.khotab.main.repair-counts.show', ['media' => 'video']));
    $steps = $run['steps'];
    expect(count($steps))->toBeGreaterThanOrEqual(14);   // 13 authors in phase 1, then phase 2
    $previous = -1;
    foreach ($steps as $i => $s) {
        expect($s['seq'])->toBe($i + 1)->and($s['total'])->toBe(13)->and($s['processed'] + $s['remaining'])->toBe(13)
            ->and($s['processed'])->toBeGreaterThanOrEqual($previous)->and($s['outcome'])->toBe('executed');
        $previous = $s['processed'];
    }
    $phases = array_column($steps, 'phase');
    expect($phases[0])->toBe(1)->and(in_array(2, $phases, true))->toBeTrue()->and(end($phases))->toBe(3)
        ->and(array_column($steps, 'reconciliation'))->toContain('pending')->toContain('done')
        ->and($run['last']['status'])->toBe('complete')->and($run['last']['requests'])->toBe(count($steps))
        ->and((int) DB::connection('main')->table('nuke_islamic_groups')->where('id', $this->g1)->value('count'))->toBe(1);
});

it('ends in exactly the counter state and audit rows of the approved Phase 1C sweep', function () {
    // the reference: the approved action in one call, on a copy of the fixture
    $before = rsState();
    app(RepairAllKhotabAuthorCountersAction::class)->execute($this->boss);
    $reference = rsState();
    DB::connection('main')->table('admin_audit_log')->delete();
    foreach ($before['authors'] as $a) {
        DB::connection('main')->table('nuke_islamic_authors')->where('id', $a['id'])->update(['vedio' => $a['vedio'], 'audio' => $a['audio']]);
    }
    foreach ($before['groups'] as $g) {
        DB::connection('main')->table('nuke_islamic_groups')->where('id', $g['id'])->update(['count' => $g['count']]);
    }
    foreach ($before['series'] as $s) {
        DB::connection('main')->table('nuke_islamic_series')->where('id', $s['id'])->update(['count' => $s['count'], 'group_id' => $s['group_id']]);
    }
    foreach ($before['items'] as $i) {
        DB::connection('main')->table('nuke_islamic_khotab')->where('id', $i['id'])->update(['group_id' => $i['group_id'], 'channel_id' => $i['channel_id']]);
    }
    expect(rsState())->toBe($before);

    config(['admin_khotab.repair_sweep_budget_seconds' => 0]);
    RepairSweepDriver::run($this, $this->boss);
    expect(rsState())->toBe($reference);
});

it('reports partial failures, carries on, and never calls them complete success', function () {
    DB::connection('main')->statement("CREATE TRIGGER rs_fail BEFORE UPDATE ON nuke_islamic_authors WHEN NEW.id = 11 BEGIN SELECT RAISE(ABORT, 'simulated failure'); END");
    config(['admin_khotab.repair_sweep_budget_seconds' => 0]);
    $run = RepairSweepDriver::run($this, $this->boss);

    expect($run['last']['status'])->toBe('complete_with_failures')->and($run['last']['failed'])->toBe([11])
        ->and($run['last']['message'])->toContain('#11')->not->toContain('بنجاح')
        ->and((int) DB::connection('main')->table('nuke_islamic_authors')->where('id', 12)->value('vedio'))->toBe(0);
    $this->get(route('admin.khotab.main.repair-counts.show', ['media' => 'video']))->assertOk()->assertSee('تعذّر إصلاح عدادات 1 داعية')->assertSee('بدء إصلاح جديد');
});

it('an interrupted response: the same step asked again is replayed, never executed twice', function () {
    config(['admin_khotab.repair_sweep_budget_seconds' => 0]);
    $this->withSession(H::session($this->boss))->post(route('admin.khotab.main.repair-counts', ['media' => 'video']));
    $runId = (string) session(KhotabRepairSweepRun::SESSION_KEY);
    $first = rsStep($this, $runId, 0)->assertOk()->json();
    $audit = DB::connection('main')->table('admin_audit_log')->count();

    $again = rsStep($this, $runId, 0)->assertOk()->json();   // the client never saw $first: it asks for step 0 again
    expect($again['outcome'])->toBe('replayed')->and($again['seq'])->toBe(1)->and($again['processed'])->toBe($first['processed'])
        ->and(DB::connection('main')->table('admin_audit_log')->count())->toBe($audit);
    expect(rsStep($this, $runId, 1)->assertOk()->json('seq'))->toBe(2);   // and continues normally
});

it('duplicate continuations and a second tab: one step at a time, a stale sequence gets the current state', function () {
    config(['admin_khotab.repair_sweep_budget_seconds' => 0]);
    $this->withSession(H::session($this->boss))->post(route('admin.khotab.main.repair-counts', ['media' => 'video']));
    $runId = (string) session(KhotabRepairSweepRun::SESSION_KEY);

    $lock = Cache::lock('khotab-repair-sweep:step', 60);   // another request is executing a step right now
    expect($lock->get())->toBeTrue();
    rsStep($this, $runId, 0)->assertStatus(409)->assertJson(['outcome' => 'busy', 'seq' => 0]);
    $lock->release();

    rsStep($this, $runId, 0)->assertOk();
    rsStep($this, $runId, 1)->assertOk();
    // the other tab still thinks seq 0: neither replayed (two behind) nor executed — the current state, to adopt
    rsStep($this, $runId, 0)->assertStatus(409)->assertJson(['outcome' => 'conflict', 'seq' => 2]);
    rsStep($this, $runId, 7)->assertStatus(409)->assertJson(['outcome' => 'conflict', 'seq' => 2]);
    // a second explicit start while the run is unfinished keeps it (never restarts)
    $this->post(route('admin.khotab.main.repair-counts', ['media' => 'video']));
    expect(session(KhotabRepairSweepRun::SESSION_KEY))->toBe($runId);
});

it('the explicit start lands on the progress page set to start automatically, once', function () {
    $this->withSession(H::session($this->boss))->post(route('admin.khotab.main.repair-counts', ['media' => 'video']))
        ->assertRedirect(route('admin.khotab.main.repair-counts.show', ['media' => 'video']));
    $this->get(route('admin.khotab.main.repair-counts.show', ['media' => 'video']))->assertOk()->assertSee('data-autostart="1"', false)->assertSee('data-rc-continue>', false);
    $this->get(route('admin.khotab.main.repair-counts.show', ['media' => 'video']))->assertOk()->assertSee('data-autostart="0"', false);   // a reload does not
});

it('page reload shows the run and offers to continue; nothing runs without the explicit click', function () {
    config(['admin_khotab.repair_sweep_budget_seconds' => 0]);
    $this->withSession(H::session($this->boss))->post(route('admin.khotab.main.repair-counts', ['media' => 'video']));
    $runId = (string) session(KhotabRepairSweepRun::SESSION_KEY);
    rsStep($this, $runId, 0)->assertOk();
    rsStep($this, $runId, 1)->assertOk();
    $audit = DB::connection('main')->table('admin_audit_log')->count();

    $this->get(route('admin.khotab.main.repair-counts.show', ['media' => 'video']))->assertOk()
        ->assertSee('متابعة الإصلاح')->assertSee('لم يكتمل الإصلاح بعد')->assertSee('data-autostart="0"', false);
    expect(DB::connection('main')->table('admin_audit_log')->count())->toBe($audit);   // GET ran nothing
});

it('session expiration: the old run cannot be continued and is never restarted silently', function () {
    config(['admin_khotab.repair_sweep_budget_seconds' => 0]);
    $this->withSession(H::session($this->boss))->post(route('admin.khotab.main.repair-counts', ['media' => 'video']));
    $runId = (string) session(KhotabRepairSweepRun::SESSION_KEY);
    rsStep($this, $runId, 0)->assertOk();

    session()->invalidate();   // a new session (logged in again)
    $audit = DB::connection('main')->table('admin_audit_log')->count();
    $this->withSession(H::session($this->boss));
    rsStep($this, $runId, 1)->assertStatus(410)->assertJson(['outcome' => 'expired', 'message' => KhotabRepairSweepRun::EXPIRED]);
    expect(DB::connection('main')->table('admin_audit_log')->count())->toBe($audit);

    // the run state expired in the cache (an hour without a step), same session
    $this->post(route('admin.khotab.main.repair-counts', ['media' => 'video']));
    $runId = (string) session(KhotabRepairSweepRun::SESSION_KEY);
    Cache::flush();
    rsStep($this, $runId, 0)->assertStatus(410);
    $this->get(route('admin.khotab.main.repair-counts.show', ['media' => 'video']))->assertOk()
        ->assertSee(KhotabRepairSweepRun::EXPIRED)->assertSee('data-rc-new', false)->assertDontSee('data-rc-continue>', false);
});

it('authorization: khotab.editauthor on every endpoint; another admin cannot drive this run; the routes are CSRF-protected', function () {
    $other = H::admin(['khotab.addauthor'], 'no-edit');
    $this->withSession(H::session($other))->post(route('admin.khotab.main.repair-counts', ['media' => 'video']))->assertForbidden();
    $this->withSession(H::session($other))->get(route('admin.khotab.main.repair-counts.show', ['media' => 'video']))->assertForbidden();
    $this->withSession(H::session($other))->postJson(route('admin.khotab.main.repair-counts.step', ['media' => 'video']), ['run_id' => 'x', 'seq' => 0])->assertForbidden();

    $this->withSession(H::session($this->boss))->post(route('admin.khotab.main.repair-counts', ['media' => 'video']));
    $runId = (string) session(KhotabRepairSweepRun::SESSION_KEY);
    $editor = H::admin(['khotab.editauthor'], 'editor');
    $this->withSession(H::session($editor) + [KhotabRepairSweepRun::SESSION_KEY => $runId]);
    rsStep($this, $runId, 0)->assertStatus(410);   // not this admin's run

    foreach (['admin.khotab.main.repair-counts', 'admin.khotab.main.repair-counts.step'] as $name) {
        expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->toContain('web');   // web group: ValidateCsrfToken
    }
});

it('a page that is closed leaves nothing running; the audit rows are those of the steps that ran', function () {
    config(['admin_khotab.repair_sweep_budget_seconds' => 0]);
    $this->withSession(H::session($this->boss))->post(route('admin.khotab.main.repair-counts', ['media' => 'video']));
    $runId = (string) session(KhotabRepairSweepRun::SESSION_KEY);
    rsStep($this, $runId, 0)->assertOk();
    $audit = DB::connection('main')->table('admin_audit_log')->where('action', 'repair_counts')->count();
    // no request: nothing happens (no queue, no background job)
    expect(DB::connection('main')->table('admin_audit_log')->where('action', 'repair_counts')->count())->toBe($audit)->and($audit)->toBeLessThanOrEqual(1);
});

it('after the session itself expired (a new login), the page says the previous unfinished run cannot be resumed', function () {
    config(['admin_khotab.repair_sweep_budget_seconds' => 0]);
    $this->withSession(H::session($this->boss))->post(route('admin.khotab.main.repair-counts', ['media' => 'video']));
    rsStep($this, (string) session(KhotabRepairSweepRun::SESSION_KEY), 0)->assertOk();

    session()->invalidate();
    $this->withSession(H::session($this->boss))->get(route('admin.khotab.main.repair-counts.show', ['media' => 'video']))->assertOk()
        ->assertSee(KhotabRepairSweepRun::EXPIRED)->assertSee('data-rc-new', false)->assertDontSee('data-rc-continue>', false);
});

/*
 * D38 — a step whose process ended after committing some authors but before the run state was saved: its claim exists,
 * the lock is free, the run has not advanced. Emulated exactly: the claim is taken and the step's database work
 * committed, without the state write.
 */
function rsInterrupt($test, string $runId, int $seq, int $attempt = 0): void
{
    $state = Cache::get('khotab-repair-sweep:run:'.hash('sha256', $runId));
    expect(Cache::add('khotab-repair-sweep:claim:'.hash('sha256', $runId).':'.$seq.':'.$attempt, time(), 3600))->toBeTrue();
    app(RepairAllKhotabAuthorCountersAction::class)->execute($test->boss, null, $state['progress'], 0.0);   // commits one author
}

it('D38: a step whose result was never saved is not repeated automatically; the run stops as uncertain', function () {
    config(['admin_khotab.repair_sweep_budget_seconds' => 0]);
    $this->withSession(H::session($this->boss))->post(route('admin.khotab.main.repair-counts', ['media' => 'video']));
    $runId = (string) session(KhotabRepairSweepRun::SESSION_KEY);
    rsStep($this, $runId, 0)->assertOk();
    rsInterrupt($this, $runId, 1);
    $after = rsState();

    $res = rsStep($this, $runId, 1)->assertStatus(409);
    expect($res->json('outcome'))->toBe('uncertain')->and($res->json('status'))->toBe('uncertain')->and($res->json('seq'))->toBe(1)
        ->and($res->json('message'))->toBe(KhotabRepairSweepRun::UNCERTAIN)
        ->and(rsState())->toBe($after);   // nothing executed
    // every later request — another tab, a retry, the start control — leaves it stopped; nothing runs, nothing restarts
    expect(rsStep($this, $runId, 1)->assertStatus(409)->json('outcome'))->toBe('uncertain');
    $this->post(route('admin.khotab.main.repair-counts', ['media' => 'video']));
    expect(session(KhotabRepairSweepRun::SESSION_KEY))->toBe($runId)->and(rsStep($this, $runId, 1)->json('outcome'))->toBe('uncertain')
        ->and(rsState())->toBe($after);

    $page = $this->get(route('admin.khotab.main.repair-counts.show', ['media' => 'video']))->assertOk();
    $page->assertSee(KhotabRepairSweepRun::UNCERTAIN)->assertSee('data-rc-recover>', false)->assertSee('name="recover"', false)
        ->assertDontSee('data-rc-continue>', false)->assertDontSee('data-rc-new>', false);
});

it('D38: the explicit recovery repeats the uncertain slice once, idempotently: exact counters, no duplicate audit row', function () {
    config(['admin_khotab.repair_sweep_budget_seconds' => 0]);
    // the reference: one uninterrupted run of the approved action
    $before = rsState();
    app(RepairAllKhotabAuthorCountersAction::class)->execute($this->boss);
    $reference = rsState();
    DB::connection('main')->table('admin_audit_log')->delete();
    foreach ($before['authors'] as $a) {
        DB::connection('main')->table('nuke_islamic_authors')->where('id', $a['id'])->update(['vedio' => $a['vedio'], 'audio' => $a['audio']]);
    }
    foreach ($before['groups'] as $g) {
        DB::connection('main')->table('nuke_islamic_groups')->where('id', $g['id'])->update(['count' => $g['count']]);
    }
    foreach ($before['series'] as $s) {
        DB::connection('main')->table('nuke_islamic_series')->where('id', $s['id'])->update(['count' => $s['count'], 'group_id' => $s['group_id']]);
    }
    foreach ($before['items'] as $i) {
        DB::connection('main')->table('nuke_islamic_khotab')->where('id', $i['id'])->update(['group_id' => $i['group_id'], 'channel_id' => $i['channel_id']]);
    }
    expect(rsState())->toBe($before)->and(count($reference['audit']))->toBeGreaterThanOrEqual(13);

    $this->withSession(H::session($this->boss))->post(route('admin.khotab.main.repair-counts', ['media' => 'video']));
    $runId = (string) session(KhotabRepairSweepRun::SESSION_KEY);
    rsStep($this, $runId, 0)->assertOk();
    rsStep($this, $runId, 1)->assertOk();
    rsInterrupt($this, $runId, 2);                                   // author 9 committed, its step's result lost
    expect(rsStep($this, $runId, 2)->json('outcome'))->toBe('uncertain');

    $this->post(route('admin.khotab.main.repair-counts', ['media' => 'video']), ['recover' => '1'])
        ->assertRedirect(route('admin.khotab.main.repair-counts.show', ['media' => 'video']));
    $seq = 2;
    $outcomes = [];
    for ($i = 0; $i < 40; $i++) {
        $body = rsStep($this, $runId, $seq)->assertOk()->json();
        $outcomes[] = $body['outcome'];
        $seq = $body['seq'];
        if ($body['status'] === 'complete') {
            break;
        }
    }
    expect($body['status'])->toBe('complete')->and(array_unique($outcomes))->toBe(['executed'])->and($body['recoveries'])->toBe(1)
        ->and(rsState())->toBe($reference);   // the repeated author 9 wrote nothing more: same counters, same audit rows

    $this->get(route('admin.khotab.main.repair-counts.show', ['media' => 'video']))->assertSee('data-rc-recoveries>', false);
});

it('D38: recovery is only for an uncertain run; a running or finished run is returned unchanged', function () {
    config(['admin_khotab.repair_sweep_budget_seconds' => 0]);
    $this->withSession(H::session($this->boss))->post(route('admin.khotab.main.repair-counts', ['media' => 'video']));
    $runId = (string) session(KhotabRepairSweepRun::SESSION_KEY);
    $state = fn () => Cache::get('khotab-repair-sweep:run:'.hash('sha256', $runId));
    $this->post(route('admin.khotab.main.repair-counts', ['media' => 'video']), ['recover' => '1']);
    expect($state()['attempt'])->toBe(0)->and($state()['recoveries'])->toBe(0)->and(rsStep($this, $runId, 0)->json('outcome'))->toBe('executed');
});
