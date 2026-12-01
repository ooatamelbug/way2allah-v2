<?php

use App\Domain\Admin\Models\AdminUser;
use Illuminate\Support\Facades\DB;

/*
 * php browser/seed.php <engine> phase4|phase5 — resets the disposable database to the phase's fixture and seeds the
 * browser admins: their rows in `main` (bcrypt `password`) and their roles / permissions in the scratch SQLite copy
 * var/browser.sqlite (created by serve.sh). The shared password is generated into var/browser-admin.pw (0600) and
 * never printed.
 *   phase4: conc-browser (super-admin), conc-nomirror (additem + both sections, no addmirror)
 *   phase5: conc-both (mirror permissions, edititem, delitem, both sections), conc-video (the same, video section only)
 *   phase6c: fixture p6c, conc-browser (super-admin) and conc-nomirror
 *   http: fixture p5 unchanged (the HTTP lab, http/), conc-super (super-admin) and two independent editors conc-both /
 *         conc-both2 (additem, the mirror and item permissions, both sections)
 *   rehearsal: the large legacy fixture p1L (no family) and the http admins — the migration / rollback rehearsal
 */

require dirname(__DIR__).'/lib/boot.php';

[$self, $engine, $phase] = $argv + [null, 'my57', 'phase5'];
$var = dirname(__DIR__).'/var';
if (! is_file("{$var}/browser.sqlite")) {
    conc_refuse('no var/browser.sqlite — start browser/serve.sh once first');
}
passthru('php '.escapeshellarg(dirname(__DIR__).'/lib/sql.php').' '.escapeshellarg((string) $engine).' reset '.match ($phase) {
    'phase4' => 'p4', 'phase6c' => 'p6c', 'rehearsal' => 'p1L', default => 'p5'
}, $code);
if ($code !== 0) {
    exit($code);
}
conc_boot((string) $engine);
config(['database.connections.sqlite.database' => "{$var}/browser.sqlite", 'database.default' => 'sqlite']);
DB::purge('sqlite');
if (! is_file("{$var}/browser-admin.pw")) {
    umask(077);
    file_put_contents("{$var}/browser-admin.pw", bin2hex(random_bytes(12))."\n");
}
$hash = password_hash(trim((string) file_get_contents("{$var}/browser-admin.pw")), PASSWORD_BCRYPT);
$main = DB::connection('main');
$main->statement("SET SESSION sql_mode = ''");
$mirrorKeys = ['khotab.addmirror', 'khotab.editmirror', 'khotab.delmirror', 'khotab.edititem', 'khotab.delitem'];
$editor = ['super' => false, 'perms' => ['khotab.additem', ...$mirrorKeys, 'khotab.media_video', 'khotab.media_audio']];
$admins = in_array($phase, ['http', 'rehearsal'], true) ? ['conc-super' => ['super' => true, 'perms' => []], 'conc-both' => $editor, 'conc-both2' => $editor] : (in_array($phase, ['phase4', 'phase6c'], true)
    ? ['conc-browser' => ['super' => true, 'perms' => []], 'conc-nomirror' => ['super' => false, 'perms' => ['khotab.additem', 'khotab.media_video', 'khotab.media_audio']]]
    : ['conc-both' => ['super' => false, 'perms' => [...$mirrorKeys, 'khotab.media_video', 'khotab.media_audio']],
        'conc-video' => ['super' => false, 'perms' => [...$mirrorKeys, 'khotab.media_video']]]);
$ids = [];
foreach ($admins as $aid => $spec) {
    $main->table('nuke_authors')->where('aid', $aid)->delete();
    $ids[$aid] = (int) $main->table('nuke_authors')->insertGetId(['aid' => $aid, 'name' => $aid, 'password' => $hash, 'pwd' => '', 'radminsuper' => $spec['super'] ? 1 : 0]);
    $admin = AdminUser::on('main')->findOrFail($ids[$aid]);
    $admin->syncRoles($spec['super'] ? ['super-admin'] : []);   // the copy may hold assignments of a local admin with this id
    $admin->syncPermissions($spec['perms']);
}
foreach ([7 => 'محمد حسان', 8 => 'أحمد شاكر', 9 => 'إبراهيم الدويش'] as $id => $name) {
    $main->table('nuke_islamic_authors')->where('id', $id)->update(['name' => $name, 'prename' => 'الشيخ']);
}
if (in_array($phase, ['phase6c', 'http', 'rehearsal'], true)) {
    // nothing more: fixture p6c (313 authors with wrong counters, a stale group) is the repair's work
} elseif ($phase === 'phase4') {
    $main->table('nuke_islamic_groups')->where('id', 30)->update(['title' => 'مجموعة الاختبار']);
    $main->table('nuke_islamic_series')->where('id', 40)->update(['title' => 'سلسلة الاختبار']);
} else {
    // Family 1: 501 (video), 502 (AUDIO — disabled under the demo restriction, invisible to conc-video), 503 (hidden).
    foreach ([501 => 'خطبة الجمعة: فضل العلم', 502 => 'خطبة الجمعة: فضل العلم (صوت)', 503 => 'خطبة الجمعة: فضل العلم — نسخة الشيخ إبراهيم', 101 => 'درس قديم بلا عائلة'] as $id => $title) {
        $main->table('nuke_islamic_khotab')->where('id', $id)->update(['title' => $title]);
    }
    $main->table('nuke_islamic_khotab')->where('id', 502)->update(['vedio' => 0]);
    $main->table('nuke_islamic_khotab')->where('id', 503)->update(['hidden' => 1]);
    $main->statement('UPDATE nuke_islamic_authors a SET vedio = (SELECT COUNT(*) FROM nuke_islamic_khotab k WHERE k.author = a.id AND k.vedio = 1), audio = (SELECT COUNT(*) FROM nuke_islamic_khotab k WHERE k.author = a.id AND k.vedio <> 1)');
    // Author 9 already has this link (on 301): the conflict of the browser run.
    $main->table('nuke_islamic_mirror')->insert(['id' => 901, 'khid' => 301, 'link' => 'https://archive.org/download/conc/dup9.mp4', 'comment' => '', 'linksize' => 0, 'time' => 1, 'vedio' => 1, 'backupme' => 0]);
    $main->table('nuke_islamic_khotab')->where('id', 301)->update(['mirror' => 1]);
    $main->table('nuke_islamic_mirror')->insert(['id' => 902, 'khid' => 501, 'link' => 'https://archive.org/download/conc/501-old.mp4', 'comment' => 'قديمة', 'linksize' => 0, 'time' => 1, 'vedio' => 1, 'backupme' => 0]);
    $main->table('nuke_islamic_khotab')->where('id', 501)->update(['mirror' => 1]);
}
echo json_encode(['phase' => $phase, 'admins' => $ids]), "\n";
