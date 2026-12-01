<?php

namespace App\Domain\Admin\Actions\Khotab;

use App\Domain\Admin\Models\AdminUser;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 6C — the all-authors counter repair as ONE run driven by automatic sequential requests (owner, 2026-11-28,
 * mandatory pre-release task). The algorithm is untouched: every step is one call of the approved
 * {@see RepairAllKhotabAuthorCountersAction::execute()} — per-author transactions, the existing time budget
 * (`admin_khotab.repair_sweep_budget_seconds`), phase 2 group reconciliation, its audit rows and failure reporting —
 * resumed from the previous step's progress, exactly as the earlier manual clicks resumed it.
 *
 * **State.** A run is a random id kept in the admin's session; its state (the action's resumable progress, the
 * sequence number of the last finished step, its response, counters) lives in the application cache — the existing
 * file store — for {@see TTL} seconds after its last step. The session holds only the id, so two tabs writing the
 * session back cannot lose or duplicate progress.
 *
 * **One step at a time** ({@see step()}): an application-wide non-blocking `Cache::lock` — a second request (another
 * tab, a repeated click, a retried delivery) gets "busy" and executes nothing; under the lock the state is read again,
 * and the step runs only when the client's sequence number equals the run's. A client that missed a response sends
 * the previous number again and receives the stored response (replayed, not executed); any other number is a conflict
 * answered with the current state.
 *
 * **D38 — at most one automatic execution per step, never a silent replay.** The lock has a lifetime
 * ({@see lockSeconds()}) that a step can outlive (a process killed after committing authors, or a step slowed past
 * it by lock waits), so correctness does not rest on it: before executing, the step claims its (run, sequence number,
 * attempt) with an atomic `Cache::add` — the file store's exclusive lock — that is never released. A step whose claim
 * already exists while the lock is free and the run has not advanced was started and never saved its result (its
 * process ended after committing some authors but before the run state was written): its outcome is uncertain, so
 * the run stops as `uncertain` and nothing is executed until the admin explicitly recovers it ({@see recover()}),
 * which repeats that slice from the last saved progress under a new attempt. Repeating a slice is safe — every author
 * is re-verified under its own row locks, and counters and `repair_counts` audit rows are written only when they
 * differ (D22) — but the run's change statistics for the lost slice are not recovered (the audit log has them). The
 * state is written only by the attempt that still owns the step, so a late finisher never overwrites a recovery. This
 * is not exactly-once execution: an uncertain slice runs again, once, on explicit request.
 *
 * **Expiry.** A run whose session or cache state is gone is never restarted silently: the step answers "expired" and
 * the page asks for a new explicit start. Nothing runs in the background: closing the page stops the run between
 * steps; it can be continued within the TTL.
 */
final class KhotabRepairSweepRun
{
    public const SESSION_KEY = 'khotab_repair_counts_run';

    public const EXPIRED = 'انتهت صلاحية عملية الإصلاح السابقة (انتهت الجلسة أو مرّت ساعة دون متابعة) ولا يمكن متابعتها. ما أُصلح منها بقي محفوظًا. لبدء إصلاح جديد من أول داعية اضغط «بدء إصلاح جديد».';

    /** A run untouched for this long cannot be continued (as the earlier session progress, one hour). */
    public const TTL = 3600;

    public const UNCERTAIN = 'توقف الإصلاح: انقطعت خطوة سابقة قبل أن يُحفظ ناتجها (توقف الخادم أو انتهت مهلته أثناء التنفيذ)، فلا يُعرف بدقة أين توقفت. لم يُعَد تنفيذ شيء تلقائيًا، وما أُصلح بقي محفوظًا. اضغط «متابعة الإصلاح بعد الانقطاع» لإعادة الجزء غير المؤكد من آخر نقطة محفوظة — إعادته آمنة: لا تُكتب العدادات ولا سجلات التدقيق إلا حيث تختلف.';

    private const LOCK = 'khotab-repair-sweep:step';

    public function __construct(private readonly RepairAllKhotabAuthorCountersAction $action) {}

    /**
     * The explicit start: the session's unfinished run when there is one (never restarted), else a new run.
     *
     * @return array<string, mixed> the run state
     */
    public function start(Session $session, AdminUser $admin, string $media): array
    {
        $current = $this->current($session, $admin);
        if ($current !== null && in_array($current['status'], ['running', 'uncertain'], true)) {
            return $current;   // never restarted: an uncertain run is continued only through recover()
        }
        $now = time();
        $state = ['run_id' => Str::random(32), 'admin_id' => (int) $admin->getKey(), 'media' => $media, 'created_at' => $now, 'updated_at' => $now,
            'seq' => 0, 'attempt' => 0, 'recoveries' => 0, 'status' => 'running', 'progress' => null, 'summary' => null, 'last' => null,
            'requests' => 0, 'total_ms' => 0, 'peak_ms' => 0];
        Cache::put(self::key($state['run_id']), $state, self::TTL);
        Cache::put(self::adminKey($admin), $state['run_id'], self::TTL);
        $session->put(self::SESSION_KEY, $state['run_id']);

        return $state;
    }

    /** @return array<string, mixed>|null this session's run (any status), or null when none / expired / not this admin's */
    public function current(Session $session, AdminUser $admin): ?array
    {
        $runId = $session->get(self::SESSION_KEY);
        if (! is_string($runId) || $runId === '') {
            return null;
        }
        $state = Cache::get(self::key($runId));

        return is_array($state) && (int) $state['admin_id'] === (int) $admin->getKey() ? $state : null;
    }

    /**
     * Whether a previous run can no longer be continued: this session's run whose state expired, or — after the
     * session itself expired (a new login) — this admin's unfinished run started in another session.
     */
    public function expired(Session $session, AdminUser $admin): bool
    {
        if (is_string($session->get(self::SESSION_KEY))) {
            return $this->current($session, $admin) === null;
        }
        $other = Cache::get(self::adminKey($admin));
        $state = is_string($other) ? Cache::get(self::key($other)) : null;

        return is_array($state) && in_array($state['status'], ['running', 'uncertain'], true);
    }

    /**
     * D38 — the explicit recovery of an `uncertain` run: the slice whose outcome is unknown is repeated from the last
     * saved progress under a new attempt (a new claim). Any other run is returned unchanged.
     *
     * @return array<string, mixed>|null the run state
     */
    public function recover(Session $session, AdminUser $admin): ?array
    {
        $state = $this->current($session, $admin);
        if ($state === null || $state['status'] !== 'uncertain') {
            return $state;
        }
        $state['attempt'] = (int) ($state['attempt'] ?? 0) + 1;
        $state['recoveries'] = (int) ($state['recoveries'] ?? 0) + 1;
        $state['status'] = 'running';
        $state['updated_at'] = time();
        Cache::put(self::key($state['run_id']), $state, self::TTL);

        return $state;
    }

    /**
     * One step: the next slice of the sweep, at most once per sequence number.
     *
     * @return array{status: int, body: array<string, mixed>}
     */
    public function step(Session $session, AdminUser $admin, string $runId, int $seq, ?string $ip): array
    {
        if ($session->get(self::SESSION_KEY) !== $runId) {
            return ['status' => 410, 'body' => ['outcome' => 'expired', 'message' => self::EXPIRED]];
        }
        $state = $this->current($session, $admin);
        if ($state === null) {
            return ['status' => 410, 'body' => ['outcome' => 'expired', 'message' => self::EXPIRED]];
        }
        if ($state['status'] === 'uncertain') {
            return ['status' => 409, 'body' => ['outcome' => 'uncertain'] + self::view($state)];
        }
        if ($state['status'] !== 'running' || ($seq === $state['seq'] - 1 && $state['last'] !== null)) {
            return ['status' => 200, 'body' => ['outcome' => 'replayed'] + self::view($state)];   // already done: never executed again
        }
        if ($seq !== $state['seq']) {
            return ['status' => 409, 'body' => ['outcome' => 'conflict'] + self::view($state)];
        }

        $lock = Cache::lock(self::LOCK, self::lockSeconds());
        if (! $lock->get()) {
            return ['status' => 409, 'body' => ['outcome' => 'busy', 'message' => 'خطوة إصلاح أخرى قيد التنفيذ الآن — ستُتابَع تلقائيًا بعد انتهائها.'] + self::view($state)];
        }
        try {
            $state = Cache::get(self::key($runId));   // re-read under the lock: another tab may have advanced it
            if (! is_array($state) || $state['status'] !== 'running' || $state['seq'] !== $seq) {
                return is_array($state)
                    ? ['status' => 409, 'body' => ['outcome' => $state['status'] === 'uncertain' ? 'uncertain' : 'conflict'] + self::view($state)]
                    : ['status' => 410, 'body' => ['outcome' => 'expired', 'message' => self::EXPIRED]];
            }
            // D38: the claim of this (run, step, attempt). It exists already only if an earlier execution of exactly this
            // step started and — the lock being free now and the run not advanced — never saved its result.
            $attempt = (int) ($state['attempt'] ?? 0);
            if (! Cache::add(self::claimKey($runId, $seq, $attempt), time(), self::TTL)) {
                $state['status'] = 'uncertain';
                $state['updated_at'] = time();
                Cache::put(self::key($runId), $state, self::TTL);

                return ['status' => 409, 'body' => ['outcome' => 'uncertain'] + self::view($state)];
            }

            $t0 = microtime(true);
            $summary = $this->action->execute($admin, $ip, $state['progress'], (float) config('admin_khotab.repair_sweep_budget_seconds', 25));
            $ms = (int) round((microtime(true) - $t0) * 1000);

            // Written only while this attempt still owns the step (a recovery started meanwhile is never overwritten).
            $current = Cache::get(self::key($runId));
            if (! is_array($current)) {
                return ['status' => 410, 'body' => ['outcome' => 'expired', 'message' => self::EXPIRED]];
            }
            if ($current['seq'] !== $seq || (int) ($current['attempt'] ?? 0) !== $attempt) {
                return ['status' => 409, 'body' => ['outcome' => 'superseded'] + self::view($current)];
            }
            $state = $current;   // an `uncertain` mark set meanwhile is superseded: this attempt's result is known
            $state['seq']++;
            $state['progress'] = $summary['progress'];
            $state['summary'] = $summary;
            $state['status'] = $summary['complete'] ? 'complete' : 'running';
            $state['requests']++;
            $state['total_ms'] += $ms;
            $state['peak_ms'] = max($state['peak_ms'], $ms);
            $state['updated_at'] = time();
            $state['last'] = true;
            Cache::put(self::key($runId), $state, self::TTL);

            return ['status' => 200, 'body' => ['outcome' => 'executed', 'step_ms' => $ms] + self::view($state)];
        } finally {
            $lock->release();
        }
    }

    /**
     * What the page shows: status, phase, progress against the total, successes, failures, remaining, reconciliation.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public static function view(array $state): array
    {
        $s = $state['summary'];
        $main = DB::connection('main');
        $total = (int) $main->table('nuke_islamic_authors')->count();
        $p = $state['progress'];
        $complete = $state['status'] === 'complete';
        $phase = $complete ? 3 : (int) ($p['phase'] ?? 1);
        $cursor = (int) ($p['cursor'] ?? 0);
        $remaining = $complete ? 0 : ($phase === 1 ? (int) $main->table('nuke_islamic_authors')->where('id', '>', $cursor)->count() : 0);
        $failed = array_map('intval', array_keys((array) ($s['failed'] ?? [])));

        return [
            'run_id' => $state['run_id'],
            'seq' => (int) $state['seq'],
            'status' => match (true) {
                $complete => $failed === [] ? 'complete' : 'complete_with_failures',
                $state['status'] === 'uncertain' => 'uncertain',
                $state['seq'] === 0 => 'not_started',
                default => 'incomplete',
            },
            'phase' => $phase,
            'total' => $total,
            'processed' => $phase === 1 ? $total - $remaining : $total,
            'remaining' => $remaining,
            'succeeded' => (int) ($s['authors'] ?? 0),
            'authors_changed' => (int) ($s['authors_changed'] ?? 0),
            'series' => (int) ($s['series'] ?? 0),
            'series_changed' => (int) ($s['series_changed'] ?? 0),
            'groups' => (int) ($s['groups'] ?? 0),
            'groups_changed' => (int) ($s['groups_changed'] ?? 0),
            'failed' => $failed,
            'reconciliation' => $complete ? 'done' : ($phase === 2 ? 'running' : 'pending'),
            'requests' => (int) $state['requests'],
            'total_ms' => (int) $state['total_ms'],
            'peak_ms' => (int) $state['peak_ms'],
            'recoveries' => (int) ($state['recoveries'] ?? 0),
            'message' => $state['status'] === 'uncertain' ? self::UNCERTAIN : self::message($complete, $failed, $phase, $state['seq']),
        ];
    }

    /** @param list<int> $failed */
    private static function message(bool $complete, array $failed, int $phase, int $seq): string
    {
        return match (true) {
            $complete && $failed === [] => 'اكتمل إصلاح العدادات بنجاح: عولج جميع الدعاة واكتملت مطابقة عدادات المجموعات.',
            $complete => 'اكتمل المرور على جميع الدعاة ومطابقة المجموعات، لكن تعذّر إصلاح عدادات '.count($failed).' داعية (#'.implode('، #', $failed).'). ما أُصلح بقي محفوظًا؛ أعد الإصلاح لإعادة المحاولة.',
            $seq === 0 => 'لم يبدأ الإصلاح بعد.',
            $phase === 2 => 'لم يكتمل الإصلاح بعد: عولج جميع الدعاة، وتجري الآن مطابقة عدادات المجموعات.',
            default => 'لم يكتمل الإصلاح بعد: ما زالت هناك دعاة لم يُعالَجوا.',
        };
    }

    /**
     * The step lock's lifetime: the budget, plus a margin for the last author's transaction (retried up to
     * KhotabLockProtocol::ATTEMPTS times on a deadlock or lock-wait timeout). It only decides when a stalled or dead
     * step stops answering "busy"; correctness never depends on it (the claim of {@see step()}).
     */
    public static function lockSeconds(): int
    {
        return (int) config('admin_khotab.repair_sweep_budget_seconds', 25) + 300;
    }

    private static function claimKey(string $runId, int $seq, int $attempt): string
    {
        return 'khotab-repair-sweep:claim:'.hash('sha256', $runId).':'.$seq.':'.$attempt;
    }

    private static function adminKey(AdminUser $admin): string
    {
        return 'khotab-repair-sweep:admin:'.(int) $admin->getKey();
    }

    private static function key(string $runId): string
    {
        return 'khotab-repair-sweep:run:'.hash('sha256', $runId);
    }
}
