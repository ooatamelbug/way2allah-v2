<?php

/*
 * Front controller of the HTTP concurrency lab (final verification, §4). It replaces public/index.php ONLY in the
 * lab's scratch copy of the application (http/up.sh); the candidate's own public/index.php is never changed. Request
 * handling is identical — `$app->handleRequest(Request::capture())`, so every middleware, the authentication, the
 * authorization, the sessions, CSRF and the cache run as in production — plus:
 *
 * 1. Fail closed: every request is refused (500) unless `main` is the disposable harness database `w2a_conc`, as the
 *    user `w2a_conc_user`, carrying the marker token that up.sh placed in /etc/w2a-conc/marker (the same contract as
 *    lib/env.php). No credential is stored here.
 * 2. Test hooks, only when /etc/w2a-conc/hooks exists in the lab container (never anywhere else), driven by request
 *    headers:
 *    - X-Conc-Pause: <regex>|<seconds> — sleep once right after the first `main` statement matching the regex
 *      (lower-cased, quotes stripped), holding whatever the request has locked: the deterministic collision point;
 *    - X-Conc-Kill-Sql: <regex> — SIGKILL this PHP process right after the first matching `main` statement (a crash
 *      in the middle of a request);
 *    - X-Conc-Kill-Cache: <key prefix> — SIGKILL this PHP process just before the first cache write of a matching key
 *      (e.g. a counter-repair step whose database work has committed but whose run state is not yet saved).
 */

use Illuminate\Cache\Events\WritingKey;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

define('LARAVEL_START', microtime(true));
$root = dirname(__DIR__);   // this file is the copy's public/index.php
if (file_exists($maintenance = $root.'/storage/framework/maintenance.php')) {
    require $maintenance;
}
require $root.'/vendor/autoload.php';
$app = require_once $root.'/bootstrap/app.php';

$app->booted(function () {
    $pdo = DB::connection('main')->getPdo();
    $live = $pdo->query('SELECT DATABASE() AS db, CURRENT_USER() AS u')->fetch(PDO::FETCH_ASSOC);
    $marker = trim((string) @file_get_contents('/etc/w2a-conc/marker'));
    try {
        $token = (string) $pdo->query('SELECT token FROM w2a_concurrency_marker LIMIT 1')->fetchColumn();
    } catch (Throwable) {
        $token = '';
    }
    if (($live['db'] ?? null) !== 'w2a_conc' || ! str_starts_with((string) ($live['u'] ?? ''), 'w2a_conc_user@') || strlen($marker) < 32 || ! hash_equals($marker, $token)) {
        http_response_code(500);
        exit('http lab: main is not the disposable harness database');
    }
    if (! is_file('/etc/w2a-conc/hooks')) {
        return;
    }

    $pause = $_SERVER['HTTP_X_CONC_PAUSE'] ?? null;
    $killSql = $_SERVER['HTTP_X_CONC_KILL_SQL'] ?? null;
    if ($pause !== null || $killSql !== null) {
        [$pauseRegex, $pauseSeconds] = $pause !== null ? explode('|', $pause, 2) + [1 => '0'] : [null, 0];
        $paused = false;
        DB::connection('main')->listen(function ($q) use ($pauseRegex, $pauseSeconds, &$paused, $killSql) {
            $sql = strtolower(str_replace(['`', '"'], '', $q->sql));
            if ($pauseRegex !== null && ! $paused && preg_match('#'.$pauseRegex.'#', $sql)) {
                $paused = true;
                usleep((int) ((float) $pauseSeconds * 1e6));
            }
            if ($killSql !== null && preg_match('#'.$killSql.'#', $sql)) {
                posix_kill(getmypid(), SIGKILL);
            }
        });
    }
    $killCache = $_SERVER['HTTP_X_CONC_KILL_CACHE'] ?? null;
    if ($killCache !== null) {
        Event::listen(WritingKey::class, function (WritingKey $e) use ($killCache) {
            if (str_starts_with((string) $e->key, $killCache)) {
                posix_kill(getmypid(), SIGKILL);
            }
        });
    }
});

$app->usePublicPath(__DIR__);
$app->handleRequest(Request::capture());
