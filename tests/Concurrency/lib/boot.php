<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;

/*
 * Boots this Laravel project with `main` pointed — in code, for this process only — at the disposable database of the
 * chosen engine (lib/env.php), and the default connection at an empty in-memory SQLite database, so nothing reaches
 * the developer's local databases. Refuses unless the live `main` connection carries the environment's marker.
 */

require_once __DIR__.'/env.php';

function conc_boot(string $engine): Application
{
    $env = conc_env($engine);
    $root = dirname(__DIR__, 3);
    chdir($root);
    require_once $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if ($app->environment('production') || $app->runningUnitTests()) {
        conc_refuse('not in a production or unit-test application environment');
    }

    config([
        'database.connections.conc_memory' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
        'database.default' => 'conc_memory',
        'database.connections.main.host' => $env['host'],
        'database.connections.main.port' => $env['port'],
        'database.connections.main.database' => CONC_DATABASE,
        'database.connections.main.username' => $env['user'],
        'database.connections.main.password' => $env['password'],
        'database.connections.main.unix_socket' => '',
        'admin_audit.legacy_compatibility_writes' => false,
        'cache.default' => 'array',
        'session.driver' => 'array',
        'queue.default' => 'sync',
    ]);
    DB::purge('main');
    conc_verify(DB::connection('main')->getPdo(), $env);

    return $app;
}
