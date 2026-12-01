<?php

namespace Tests\Support;

use App\Domain\Admin\Actions\Khotab\KhotabRepairSweepRun;
use App\Domain\Admin\Models\AdminUser;
use Illuminate\Testing\TestResponse;
use Tests\Support\ContextualAdminHarness as H;

/**
 * Phase 6C — drives an all-authors counter repair run exactly as the progress page's script does: the explicit start
 * (the control's POST), then sequential step requests with the run's sequence number until the run is finished.
 */
final class RepairSweepDriver
{
    /**
     * @return array{start: TestResponse, steps: list<array<string, mixed>>, last: array<string, mixed>}
     */
    public static function run($test, AdminUser $admin, string $media = 'video', int $maxSteps = 100): array
    {
        $start = $test->withSession(H::session($admin))->post(route('admin.khotab.main.repair-counts', ['media' => $media]));
        $runId = (string) session(KhotabRepairSweepRun::SESSION_KEY);
        $steps = [];
        $seq = 0;
        for ($i = 0; $i < $maxSteps; $i++) {
            $body = $test->postJson(route('admin.khotab.main.repair-counts.step', ['media' => $media]), ['run_id' => $runId, 'seq' => $seq])->assertOk()->json();
            $steps[] = $body;
            $seq = $body['seq'];
            if (in_array($body['status'], ['complete', 'complete_with_failures'], true)) {
                break;
            }
        }

        return ['start' => $start, 'steps' => $steps, 'last' => end($steps) ?: []];
    }
}
