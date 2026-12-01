<?php

/*
 * GRX export corpus (final verification §7) — every Khotab GRX export of the local `olddb`, through the real HTTP
 * kernel (routing, controller, listing query, headers), READ-ONLY.
 *
 *   php tools/grx-corpus/corpus.php <app-root> <out.jsonl> <builder|http> [shard] [shards]
 *
 * builder — EVERY export through the tree's own GRX builder and the controller's header code, the rows prefetched in
 *           one scan each (ordered by material id — the order the listing query returns them in on this database:
 *           a PRIMARY scan for a series, the (category_id, khotab_id) primary key for a category; verified by EXPLAIN);
 * http    — a sample through the real HTTP kernel (routing, controller, listing query, headers): the incident series
 *           12242 (whole and category 38), every 20th whole-series export and every 100th category export.
 *
 * <app-root> is the tree whose code builds the exports (the candidate, or the baseline tree of the previous release
 * with the approved GRX files — see README.md). The `main` connection is the app's own local configuration, forced
 * read-only for the whole session (`SET SESSION TRANSACTION READ ONLY`, verified before the first export): any write
 * fails. The cache is an in-memory array and the log a file next to the output, so nothing outside the output
 * directory is written.
 *
 * Population (as recorded in grx-export-solution-design.md §17.4): every visible series with a visible material
 * (14,115 whole-series exports) and every (visible series, category) pair with a visible material in that category
 * (72,516 category exports). Each export is built twice (determinism). One JSON line per export: key, status, body
 * SHA-256 and length, records, Content-Disposition / Content-Type, the structural checks, and `same_twice`.
 */

use App\Domain\Content\Http\Controllers\CategoryDownItemsController;
use App\Domain\Content\Support\Grx\KhotabGrxExport;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

[$self, $root, $out, $mode, $shard, $shards] = $argv + [null, null, null, null, 0, 1];
if (! is_string($root) || ! is_file($root.'/vendor/autoload.php') || ! is_string($out) || ! in_array($mode, ['builder', 'http'], true)) {
    fwrite(STDERR, "usage: php corpus.php <app-root> <out.jsonl> <builder|http> [shard] [shards]\n");
    exit(2);
}
$root = realpath($root);
chdir($root);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->instance('request', Request::create('/'));   // the HTTP kernel's providers expect a request while booting
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

config([
    'cache.default' => 'array',
    'logging.default' => 'grx_corpus',
    'logging.channels.grx_corpus' => ['driver' => 'single', 'path' => $out.'.log', 'level' => 'debug'],
    'database.connections.main.options' => (array) config('database.connections.main.options') + [PDO::MYSQL_ATTR_INIT_COMMAND => 'SET SESSION TRANSACTION READ ONLY'],
]);
DB::purge('main');
$main = DB::connection('main');
$readOnly = $main->selectOne('SELECT @@SESSION.transaction_read_only AS ro')->ro ?? $main->selectOne('SELECT @@SESSION.tx_read_only AS ro')->ro;
if ((int) $readOnly !== 1) {
    fwrite(STDERR, "refusing: the main session is not read-only\n");
    exit(2);
}

$series = $main->select('SELECT DISTINCT s.id FROM nuke_islamic_series s JOIN nuke_islamic_khotab kh ON kh.ser_id = s.id WHERE s.hidden = 0 AND kh.hidden = 0 ORDER BY s.id');
$pairs = $main->select('SELECT DISTINCT s.id, kci.category_id AS c FROM nuke_islamic_series s JOIN nuke_islamic_khotab kh ON kh.ser_id = s.id
    JOIN khotab_category_index kci ON kci.khotab_id = kh.id WHERE s.hidden = 0 AND kh.hidden = 0 ORDER BY s.id, kci.category_id');
$jobs = [];
foreach ($series as $i => $r) {
    if ($mode === 'builder' || $i % 20 === 0 || (int) $r->id === 12242) {
        $jobs[] = ['s:'.$r->id, '/khotab-series-'.$r->id.'.grx', (int) $r->id, null];
    }
}
foreach ($pairs as $i => $r) {
    if ($mode === 'builder' || $i % 100 === 0 || ((int) $r->id === 12242 && (int) $r->c === 38)) {
        $jobs[] = ['c:'.$r->id.':'.$r->c, '/khotab-series-'.$r->id.'-'.$r->c.'.grx', (int) $r->id, (int) $r->c];
    }
}
$rowsOf = $byCategory = $titles = [];
if ($mode === 'builder') {
    ini_set('memory_limit', '3G');
    foreach ($main->cursor('SELECT id, link, title, ser_id FROM nuke_islamic_khotab WHERE hidden = 0 AND ser_id > 0 ORDER BY id') as $r) {
        $rowsOf[(int) $r->ser_id][(int) $r->id] = (object) ['id' => $r->id, 'link' => $r->link, 'title' => $r->title];
    }
    foreach ($main->cursor('SELECT kci.category_id AS c, kh.id, kh.ser_id FROM khotab_category_index kci JOIN nuke_islamic_khotab kh ON kh.id = kci.khotab_id
        WHERE kh.hidden = 0 AND kh.ser_id > 0 ORDER BY kci.category_id, kci.khotab_id') as $r) {
        $byCategory[(int) $r->ser_id.':'.(int) $r->c][] = (int) $r->id;
    }
    foreach ($main->select('SELECT id, title FROM nuke_islamic_series') as $r) {
        $titles[(int) $r->id] = $r->title;
    }
}
$disposition = new ReflectionMethod(CategoryDownItemsController::class, 'disposition');

$fh = fopen($out, 'w');
$t0 = microtime(true);
$count = 0;
foreach ($jobs as $i => [$key, $path, $sid, $cat]) {
    if ($i % (int) $shards !== (int) $shard) {
        continue;
    }
    $bodies = [];
    $meta = null;
    for ($k = 0; $k < 2; $k++) {
        if ($mode === 'http') {
            $response = $kernel->handle($request = Request::create($path, 'GET'));
            $bodies[] = (string) $response->getContent();
            $meta ??= ['status' => $response->getStatusCode(), 'disposition' => (string) $response->headers->get('Content-Disposition'),
                'type' => (string) $response->headers->get('Content-Type')];
            $kernel->terminate($request, $response);
        } else {   // the controller's own steps: build, flush the diagnostics, the strict Windows-1256 conversion, the header
            $items = $cat === null ? array_values($rowsOf[$sid] ?? []) : array_map(fn ($id) => $rowsOf[$sid][$id], $byCategory[$sid.':'.$cat] ?? []);
            $export = new KhotabGrxExport;
            $content = $export->build($titles[$sid] ?? null, $sid, $items);
            $export->diagnostics()->flush($sid, $cat);
            $converted = @iconv('utf-8', 'windows-1256', $content);
            $bodies[] = $converted === false ? '' : $converted;
            $meta ??= ['status' => $converted === false ? 500 : 200, 'disposition' => $disposition->invoke(null, (string) ($titles[$sid] ?? ''), $sid), 'type' => 'application/force-download'];
        }
    }
    $body = $bodies[0];
    $utf8 = @iconv('windows-1256', 'utf-8', $body);
    $records = preg_match_all('/^URL: /m', $body);
    $names = [];
    if ($utf8 !== false) {
        preg_match_all('/^File: (.*)$/m', str_replace("\r", '', $utf8), $m);
        $names = $m[1];
    }
    $folded = array_map(fn ($n) => mb_strtolower(rtrim($n, ' .')), $names);
    $rows = $mode === 'builder' ? ($cat === null ? count($rowsOf[$sid] ?? []) : count($byCategory[$sid.':'.$cat] ?? [])) : ($cat === null
        ? (int) $main->selectOne('SELECT COUNT(*) AS n FROM nuke_islamic_khotab WHERE ser_id = ? AND hidden = 0', [$sid])->n
        : (int) $main->selectOne('SELECT COUNT(*) AS n FROM nuke_islamic_khotab kh JOIN khotab_category_index kci ON kci.khotab_id = kh.id AND kci.category_id = ? WHERE kh.ser_id = ? AND kh.hidden = 0', [$cat, $sid])->n);
    $longest = $names === [] ? 0 : max(array_map('mb_strlen', $names));
    $line = [
        'k' => $key, 'status' => $meta['status'], 'sha' => hash('sha256', $body), 'len' => strlen($body), 'records' => $records, 'rows' => $rows,
        'disposition' => $meta['disposition'], 'type' => $meta['type'], 'same_twice' => $bodies[0] === $bodies[1],
        'struct' => [
            'windows1256' => $utf8 !== false,
            'no_control_bytes' => preg_match('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]/', $body) !== 1,
            'records_equal_rows' => $records === $rows,
            // `File:` is the full Windows path C:\Way2Allah\<folder>\<name>: the name after the last backslash is never empty
            'names_present' => count($names) === $records && ! in_array('', array_map(fn ($n) => trim((string) substr((string) strrchr($n, '\\'), 1)), $names), true),
            'names_windows_unique' => count(array_unique($folded)) === count($folded),
            'longest_path_le_259' => $longest <= 259,
        ],
    ];
    fwrite($fh, json_encode($line, JSON_UNESCAPED_UNICODE)."\n");
    $count++;
}
fclose($fh);
fwrite(STDERR, json_encode(['exports' => $count, 'seconds' => round(microtime(true) - $t0), 'read_only' => true, 'mode' => $mode, 'shard' => (int) $shard])."\n");
