<?php

/*
 * php lib/worker.php <engine> <op> '<json args>' [pauseRegex pauseSeconds]
 *
 * One real Khotab admin action in its own process, against the disposable database. The optional pause sleeps once,
 * right after the first statement matching pauseRegex (lower-cased, quotes stripped) — the deterministic interleaving
 * point of a scenario. Authorization is stubbed (its rules are covered by the feature tests): W2A_CONC_AUTH=all (the
 * default) allows everything; W2A_CONC_AUTH=video-only allows only video-section records and not `khotab.media_audio`, as a
 * moderator holding only `khotab.media_video` (D32 and the authorization race of Phase 5). KhotabFamilyAccess goes
 * through the same authorizer, so it follows the stub.
 *
 * Prints one JSON line: {ok, error, result, attempts, ms, lock_hold_ms, queries, peak_mb, paused}.
 */

require __DIR__.'/boot.php';

use App\Domain\Admin\Actions\Khotab\DeleteKhotabFamilyItemsAction;
use App\Domain\Admin\Actions\Khotab\DeleteKhotabGroupAction;
use App\Domain\Admin\Actions\Khotab\DeleteKhotabItemAction;
use App\Domain\Admin\Actions\Khotab\DetachKhotabSeriesAction;
use App\Domain\Admin\Actions\Khotab\InsertKhotabAuthorItemAction;
use App\Domain\Admin\Actions\Khotab\InsertKhotabItemAction;
use App\Domain\Admin\Actions\Khotab\InsertKhotabSeriesItemAction;
use App\Domain\Admin\Actions\Khotab\KhotabBulkDeleteConfirmation;
use App\Domain\Admin\Actions\Khotab\KhotabFamilyDeletionReview;
use App\Domain\Admin\Actions\Khotab\MoveKhotabItemAction;
use App\Domain\Admin\Actions\Khotab\ReArrangeKhotabItemsAction;
use App\Domain\Admin\Actions\Khotab\ReArrangeKhotabSeriesItemsAction;
use App\Domain\Admin\Actions\Khotab\RepairAllKhotabAuthorCountersAction;
use App\Domain\Admin\Actions\Khotab\RepairKhotabAuthorCountersAction;
use App\Domain\Admin\Actions\Khotab\UpdateKhotabItemAction;
use App\Domain\Admin\Actions\Khotab\UpdateKhotabSeriesAction;
use App\Domain\Admin\Actions\Mirrors\DeleteKhotabMirrorAction;
use App\Domain\Admin\Actions\Mirrors\InsertKhotabFamilyMirrorAction;
use App\Domain\Admin\Actions\Mirrors\InsertKhotabMirrorAction;
use App\Domain\Admin\Actions\Mirrors\MoveKhotabMirrorAction;
use App\Domain\Admin\Models\AdminUser;
use App\Domain\Admin\Support\AdminRecordAuthorizer;
use App\Domain\Admin\Support\Constraints\KhotabMediaTarget;
use App\Domain\Content\Models\Author;
use App\Domain\Content\Models\KhotabGroup;
use App\Domain\Content\Models\KhotabItem;
use App\Domain\Content\Models\Mirror;
use App\Domain\Content\Models\Series;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

[$self, $engine, $op, $json] = $argv + [null, null, null, '{}'];
$pauseRegex = $argv[4] ?? null;
$pauseSeconds = (float) ($argv[5] ?? 0);
$app = conc_boot((string) $engine);

$videoOnly = getenv('W2A_CONC_AUTH') === 'video-only';
$sectionOf = function (?object $record): ?int {
    return match (true) {
        $record instanceof KhotabMediaTarget => $record->vedio === 1 ? 1 : 0,
        $record !== null && method_exists($record, 'getAttribute') && $record->getAttribute('vedio') !== null => (int) $record->getAttribute('vedio') === 1 ? 1 : 0,
        default => null,
    };
};
$app->instance(AdminRecordAuthorizer::class, new class($videoOnly, $sectionOf) extends AdminRecordAuthorizer
{
    public function __construct(private readonly bool $videoOnly, private readonly Closure $sectionOf)
    {
        parent::__construct([]);
    }

    public function allows(AdminUser $admin, string $permission, ?object $record = null): bool
    {
        // video-only: no audio-section record, and not the audio section permission itself (KhotabFamilyAccess::canView).
        return ! $this->videoOnly || ($permission !== 'khotab.media_audio' && ($this->sectionOf)($record) !== 0);
    }
});
$main = DB::connection('main');
$attempts = 0;
$firstLock = null;
$committed = null;
$paused = false;
$queries = 0;
$events = $main->getEventDispatcher();
$events->listen(TransactionBeginning::class, function ($e) use (&$attempts, &$firstLock) {
    if ($e->connectionName === 'main' && $e->connection->transactionLevel() === 1) {
        $attempts++;
        $firstLock = null;
    }
});
$events->listen(TransactionCommitted::class, function ($e) use (&$committed) {
    if ($e->connectionName === 'main' && $e->connection->transactionLevel() === 0) {
        $committed = microtime(true);
    }
});
$main->listen(function ($q) use (&$firstLock, $pauseRegex, $pauseSeconds, &$paused, &$queries) {
    $queries++;
    $sql = strtolower(str_replace(['`', '"'], '', $q->sql));
    if ($firstLock === null && str_contains($sql, 'for update')) {
        $firstLock = microtime(true);
    }
    if ($pauseRegex && ! $paused && preg_match('#'.$pauseRegex.'#', $sql)) {
        $paused = true;
        usleep((int) ($pauseSeconds * 1e6));
    }
});

$args = json_decode((string) $json, true) ?: [];
// One-time confirmation claims (Phase 6B) go through a file cache shared by every worker of this environment.
config(['cache.default' => 'file', 'cache.stores.file.path' => dirname(__DIR__).'/var/cache-'.$engine]);
$actor = AdminUser::query()->where('aid', 'conc-admin')->firstOrFail();
$item = fn (int $id) => KhotabItem::query()->findOrFail($id);
// `fields`: any other submitted creation fields (description, MoreInfo, meta_* …), passed through unchanged (D37).
$form = fn (array $a) => ['title' => $a['title'] ?? 'مادة', 'link' => $a['link'], 'Location' => 0, 'additional_authors' => $a['additional'] ?? [], 'mirrors' => $a['mirrors'] ?? []] + ($a['fields'] ?? [])
    + array_map('hex2bin', $a['fields_hex'] ?? []);   // raw bytes (invalid UTF-8 cannot travel in JSON)
$mirror = fn (array $a) => ['link' => $a['link'], 'comment' => $a['comment'] ?? '', 'linksize_mb' => $a['linksize_mb'] ?? 0, 'vedio' => $a['vedio'] ?? 1, 'backupme' => $a['backupme'] ?? 0];
$queries = 0;
$start = microtime(true);
$out = ['ok' => true, 'error' => null, 'result' => null];
try {
    $r = match ($op) {
        'create-author' => app(InsertKhotabAuthorItemAction::class)->execute($actor, Author::query()->findOrFail($args['author']), $args['vedio'] ?? 1, $form($args))->ids(),
        'create-group' => app(InsertKhotabItemAction::class)->execute($actor, KhotabGroup::query()->findOrFail($args['group']), $form($args))->ids(),
        'create-series' => app(InsertKhotabSeriesItemAction::class)->execute($actor, Series::query()->findOrFail($args['series']), $form($args))->ids(),
        'mirror-add' => app(InsertKhotabMirrorAction::class)->execute($actor, $item($args['item']), $mirror($args))->id,
        'family-mirror' => array_map(fn ($m) => (int) $m->id, app(InsertKhotabFamilyMirrorAction::class)->execute($actor, $item($args['item']), $mirror($args), $args['targets'])),
        'delete' => app(DeleteKhotabItemAction::class)->execute($actor, $item($args['item'])),
        'move' => app(MoveKhotabItemAction::class)->execute($actor, $item($args['item']), $args['author'], $args['group'], $args['series']),
        'update' => app(UpdateKhotabItemAction::class)->execute($actor, $item($args['item']), ['title' => 'معدل '.$args['item'], 'Location' => $args['location'] ?? 0, 'hidden' => $args['hidden'] ?? 0]),
        // Restored Phase 1 / 1B / 1C operations (final verification, RESTORATION.md).
        'group-delete' => app(DeleteKhotabGroupAction::class)->execute($actor, KhotabGroup::query()->findOrFail($args['group'])),
        'series-detach' => app(DetachKhotabSeriesAction::class)->execute($actor, Series::query()->findOrFail($args['series'])),
        'series-edit' => app(UpdateKhotabSeriesAction::class)->execute($actor, Series::query()->findOrFail($args['series']), ['title' => 'سلسلة '.$args['series'], 'group' => $args['group']]),
        'group-rearrange' => app(ReArrangeKhotabItemsAction::class)->execute($actor, KhotabGroup::query()->findOrFail($args['group']), $args['order']),
        'series-rearrange' => app(ReArrangeKhotabSeriesItemsAction::class)->execute($actor, Series::query()->findOrFail($args['series']), $args['order']),
        'author-repair' => app(RepairKhotabAuthorCountersAction::class)->execute($actor, Author::query()->findOrFail($args['author']))['vedio'] ?? null,
        'mirror-move' => (int) app(MoveKhotabMirrorAction::class)->execute($actor, Mirror::query()->findOrFail($args['mirror']), $item($args['target']))->khid,
        // Phase 6B: the review (prints the confirmation payload) and the execution of a confirmation; with
        // "claim": true the nonce is first claimed through the shared file cache, as the confirming request does.
        'bulk-review' => app(KhotabFamilyDeletionReview::class)->review($actor, $item($args['item']), $args['scope'], $args['targets'] ?? [])['payload'],
        'bulk-execute' => ($args['claim'] ?? false) && ! KhotabBulkDeleteConfirmation::claim($args['payload']['nonce'])
            ? throw new RuntimeException('USED: the confirmation was already claimed')
            : app(DeleteKhotabFamilyItemsAction::class)->execute($actor, $args['payload'])['deleted'],
        // Phase 6C: one step of the all-authors repair (the approved action, resumed from a progress, within a budget).
        'sweep-step' => (function () use ($actor, $args) {
            $s = app(RepairAllKhotabAuthorCountersAction::class)->execute($actor, null, $args['progress'] ?? null, $args['budget'] ?? null);

            return ['complete' => $s['complete'], 'progress' => $s['progress'], 'failed' => array_keys($s['failed']), 'authors' => $s['authors'], 'authors_changed' => $s['authors_changed']];
        })(),
        'mirror-delete' => app(DeleteKhotabMirrorAction::class)->execute($actor, Mirror::query()->findOrFail($args['mirror'])),
    };
    $out['result'] = is_scalar($r) || is_array($r) ? $r : null;
} catch (Throwable $e) {
    $msg = $e instanceof ValidationException ? json_encode($e->errors(), JSON_UNESCAPED_UNICODE) : $e->getMessage();
    $out = ['ok' => false, 'error' => get_class($e).': '.mb_substr((string) preg_replace('/\s+/', ' ', $msg), 0, 1500), 'result' => null];
}
$end = microtime(true);
$out['lock_hold_ms'] = $firstLock !== null && $committed !== null && $committed >= $firstLock ? round(($committed - $firstLock) * 1000, 1) : null;
echo json_encode($out + ['attempts' => $attempts, 'ms' => round(($end - $start) * 1000), 'queries' => $queries,
    'peak_mb' => round(memory_get_peak_usage(true) / 1048576, 1), 'paused' => $paused], JSON_UNESCAPED_UNICODE), "\n";
