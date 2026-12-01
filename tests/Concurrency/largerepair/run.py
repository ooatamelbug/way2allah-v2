#!/usr/bin/env python3
"""Large-data counter repair (final verification §6) — the Phase 1C real-data verification reconstructed (design §20.2):
a copy of the real `nuke_islamic_authors`, `_series`, `_groups` and `_khotab` rows of the local `olddb` (read-only dump,
--single-transaction, data only) loaded into the disposable database of <engine>.

    python3 largerepair/run.py <my57|maria> <dump.sql>     (the lab must be up: http/up.sh <engine>, default budget)

1. reference — the approved D22 action in ONE uninterrupted call (worker, no budget): the final state's checksums;
2. reload, then the NEW UX through the real HTTP lab: one explicit start, sequential steps at the default 25 s budget,
   with a lost response (client gives up mid-step and asks again) and a pause (the page closed, then continued);
   per request: duration, outcome, reported progress (checked against the run's own cursor), unrelated-operation latency
   measured during one step from another session;
3. reload, then the same slices through the worker (memory, statements, lock hold per slice);
the final state of 2 and 3 is compared with 1. Nothing is optimized; no index is added; no timeout is raised."""
import hashlib
import json
import os
import subprocess
import sys
import threading
import time

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
ENGINE, DUMP = sys.argv[1], sys.argv[2]
os.environ['W2A_CONC_ENGINE'] = ENGINE
sys.path.insert(0, os.path.join(ROOT, 'lib'))
sys.path.insert(0, os.path.join(ROOT, 'http'))
import conc  # noqa: E402
from conc import n, q, done, start  # noqa: E402
from client import Session  # noqa: E402

TABLES = ['nuke_islamic_authors', 'nuke_islamic_series', 'nuke_islamic_groups', 'nuke_islamic_khotab']
out = {}


def load():
    # the seeded admins (browser/seed.php <engine> http, run once before) stay; every table the run touches is emptied
    for t in TABLES + ['nuke_islamic_mirror', 'khotab_category_index', 'admin_audit_log', 'khotab_material_family_members', 'khotab_material_families']:
        q(f'delete from {t}')
    cfg = json.load(open(os.path.join(ROOT, 'var', f'{ENGINE}.json')))
    client = 'mariadb' if ENGINE == 'maria' else 'mysql'
    pw = 'MARIADB_ROOT_PASSWORD' if ENGINE == 'maria' else 'MYSQL_ROOT_PASSWORD'
    t0 = time.time()
    with open(DUMP) as fh:
        subprocess.run(['docker', 'exec', '-i', cfg['container'], 'sh', '-c', f'{client} -uroot -p"${pw}" w2a_conc 2>/dev/null'], stdin=fh, check=True)
    return round(time.time() - t0)


def state():
    parts = [q('select id, vedio, audio from nuke_islamic_authors order by id'), q('select id, count, group_id from nuke_islamic_series order by id'),
             q('select id, count from nuke_islamic_groups order by id'), q('select id, ser_id, group_id, channel_id from nuke_islamic_khotab order by id')]
    return [hashlib.sha256(json.dumps(p).encode()).hexdigest()[:16] for p in parts]


def sizes():
    return {t: n(f'select count(*) n from {t}') for t in TABLES}


def wrong():
    return {'authors': n('select count(*) n from nuke_islamic_authors a where a.vedio <> (select count(*) from nuke_islamic_khotab k where k.author = a.id and k.vedio = 1)'),
            'groups': n('select count(*) n from nuke_islamic_groups g where g.count <> (select count(*) from nuke_islamic_khotab k where k.group_id = g.id)')}


# 1. reference
subprocess.run(['php', os.path.join(ROOT, 'browser', 'seed.php'), ENGINE, 'http'], check=True, capture_output=True)
out['load_seconds'] = load()
out['dataset'] = sizes()
out['wrong_before'] = wrong()
before = state()
r = done(start('sweep-step', {}))
out['reference'] = {'ok': r['ok'], 'ms': r['ms'], 'peak_mb': r['peak_mb'], 'transactions': r['attempts'], 'complete': (r['result'] or {}).get('complete'), 'failed': (r['result'] or {}).get('failed')}
reference = state()
out['reference_changed_state'] = reference != before

# 2. the new UX through the real HTTP lab
load()
assert state() == before
s, other = Session().login('conc-super'), Session().login('conc-both')
s.post('/admincp/khotab/main/video/repair-counts', {})
page = s.get('/admincp/khotab/main/video/repair-counts')
import re  # noqa: E402
run = re.search(r'"run_id":"([A-Za-z0-9]+)"', page.body).group(1)
s.rc = re.search(r'value="([^"]+)" data-rc-token', page.body).group(1)
step = lambda seq, timeout=900: s.request('POST', '/admincp/khotab/main/video/repair-counts/step', json_body={'run_id': run, 'seq': seq}, headers={'X-CSRF-TOKEN': s.rc}, timeout=timeout)  # noqa: E731
requests, seq, unrelated, lost_done, paused_done = [], 0, None, False, False
t_run = time.time()
while True:
    if seq == 3 and not lost_done:   # a lost response: the client gives up after 2 s and asks for the same step again
        lost = step(seq, timeout=2)
        lost_done = True
        requests.append({'seq': seq, 'status': lost.status, 'ms': lost.ms, 'outcome': 'client gave up (lost response)'})
        time.sleep(1)
        continue
    if seq == 5 and not paused_done:  # the page closed for 20 s, then continued: nothing runs meanwhile
        audit = n("select count(*) n from admin_audit_log where action = 'repair_counts'")
        time.sleep(20)
        paused_done = True
        requests.append({'seq': seq, 'outcome': 'paused 20 s', 'audit_unchanged': n("select count(*) n from admin_audit_log where action = 'repair_counts'") == audit})
    box = {}
    if seq == 2 and unrelated is None:   # an unrelated operation from another admin while a step runs
        def unrelated_op():
            time.sleep(5)
            item = n('select max(id) n from nuke_islamic_khotab where author = (select max(id) from nuke_islamic_authors)')
            other.get(f'/admincp/mirrors/khotab/items/{item}')
            r2 = other.post(f'/admincp/mirrors/khotab/items/{item}', {'link': 'https://archive.org/download/conc/large-unrelated.mp4', 'vedio': '1'})
            box['r'] = {'item': item, 'status': r2.status, 'ms': r2.ms}
        th = threading.Thread(target=unrelated_op)
        th.start()
    r = step(seq)
    b = r.json() or {}
    if box or seq == 2:
        th.join()
        unrelated = box.get('r')
    cursor = None
    requests.append({'seq': seq, 'status': r.status, 'ms': r.ms, 'outcome': b.get('outcome'), 'phase': b.get('phase'), 'processed': b.get('processed'),
                     'remaining': b.get('remaining'), 'total': b.get('total'), 'reconciliation': b.get('reconciliation')})
    if b.get('outcome') == 'busy':
        time.sleep(2)
        continue
    seq = b.get('seq', seq)
    if b.get('status') in ('complete', 'complete_with_failures', 'uncertain', None) or r.status not in (200, 409):
        final = b
        break
out['http_run'] = {'seconds': round(time.time() - t_run), 'requests': requests, 'executed': sum(1 for x in requests if x.get('outcome') == 'executed'),
                   'max_request_ms': max(x.get('ms', 0) for x in requests), 'final_status': final.get('status'), 'failed': final.get('failed'),
                   'reconciliation': final.get('reconciliation'), 'unrelated_operation': unrelated,
                   'progress_consistent': all((x.get('processed') or 0) + (x.get('remaining') or 0) == x.get('total') for x in requests if x.get('outcome') == 'executed' and x.get('phase') == 1)}
out['http_run_state_equals_reference'] = state() == reference

# 3. the same slices through the worker: memory, statements, lock hold per slice
load()
slices, progress = [], None
t0 = time.time()
while True:
    r = done(start('sweep-step', {'progress': progress, 'budget': 25}))
    slices.append({'ms': r['ms'], 'peak_mb': r['peak_mb'], 'queries': r['queries'], 'transactions': r['attempts']})
    if not r['ok'] or r['result']['complete']:
        break
    progress = r['result']['progress']
out['worker_slices'] = {'count': len(slices), 'seconds': round(time.time() - t0), 'max_ms': max(x['ms'] for x in slices), 'peak_mb': max(x['peak_mb'] for x in slices),
                        'ok': r['ok'], 'failed': r['result']['failed'] if r['ok'] else None}
out['worker_state_equals_reference'] = state() == reference
print(json.dumps(out, ensure_ascii=False, indent=1))
