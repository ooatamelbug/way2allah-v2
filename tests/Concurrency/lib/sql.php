<?php

/*
 * php lib/sql.php <engine> reset [p4|p5|p6c|p1|p1L|p3]      — empty every harness table, load a fixture
 * php lib/sql.php <engine> query "<SQL>"                       — one statement, JSON rows (or affected count)
 * php lib/sql.php <engine> blocker <secs> "<SQL;…>" ["<SQL;…>"] — a transaction: statements, sleep, statements, commit
 * Always as the disposable user on the disposable database (lib/env.php); never prints credentials.
 */

require_once __DIR__.'/env.php';

[$self, $engine, $cmd] = $argv + [null, null, null];
$pdo = conc_pdo(conc_env((string) $engine));
$split = fn (string $sql) => array_filter(array_map('trim', explode(';', $sql)));

if ($cmd === 'query') {
    $st = $pdo->query($argv[3]);
    echo json_encode($st->columnCount() ? $st->fetchAll() : ['affected' => $st->rowCount()], JSON_UNESCAPED_UNICODE), "\n";
    exit;
}

if ($cmd === 'blocker') {
    $t0 = microtime(true);
    try {
        $pdo->beginTransaction();
        foreach ($split($argv[4]) as $q) {
            $pdo->query($q)->fetchAll();
        }
        usleep((int) ((float) $argv[3] * 1e6));
        foreach ($split($argv[5] ?? '') as $q) {
            $pdo->query($q)->fetchAll();
        }
        $pdo->commit();
        echo json_encode(['ok' => true, 'ms' => round((microtime(true) - $t0) * 1000)]), "\n";
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 200)]), "\n";
    }
    exit;
}

if ($cmd !== 'reset') {
    conc_refuse("unknown command '{$cmd}'");
}

$fixture = $argv[3] ?? 'p4';
$pdo->exec("SET SESSION sql_mode = ''");
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (array_diff($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN), ['migrations', 'w2a_concurrency_marker']) as $t) {
    $pdo->exec("TRUNCATE TABLE `{$t}`");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
$pdo->exec("INSERT INTO nuke_authors (aid, name, pwd, radminsuper) VALUES ('conc-admin', 'conc', 'x', 1)");

// Authors 7, 8, 9 and 20–29; groups 30 (author 7) / 31 (author 8); series 40 (author 7) / 41 (author 8, group 31).
$a = [];
foreach (array_merge([7, 8, 9], range(20, 29)) as $id) {
    $a[] = "({$id}, 'a{$id}', '', 0, 0, 0)";
}
$pdo->exec('INSERT INTO nuke_islamic_authors (id, name, prename, vedio, audio, hidden) VALUES '.implode(',', $a));
$restored = in_array($fixture, ['p1', 'p1L'], true);
$pdo->exec("INSERT INTO nuke_islamic_groups (id, author_id, title, vedio, hidden, channel_id, count) VALUES (30, 7, 'g30', 1, 0, 0, 0), (31, 8, 'g31', 1, 0, 0, 0)"
    .($restored ? ", (32, 7, 'g32', 1, 0, 0, 0)" : ''));
// Restored Phase 1 / 1B / 1C fixtures (p1, p1L): series 40 sits in group 30 (detach, series edit, group delete), as the
// lost harness had it; series 43 is a second series of group 30 (S6). The other fixtures keep series 40 without a group.
$pdo->exec('INSERT INTO nuke_islamic_series (id, author_id, group_id, title, vedio, hidden, channel_id, count, lastupdate) VALUES (40, 7, '.($restored ? 30 : 0).", 's40', 1, 0, 0, 0, 1), (41, 8, 31, 's41', 1, 0, 0, 0, 1)"
    .($restored ? ", (43, 7, 30, 's43', 1, 0, 0, 0, 1)" : ''));

// Historical materials: 101 (author 7), 201 / 202 (author 8, group 31, series 41), 301 (author 9).
$rows = [[101, 7, 0, 0], [201, 8, 41, 31], [202, 8, 41, 31], [301, 9, 0, 0]];
if ($restored) {
    // 111–113 (series 40), 121–122 (group 30, no series), 131–132 (series 43), 211 (author 8, no container).
    foreach ([[111, 7, 40, 30], [112, 7, 40, 30], [113, 7, 40, 30], [121, 7, 0, 30], [122, 7, 0, 30], [131, 7, 43, 30], [132, 7, 43, 30], [211, 8, 0, 0]] as $r) {
        $rows[] = $r;
    }
}
if ($fixture === 'p5' || $fixture === 'p3') {
    // Family 1 (multi-author creation of 501): 501 (author 7), 502 (8), 503 (9).
    // Family 2 (the maximum, 11 members): 601 (author 7), 602–611 (authors 20–29).
    foreach ([[501, 7], [502, 8], [503, 9]] as [$id, $au]) {
        $rows[] = [$id, $au, 0, 0];
    }
    foreach (array_merge([7], range(20, 29)) as $i => $au) {
        $rows[] = [601 + $i, $au, 0, 0];
    }
}
if ($fixture === 'p3') {
    // Family 3 (two members, FC2): 521 (author 20), 522 (author 21).
    $rows[] = [521, 20, 0, 0];
    $rows[] = [522, 21, 0, 0];
}
// Every fixture material is in category 5: the insert trigger fills khotab_category_index, which the invariants check.
$values = [];
foreach ($rows as [$id, $au, $se, $g]) {
    $values[] = "({$id}, 'm{$id}', {$au}, 'https://archive.org/download/conc/{$id}.mp4', 1000, ".(1700000000 + $id).", {$se}, {$g}, 1, 0, 0, '|5|', 0)";
}
$pdo->exec('INSERT INTO nuke_islamic_khotab (id, title, author, link, linksize, time, ser_id, group_id, vedio, mirror, location_id, cat, hidden) VALUES '.implode(',', $values));
$pdo->exec('UPDATE nuke_islamic_series SET count = 2 WHERE id = 41');
$pdo->exec('UPDATE nuke_islamic_groups SET count = 2 WHERE id = 31');
// An existing mirror of author 8 (on 201): the duplicate target of several scenarios.
$pdo->exec("INSERT INTO nuke_islamic_mirror (id, khid, link, comment, linksize, time, vedio, backupme) VALUES (900, 201, 'https://archive.org/download/conc/taken.mp4', '', 0, 1, 1, 0)");
$pdo->exec('UPDATE nuke_islamic_khotab SET mirror = 1 WHERE id = 201');
if ($restored) {
    // Mirrors 910 (on 111) and 911 (on 112): the opposite mirror moves (S8) and the mirror moves of V1 / V2.
    $pdo->exec("INSERT INTO nuke_islamic_mirror (id, khid, link, comment, linksize, time, vedio, backupme) VALUES (910, 111, 'https://archive.org/download/conc/m910.mp4', '', 0, 1, 1, 0), (911, 112, 'https://archive.org/download/conc/m911.mp4', '', 0, 1, 1, 0)");
    $pdo->exec('UPDATE nuke_islamic_khotab SET mirror = 1 WHERE id IN (111, 112)');
    $pdo->exec("INSERT INTO nuke_islamic_locations (id, title, hidden, type, count) VALUES (1, 'l1', 0, '', 0), (2, 'l2', 0, '', 0)");
}
if ($fixture === 'p1L') {
    // The Phase 1B / 1C large fixture: group 30 with 5,000 more materials (3,000 in series 40, 2,000 without a series)
    // and 100,000 filler materials of authors 20–29 outside every container — about 105k rows.
    $pdo->exec('DROP TABLE IF EXISTS conc_digits, conc_n');
    $pdo->exec('CREATE TABLE conc_digits (d TINYINT NOT NULL) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO conc_digits VALUES (0), (1), (2), (3), (4), (5), (6), (7), (8), (9)');
    $pdo->exec('CREATE TABLE conc_n (n INT NOT NULL PRIMARY KEY) ENGINE=InnoDB');
    $pdo->exec('INSERT INTO conc_n SELECT a.d + 10 * b.d + 100 * c.d + 1000 * e.d + 10000 * f.d FROM conc_digits a, conc_digits b, conc_digits c, conc_digits e, conc_digits f');
    $cols = 'INSERT INTO nuke_islamic_khotab (id, title, author, link, linksize, time, ser_id, group_id, vedio, mirror, location_id, cat, hidden, channel_id) ';
    $pdo->exec($cols."SELECT 20000 + n, CONCAT('g', n), 7, CONCAT('https://archive.org/download/conc/g', n, '.mp4'), 1, 1700020000 + n, IF(n < 3000, 40, 0), 30, 1, 0, 0, '', 0, 0 FROM conc_n WHERE n < 5000");
    $pdo->exec($cols."SELECT 100000 + n, CONCAT('f', n), 20 + n MOD 10, CONCAT('https://archive.org/download/conc/f', n, '.mp4'), 1, 1700100000 + n, 0, 0, n MOD 2, 0, 0, '', 0, 0 FROM conc_n");
    $pdo->exec('DROP TABLE conc_digits, conc_n');
}

if ($fixture === 'p6c') {
    // Phase 6C: 300 more authors (1000–1299), three materials each, every counter wrong; a stale group for phase 2.
    $authors = [];
    $items = [];
    for ($a = 1000; $a < 1300; $a++) {
        $authors[] = "({$a}, 'a{$a}', '', 99, 99, 0)";
        for ($k = 0; $k < 3; $k++) {
            $id = 10000 + ($a - 1000) * 3 + $k;
            $items[] = "({$id}, 'm{$id}', {$a}, 'https://archive.org/download/conc/{$id}.mp4', 1, ".(1700000000 + $id).', 0, 0, '.($k === 2 ? 0 : 1).", 0, 0, '', 0)";
        }
    }
    $pdo->exec('INSERT INTO nuke_islamic_authors (id, name, prename, vedio, audio, hidden) VALUES '.implode(',', $authors));
    $pdo->exec('INSERT INTO nuke_islamic_khotab (id, title, author, link, linksize, time, ser_id, group_id, vedio, mirror, location_id, cat, hidden) VALUES '.implode(',', $items));
    // author 7's group 30 holds author 8's material through author 8's series 42 (no group): only phase 2 can fix it
    $pdo->exec("INSERT INTO nuke_islamic_series (id, author_id, group_id, title, vedio, hidden, channel_id, count, lastupdate) VALUES (42, 8, 0, 's42', 1, 0, 0, 1, 1)");
    $pdo->exec("INSERT INTO nuke_islamic_khotab (id, title, author, link, linksize, time, ser_id, group_id, vedio, mirror, location_id, cat, hidden) VALUES (401, 'm401', 8, 'https://archive.org/download/conc/401.mp4', 1, 1700000401, 42, 30, 1, 0, 0, '', 0)");
    $pdo->exec('UPDATE nuke_islamic_groups SET count = 1 WHERE id = 30');
    $pdo->exec('UPDATE nuke_islamic_authors SET vedio = 77 WHERE id IN (7, 8, 9)');
    echo json_encode(['ok' => true, 'fixture' => $fixture]), "\n";
    exit;
}
if ($fixture === 'p5' || $fixture === 'p3') {
    $pdo->exec('INSERT INTO khotab_material_families (id, primary_khotab_id, created_by_admin_id, created_at) VALUES (1, 501, 1, 1700000000), (2, 601, 1, 1700000000)'
        .($fixture === 'p3' ? ', (3, 521, 1, 1700000000)' : ''));
    $members = [];
    foreach ([501 => 7, 502 => 8, 503 => 9] as $id => $au) {
        $members[] = '(1, '.$id.', '.($id - 501).', '.(1700000000 + $id).", {$au}, 1700000000)";
    }
    foreach (array_merge([7], range(20, 29)) as $i => $au) {
        $members[] = '(2, '.(601 + $i).", {$i}, ".(1700000000 + 601 + $i).", {$au}, 1700000000)";
    }
    if ($fixture === 'p3') {
        $members[] = '(3, 521, 0, 1700000521, 20, 1700000000)';
        $members[] = '(3, 522, 1, 1700000522, 21, 1700000000)';
    }
    $pdo->exec('INSERT INTO khotab_material_family_members (family_id, khotab_id, position, material_time, author_id_at_creation, created_at) VALUES '.implode(',', $members));
}
// Container and author counters consistent with the materials (the invariants check them after every scenario).
$pdo->exec('UPDATE nuke_islamic_series s SET count = (SELECT COUNT(*) FROM nuke_islamic_khotab k WHERE k.ser_id = s.id)');
$pdo->exec('UPDATE nuke_islamic_groups g SET count = (SELECT COUNT(*) FROM nuke_islamic_khotab k WHERE k.group_id = g.id)');
$pdo->exec('UPDATE nuke_islamic_authors a SET vedio = (SELECT COUNT(*) FROM nuke_islamic_khotab k WHERE k.author = a.id AND k.vedio = 1), audio = (SELECT COUNT(*) FROM nuke_islamic_khotab k WHERE k.author = a.id AND k.vedio <> 1)');
echo json_encode(['ok' => true, 'fixture' => $fixture]), "\n";
