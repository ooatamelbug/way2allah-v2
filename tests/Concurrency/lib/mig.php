<?php

use Illuminate\Support\Facades\Artisan;

/*
 * php lib/mig.php <engine> — applies the migrations the harness needs to the disposable database: the Material
 * Family tables (Phase 2) and admin_account_states (browser logins). The migration repository lives in that database.
 */

require __DIR__.'/boot.php';

conc_boot((string) ($argv[1] ?? ''));
$out = [];
foreach (['2026_11_28_100000_create_khotab_material_family_tables.php', '2026_11_17_100000_create_admin_account_states_table.php'] as $file) {
    $exit = Artisan::call('migrate', ['--database' => 'main', '--path' => 'database/migrations/'.$file, '--force' => true]);
    $out[$file] = $exit;
}
echo json_encode(['migrations' => $out]), "\n";
exit(array_sum($out) === 0 ? 0 : 1);
