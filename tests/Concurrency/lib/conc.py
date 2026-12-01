"""Shared helpers of the concurrency scenarios (D35): real admin actions in parallel PHP processes (lib/worker.php),
deterministic pauses, raw blocking transactions (lib/sql.php blocker), lock-wait observation through
information_schema.innodb_trx, and the database invariants checked after every scenario. Engine: set by run.py."""
import json
import os
import subprocess
import time

LIB = os.path.dirname(os.path.abspath(__file__))
ENGINE = os.environ.get('W2A_CONC_ENGINE', '')
U = 'https://archive.org/download/conc/'
HEAVY = ';'.join(f"insert into nuke_islamic_logs (aid, module, action, mytime) values ('conc', 'conc', 'heavy', {n})" for n in range(400))
# Interleaving points (lower-cased SQL, quotes stripped — see worker.php).
AUTHOR_LOCKED = r'^select .* from nuke_islamic_authors where id in \(\?\) order by id asc for update'
ALL_AUTHORS_LOCKED = r'^select id, title from nuke_islamic_khotab where link'           # creation: first plain read
DUP_CHECK = r'^select m\.id, m\.khid from nuke_islamic_mirror as m inner join'            # mirror paths: first plain read


def php(*args, env=None):
    return subprocess.run(['php', *args], cwd=LIB, capture_output=True, text=True, env=env)


def q(sql):
    out = php('sql.php', ENGINE, 'query', sql)
    if out.returncode != 0:
        raise RuntimeError('sql failed: ' + (out.stderr or out.stdout)[-300:])
    return json.loads(out.stdout.strip() or 'null')


def n(sql):
    return int(list(q(sql)[0].values())[0])


def reset(fixture='p4'):
    out = php('sql.php', ENGINE, 'reset', fixture)
    assert '"ok":true' in out.stdout, out.stderr or out.stdout


def start(op, args, pause=None, secs=0, delay=0.0, auth='all'):
    time.sleep(delay)
    env = dict(os.environ, W2A_CONC_AUTH=auth)
    return subprocess.Popen(['php', 'worker.php', ENGINE, op, json.dumps(args)] + ([pause, str(secs)] if pause else []), cwd=LIB,
                            stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True, env=env)


def blocker(secs, sql, after=''):
    return subprocess.Popen(['php', 'sql.php', ENGINE, 'blocker', str(secs), sql, after], cwd=LIB,
                            stdout=subprocess.PIPE, stderr=subprocess.PIPE, text=True)


def done(p):
    out, err = p.communicate(timeout=600)
    try:
        return json.loads(out.strip().splitlines()[-1])
    except Exception:
        return {'ok': False, 'error': 'worker crashed: ' + (err or out)[-400:]}


def waits(procs, seconds=15.0):
    """Peak number of InnoDB transactions in LOCK WAIT while the processes run — proof that the race really happened."""
    peak, t0 = 0, time.time()
    while time.time() - t0 < seconds and any(p.poll() is None for p in procs):
        peak = max(peak, n("select count(*) n from information_schema.innodb_trx where trx_state = 'LOCK WAIT'"))
        time.sleep(0.15)
    return peak


def brief(r):
    return {k: r.get(k) for k in ('ok', 'error', 'attempts', 'ms', 'lock_hold_ms', 'queries', 'paused')}


def mirrors_of(khid):
    return [r['link'] for r in q(f"select link from nuke_islamic_mirror where khid = {khid} order by id")]


def created(link):
    return [int(r['id']) for r in q(f"select id from nuke_islamic_khotab where link = '{link}' order by id")]


def mir(name, vedio=1):
    return {'link': U + name + '.mp4', 'comment': 'c ' + name, 'linksize_mb': '1', 'vedio': vedio}


def inv(allow_orphans=0, allow_dup_per_author=False, strict_containers=False):
    """After every scenario: each material's `mirror` counter equals its real mirrors; no orphan mirror (beyond those a
    scenario's own material delete leaves, D18); no empty family; no member without its family; no member whose material
    disagrees with its identity; exactly one audit pair per mirror; author counters exact; and — the per-author duplicate
    rule — no author with the same link twice (a reassignment may legitimately create one; the scenario says so)."""
    out = {
        'counter_off': n("select count(*) n from nuke_islamic_khotab k where k.mirror <> (select count(*) from nuke_islamic_mirror m where m.khid = k.id)"),
        'orphan_mirrors': max(0, n("select count(*) n from nuke_islamic_mirror m where not exists (select 1 from nuke_islamic_khotab k where k.id = m.khid)") - allow_orphans),
        'empty_families': n("select count(*) n from khotab_material_families f where not exists (select 1 from khotab_material_family_members m where m.family_id = f.id)"),
        'dangling_members': n("select count(*) n from khotab_material_family_members m where not exists (select 1 from khotab_material_families f where f.id = m.family_id)"),
        'identity_mismatch': n("select count(*) n from khotab_material_family_members m join nuke_islamic_khotab k on k.id = m.khotab_id where k.time <> m.material_time"),
        # fixture mirrors (900, 910, 911; seeded without audit) carry time = 1, every real one a real timestamp
        'audit_pairs_off': n("select count(*) n from nuke_islamic_mirror m where m.time > 1 and (select count(*) from admin_audit_log a where a.action = 'add_mirror' and a.entity_type = 'mirror' and a.entity_id = m.id) <> 1"),
        'audit_item_rows_off': abs(n("select count(*) n from admin_audit_log where action = 'add_mirror' and entity_type = 'item'") - n("select count(*) n from nuke_islamic_mirror where time > 1")),
        'author_counter_off': n("select count(*) n from nuke_islamic_authors a where a.vedio <> (select count(*) from nuke_islamic_khotab k where k.author = a.id and k.vedio = 1)"),
        'series_count_off': n("select count(*) n from nuke_islamic_series s where s.count <> (select count(*) from nuke_islamic_khotab k where k.ser_id = s.id)"),
        'group_count_off': n("select count(*) n from nuke_islamic_groups g where g.count <> (select count(*) from nuke_islamic_khotab k where k.group_id = g.id)"),
        'bulk_audit_off': n("select count(*) n from admin_audit_log b where b.action = 'bulk_del_item' and json_length(json_extract(b.metadata, '$.deleted_ids')) <> "
                            "(select count(*) from admin_audit_log d where d.action = 'del_item' and json_unquote(json_extract(d.metadata, '$.bulk_id')) = json_unquote(json_extract(b.metadata, '$.bulk_id')))"),
    }
    # D39 — the category index follows the materials: no row of a missing material, and every material's rows equal
    # the numeric entries of its `cat` (the fixtures use single-entry lists such as '|5|', or none).
    out['category_orphans'] = n("select count(*) n from khotab_category_index c where not exists (select 1 from nuke_islamic_khotab k where k.id = c.khotab_id)")
    out['category_index_off'] = n("select count(*) n from nuke_islamic_khotab k where (select count(*) from khotab_category_index c where c.khotab_id = k.id) <> "
                                  "(case when trim(both '|' from coalesce(k.cat, '')) regexp '^[0-9]+$' then 1 else 0 end)")
    if strict_containers:   # the restored Phase 1 / 1B / 1C matrices (§19.7, §20.7)
        out['material_missing_group'] = n("select count(*) n from nuke_islamic_khotab k where k.group_id > 0 and not exists (select 1 from nuke_islamic_groups g where g.id = k.group_id)")
        out['series_missing_group'] = n("select count(*) n from nuke_islamic_series s where s.group_id > 0 and not exists (select 1 from nuke_islamic_groups g where g.id = s.group_id)")
        out['material_missing_series'] = n("select count(*) n from nuke_islamic_khotab k where k.ser_id > 0 and not exists (select 1 from nuke_islamic_series s where s.id = k.ser_id)")
        out['material_outside_series_group'] = n("select count(*) n from nuke_islamic_khotab k join nuke_islamic_series s on s.id = k.ser_id where k.group_id <> s.group_id")
    if not allow_dup_per_author:
        out['dup_per_author'] = n("select count(*) n from (select k.author, m.link from nuke_islamic_mirror m join nuke_islamic_khotab k on k.id = m.khid group by k.author, m.link having count(*) > 1) x")
    return out


def verdict(ok, *runs, allow_orphans=0, allow_dup_per_author=False, strict_containers=False, ignore=(), **more):
    # `ignore`: an invariant a scenario documents as legacy behaviour (e.g. OLD's detach never recounts the group)
    i = {k: v for k, v in inv(allow_orphans, allow_dup_per_author, strict_containers).items() if k not in ignore}
    return {'runs': [brief(r) for r in runs], 'invariants': i, **more, 'pass': bool(ok) and all(v == 0 for v in i.values())}


def latest_deadlock():
    """The LATEST DETECTED DEADLOCK section of SHOW ENGINE INNODB STATUS (empty when none since the server started):
    a forced-deadlock scenario compares it before and after to prove that InnoDB really chose a victim."""
    status = q('show engine innodb status')[0]['Status']
    if 'LATEST DETECTED DEADLOCK' not in status:
        return ''
    return status.split('LATEST DETECTED DEADLOCK', 1)[1].split('TRANSACTIONS', 1)[0][:4000]
