<?php

/*
 * The disposable-environment contract of the concurrency harness (D35). Every PHP entry point (boot.php, sql.php)
 * goes through here and FAILS CLOSED: it runs only against the database `w2a_conc`, as the user `w2a_conc_user`, on
 * 127.0.0.1, created by bin/env-up.sh — proven by a random token that env-up wrote both into tests/Concurrency/var/
 * (git-ignored, mode 0600) and into the database's own `w2a_concurrency_marker` table. A production database, the
 * local `olddb`, or any development database has no such marker and is refused before the first statement that
 * writes. Nothing here holds a credential: passwords live only in var/, generated per environment.
 */

const CONC_DATABASE = 'w2a_conc';
const CONC_USER = 'w2a_conc_user';
const CONC_ENGINES = ['my57', 'maria'];

function conc_refuse(string $why): never
{
    fwrite(STDERR, "concurrency harness refuses to run: {$why}\n");
    exit(2);
}

/** @return array{engine: string, host: string, port: int, database: string, user: string, password: string, token: string} */
function conc_env(string $engine): array
{
    if (! in_array($engine, CONC_ENGINES, true)) {
        conc_refuse("unknown engine '{$engine}' (expected: ".implode(', ', CONC_ENGINES).')');
    }
    $dir = dirname(__DIR__).'/var';
    $file = "{$dir}/{$engine}.json";
    if (! is_file($file) || ! is_file("{$dir}/{$engine}.pw")) {
        conc_refuse("no disposable environment for {$engine} — run tests/Concurrency/bin/env-up.sh {$engine}");
    }
    $env = json_decode((string) file_get_contents($file), true);
    if (! is_array($env) || ($env['database'] ?? null) !== CONC_DATABASE || ($env['user'] ?? null) !== CONC_USER
        || ($env['host'] ?? null) !== '127.0.0.1' || ! is_int($env['port'] ?? null) || strlen((string) ($env['token'] ?? '')) < 32) {
        conc_refuse("{$file} does not describe a disposable harness environment");
    }

    return $env + ['engine' => $engine, 'password' => trim((string) file_get_contents("{$dir}/{$engine}.pw"))];
}

/** The live connection must be the disposable database, as its user, carrying this environment's marker token. */
function conc_verify(PDO $pdo, array $env): void
{
    $live = $pdo->query('SELECT DATABASE() AS db, CURRENT_USER() AS u')->fetch(PDO::FETCH_ASSOC);
    if (($live['db'] ?? null) !== CONC_DATABASE || ! str_starts_with((string) ($live['u'] ?? ''), CONC_USER.'@')) {
        conc_refuse('the live connection is not the disposable database');
    }
    try {
        $token = (string) $pdo->query('SELECT token FROM w2a_concurrency_marker LIMIT 1')->fetchColumn();
    } catch (Throwable) {
        $token = '';
    }
    if (! hash_equals($env['token'], $token)) {
        conc_refuse('the marker of the disposable database does not match this environment');
    }
}

function conc_pdo(array $env): PDO
{
    $pdo = new PDO("mysql:host={$env['host']};port={$env['port']};dbname=".CONC_DATABASE.';charset=utf8mb4', $env['user'], $env['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    conc_verify($pdo, $env);

    return $pdo;
}
