"""Real HTTP concurrency (final verification §4 and D38) through the whole Laravel application — routing, middleware,
authentication, authorization, sessions, CSRF, the file cache — served by the lab (http/up.sh): Apache prefork +
mod_fcgid + php-cgi, one PHP process per concurrent request. Every scenario resets the disposable database
(browser/seed.php http: fixture p5 and the admins), logs its browser sessions in, and checks the database invariants
afterwards. Races are made deterministic with the lab's X-Conc-Pause header (the first request sleeps inside its
transaction, holding its locks) and proven by LOCK WAIT observation; the atomic claims are proven by their outcomes.

    python3 http/scenarios.py <my57|maria> [scenario ...]          (W2A_CONC_HTTP_BASE: default the fcgid port 18091)
"""
import json
import os
import re
import subprocess
import sys
import threading
import time

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
if len(sys.argv) < 2 or sys.argv[1] not in ('my57', 'maria'):
    sys.exit(__doc__)
os.environ['W2A_CONC_ENGINE'] = sys.argv[1]
sys.path.insert(0, os.path.join(ROOT, 'lib'))
sys.path.insert(0, HERE)
import conc  # noqa: E402
from conc import n, q, verdict, U, AUTHOR_LOCKED, ALL_AUTHORS_LOCKED, DUP_CHECK  # noqa: E402
from client import Session, parallel, later, BASE  # noqa: E402

RUN_KEY = 'khotab-repair-sweep:run:'


def reset():
    out = subprocess.run(['php', os.path.join(ROOT, 'browser', 'seed.php'), sys.argv[1], 'http'], capture_output=True, text=True)
    assert out.returncode == 0, out.stderr[-400:]
    subprocess.run(['docker', 'exec', 'w2a-conc-http', 'sh', '-c', 'rm -rf /app/storage/framework/cache/data/* /app/storage/framework/sessions/*'], check=True)


def watch(handles_or_threads, seconds=20.0):
    """Peak LOCK WAIT count while the requests run."""
    peak, t0 = 0, time.time()
    while time.time() - t0 < seconds and any(t.is_alive() for t in handles_or_threads):
        peak = max(peak, n("select count(*) n from information_schema.innodb_trx where trx_state = 'LOCK WAIT'"))
        time.sleep(0.15)
    return peak


def threaded(*calls):
    """Starts each (delay, callable) in its own thread; returns (threads, results list)."""
    out = [None] * len(calls)

    def run(i, d, c):
        time.sleep(d)
        out[i] = c()
    ts = [threading.Thread(target=run, args=(i, d, c)) for i, (d, c) in enumerate(calls)]
    for t in ts:
        t.start()
    return ts, out


def join(ts):
    for t in ts:
        t.join()


def pause(regex, secs=3):
    return {'X-Conc-Pause': f'{regex}|{secs}'}


def errors_on(s, path):
    return s.get(path).body


def mirror_count(link):
    return n(f"select count(*) n from nuke_islamic_mirror where link = '{link}'")


def created(link):
    return conc.created(link)


def form_mirror(link, **more):
    return {'link': link, 'comment': '', 'linksize_mb': '', 'vedio': '1', **more}


# ───────────────────────────── mirrors and creation ─────────────────────────────
def h1():   # duplicate ordinary mirror submissions from two tabs of one browser (one session): exactly one mirror
    a = Session().login('conc-both')
    page = '/admincp/mirrors/khotab/items/101'
    a.get(page)
    data = {'link': U + 'dup.mp4', 'comment': 'x', 'vedio': '1'}
    ts, out = threaded((0, lambda: a.post(page, data, headers=pause(AUTHOR_LOCKED))), (1.0, lambda: a.post(page, data)))
    peak = watch(ts)
    join(ts)
    ok = all(r.status == 302 for r in out) and mirror_count(U + 'dup.mp4') == 1
    return verdict(ok and peak >= 1, waited=peak, responses=[repr(r) for r in out])


def h2():   # two independent admins create multi-author materials sharing author 8 and the same mirror link
    a, b = Session().login('conc-both'), Session().login('conc-both2')
    path = '/admincp/khotab/authors/{}/video/items'
    form = lambda link, extra: {'link': U + link, 'title': 'مادة مشتركة', 'size': '1', 'Location': '0', 'additional_authors[]': extra,  # noqa: E731
                                'mirrors[0][link]': U + 'shared.mp4', 'mirrors[0][vedio]': '1', 'newslist': '1'}
    a.get('/admincp/khotab/authors/7/video/items/create')
    b.get('/admincp/khotab/authors/9/video/items/create')
    ts, out = threaded((0, lambda: a.post(path.format(7), form('x.mp4', ['8']), headers=pause(ALL_AUTHORS_LOCKED))),
                       (1.0, lambda: b.post(path.format(9), form('y.mp4', ['8']))))
    peak = watch(ts)
    join(ts)
    ok = len(created(U + 'x.mp4')) == 2 and created(U + 'y.mp4') == [] and mirror_count(U + 'shared.mp4') == 2 \
        and n('select count(*) n from khotab_material_families') == 3 and out[1].status == 302 and 'create' in out[1].location
    return verdict(ok and peak >= 1, waited=peak, responses=[repr(r) for r in out])


def family_post(s, item, targets, link, headers=None):
    page = f'/admincp/mirrors/khotab/items/{item}'
    s.get(page)
    return lambda: s.post(page, {'link': link, 'comment': '', 'vedio': '1', 'family_form': '1', 'targets[]': [str(t) for t in targets]}, headers=headers)


def h3():   # overlapping family mirror insertions of the same link by two admins: one complete, the other refused entirely
    a, b = Session().login('conc-both'), Session().login('conc-both2')
    fa = family_post(a, 601, range(601, 607), U + 'L.mp4', pause(DUP_CHECK))
    fb = family_post(b, 601, range(604, 612), U + 'L.mp4')
    ts, out = threaded((0, fa), (1.0, fb))
    peak = watch(ts)
    join(ts)
    ok = mirror_count(U + 'L.mp4') == 6 and all(conc.mirrors_of(t) == [U + 'L.mp4'] for t in range(601, 607)) and all(conc.mirrors_of(t) == [] for t in range(607, 612))
    return verdict(ok and peak >= 1, waited=peak, responses=[repr(r) for r in out])


def h4():   # a family mirror insertion racing the deletion of one of its targets: refused entirely, nothing written
    a, b = Session().login('conc-both'), Session().login('conc-both2')
    a.get('/admincp/khotab/items/602/delete')
    fb = family_post(b, 601, [601, 602, 603], U + 'del.mp4')
    ts, out = threaded((0, lambda: a.post('/admincp/khotab/items/602', {}, method='DELETE', headers=pause(r'^delete from nuke_islamic_khotab'))), (1.0, fb))
    peak = watch(ts)
    join(ts)
    ok = n('select count(*) n from nuke_islamic_khotab where id = 602') == 0 and mirror_count(U + 'del.mp4') == 0 and conc.n("select count(*) n from admin_audit_log where action = 'add_mirror'") == 0
    return verdict(ok and peak >= 1, waited=peak, responses=[repr(r) for r in out])


def h5():   # a family mirror insertion racing an author reassignment that makes two targets the same author: refused
    a, b = Session().login('conc-super'), Session().login('conc-both2')
    a.get('/admincp/khotab/items/602/move')
    fb = family_post(b, 601, [601, 602], U + 'same-author.mp4')
    ts, out = threaded((0, lambda: a.post('/admincp/khotab/items/602/move', {'author_id': '7', 'group_id': '0', 'ser_id': '0'}, method='PUT',
                                          headers=pause(r'^update nuke_islamic_khotab'))), (1.0, fb))
    peak = watch(ts)
    join(ts)
    ok = n('select author n from nuke_islamic_khotab where id = 602') == 7 and mirror_count(U + 'same-author.mp4') == 0
    return verdict(ok and peak >= 1, waited=peak, responses=[repr(r) for r in out])


# ───────────────────────────── bulk deletion ─────────────────────────────
def review(s, item, targets=None, scope='selected'):
    s.get(f'/admincp/khotab/items/{item}/delete')
    data = {'scope': scope}
    if targets is not None:
        data['targets[]'] = [str(t) for t in targets]
    r = s.post(f'/admincp/khotab/items/{item}/delete/review', data)
    page = s.get(f'/admincp/khotab/items/{item}/delete/review')
    m = re.search(r'name="nonce" value="([^"]+)"', page.body)
    assert m, f'no review page: {r} {page}'
    return m.group(1)


def confirm(s, item, nonce, count, headers=None):
    return lambda: s.post(f'/admincp/khotab/items/{item}/delete/family', {'nonce': nonce, 'acknowledge': '1', 'typed_count': str(count)}, method='DELETE', headers=headers)


def bulk_rows():
    return n("select count(*) n from admin_audit_log where action = 'bulk_del_item'")


def h6():   # overlapping bulk deletions by two admins: the first deletes; the second is stale and deletes nothing
    a, b = Session().login('conc-both'), Session().login('conc-both2')
    na, nb = review(a, 501, [501, 502]), review(b, 503, [502, 503])
    ts, out = threaded((0, confirm(a, 501, na, 2, pause(r'^delete from nuke_islamic_khotab'))), (1.0, confirm(b, 503, nb, 2)))
    peak = watch(ts)
    join(ts)
    left = [int(r['id']) for r in q('select id from nuke_islamic_khotab where id in (501, 502, 503) order by id')]
    stale = 'تغيّرت المواد منذ المراجعة' in b.get(out[1].location).body if out[1].location else False
    ok = left == [503] and bulk_rows() == 1 and stale
    return verdict(ok and peak >= 1, waited=peak, responses=[repr(r) for r in out], stale_message=stale)


def h7():   # one confirmation used twice at once from two tabs, then replayed; plus a stale session written back
    a = Session().login('conc-both')
    nonce = review(a, 502, [501])   # from 502's page: the route material survives, so every request reaches the claim
    # a slow request of the same session that read the session (with the pending confirmation) before the confirm
    slow = later(0, lambda: a.get('/admincp/khotab/items/502/delete', headers=pause(r'^select', 4)))
    time.sleep(1.0)
    r1, r2 = parallel(confirm(a, 502, nonce, 1), confirm(a, 502, nonce, 1))
    slow.result()   # finishes after the confirm and writes its (stale) copy of the session back
    r3 = confirm(a, 502, nonce, 1)()
    # one session's flash messages overwrite each other: the refusals are told by their target (the delete page, where
    # EXPIRED / USED are shown); the success goes to the material page
    refused = [r for r in (r1, r2, r3) if r.location.endswith('/admincp/khotab/items/502/delete')]
    last = a.get(r3.location).body if r3.location else ''
    message = 'USED' if 'تم استخدام تأكيد الحذف هذا بالفعل' in last else ('EXPIRED' if 'انتهت صلاحية تأكيد الحذف' in last else None)
    used = len(refused)
    ok = n('select count(*) n from nuke_islamic_khotab where id = 501') == 0 and bulk_rows() == 1 and n("select count(*) n from admin_audit_log where action = 'del_item'") == 1 \
        and used == 2 and message is not None
    return verdict(ok, responses=[repr(r) for r in (r1, r2, r3)], refused=used, replay_after_stale_write_back=message)


def h8():   # a confirmation made stale by another admin's edit between review and confirm: nothing deleted
    a, b = Session().login('conc-both'), Session().login('conc-super')
    nonce = review(a, 502, [502, 503])
    b.get('/admincp/khotab/items/503/edit')
    rb = b.post('/admincp/khotab/items/503', {'title': 'عنوان معدّل للاختبار', 'Location': '0'}, method='PUT')
    ra = confirm(a, 502, nonce, 2)()
    stale = 'تغيّرت المواد منذ المراجعة' in a.get(ra.location).body
    ok = rb.status == 302 and n('select count(*) n from nuke_islamic_khotab where id in (502, 503)') == 2 and bulk_rows() == 0 and stale
    return verdict(ok, responses=[repr(rb), repr(ra)], stale_message=stale)


def h8b():  # a process killed inside the bulk deletion transaction: everything rolled back; the claim says "used"
    a = Session().login('conc-both')
    before = [n('select count(*) n from nuke_islamic_khotab'), n('select count(*) n from khotab_category_index'), n('select count(*) n from admin_audit_log'),
              n('select count(*) n from khotab_material_family_members')]
    nonce = review(a, 501, [501, 502, 503], 'selected')
    killed = confirm(a, 501, nonce, 3, {'X-Conc-Kill-Sql': r'^delete from nuke_islamic_khotab where id = \? limit 1|^delete from nuke_islamic_khotab'})()
    after = [n('select count(*) n from nuke_islamic_khotab'), n('select count(*) n from khotab_category_index'), n('select count(*) n from admin_audit_log'),
             n('select count(*) n from khotab_material_family_members')]
    again = confirm(a, 501, nonce, 3)()
    text = a.get(again.location).body if again.location else ''
    refused = ('تم استخدام تأكيد الحذف هذا بالفعل' in text) or ('انتهت صلاحية تأكيد الحذف' in text)
    fresh = review(a, 501, [501, 502, 503])   # a fresh review deletes normally
    done = confirm(a, 501, fresh, 3)()
    ok = killed.status in (0, 500, 502, 503) and after == before and refused and n('select count(*) n from nuke_islamic_khotab where id in (501, 502, 503)') == 0 and bulk_rows() == 1
    return verdict(ok, responses=[repr(killed), repr(again), repr(done)], rolled_back=after == before)


# ───────────────────────────── counter repair (D38) ─────────────────────────────
def start_run(s):
    r = s.post('/admincp/khotab/main/video/repair-counts', {})
    page = s.get('/admincp/khotab/main/video/repair-counts')
    m = re.search(r'"run_id":"([A-Za-z0-9]+)"', page.body)
    assert m, f'no run: {r} {page.status}'
    s.rc = re.search(r'value="([^"]+)" data-rc-token', page.body).group(1)
    return m.group(1)


def step(s, run, seq, headers=None, timeout=600):
    return s.request('POST', '/admincp/khotab/main/video/repair-counts/step', json_body={'run_id': run, 'seq': seq},
                     headers={'X-CSRF-TOKEN': s.rc, **(headers or {})}, timeout=timeout)


def drive(s, run, seq, limit=500):
    outcomes = []
    for _ in range(limit):
        r = step(s, run, seq)
        b = r.json() or {}
        outcomes.append(b.get('outcome'))
        if r.status == 409 and b.get('outcome') == 'busy':
            time.sleep(1)
            continue
        if b.get('seq') is None:
            return outcomes, b, r
        seq = b['seq']
        if b.get('status') in ('complete', 'complete_with_failures', 'uncertain'):
            return outcomes, b, r
    return outcomes, b, r


def skew():
    q('update nuke_islamic_authors set vedio = vedio + 50')
    q('update nuke_islamic_groups set count = count + 7')


def counters_exact():
    i = conc.inv()
    return i['author_counter_off'] == 0 and i['series_count_off'] == 0 and i['group_count_off'] == 0


def h9():   # three tabs send the same continuation at once: exactly one executes; the run then completes exactly
    skew()
    a = Session().login('conc-super')
    run = start_run(a)
    ts, out = threaded((0, lambda: step(a, run, 0, pause(r'^update nuke_islamic_authors', 3))), (1.0, lambda: step(a, run, 0)), (1.2, lambda: step(a, run, 0)))
    join(ts)
    outcomes = sorted((r.json() or {}).get('outcome', str(r.status)) for r in out)
    rest, last, _ = drive(a, run, 1)
    ok = outcomes == ['busy', 'busy', 'executed'] and last.get('status') == 'complete' and counters_exact()
    return verdict(ok, simultaneous=outcomes, steps=len(rest), final=last.get('status'))


def h9b():  # a second admin's independent session and run at the same moment: one step at a time application-wide
    skew()
    a, b = Session().login('conc-super'), Session().login('conc-super')
    ra, rb = start_run(a), start_run(b)
    ts, out = threaded((0, lambda: step(a, ra, 0, pause(r'^update nuke_islamic_authors', 3))), (1.0, lambda: step(b, rb, 0)))
    join(ts)
    first = [(r.json() or {}).get('outcome') for r in out]
    _, la, _ = drive(a, ra, 1)
    _, lb, _ = drive(b, rb, 0)
    ok = first == ['executed', 'busy'] and la.get('status') == 'complete' and lb.get('status') == 'complete' and counters_exact()
    return verdict(ok, first=first)


def h10():  # session expiration (the server-side session is gone: lifetime / garbage collection): the old run is
    # never continued, and nothing restarts without the explicit start
    a = Session().login('conc-super')
    run = start_run(a)
    step(a, run, 0)
    subprocess.run(['docker', 'exec', 'w2a-conc-http', 'sh', '-c', 'rm -f /app/storage/framework/sessions/*'], check=True)
    unauth = step(a, run, 1)
    a.login('conc-super')
    page = a.get('/admincp/khotab/main/video/repair-counts')
    a.rc = re.search(r'value="([^"]+)" data-rc-token', page.body).group(1)   # the new session's token: the run itself answers
    audit = n("select count(*) n from admin_audit_log where action = 'repair_counts'")
    r = step(a, run, 1)
    ok = unauth.status in (401, 419) and r.status == 410 and (r.json() or {}).get('outcome') == 'expired' and 'data-rc-expired' in page.body \
        and 'data-rc-new>' in page.body and n("select count(*) n from admin_audit_log where action = 'repair_counts'") == audit
    return verdict(ok, unauthenticated=unauth.status, step_status=r.status)


def h10b():  # logout and a new login in the SAME browser: the admin's session data survives (the existing logout does not
    # invalidate the session — pre-existing, outside this change), so the same admin may continue the run; a DIFFERENT
    # admin logging in on that browser cannot (the run is bound to its admin)
    a = Session().login('conc-super')
    run = start_run(a)
    step(a, run, 0)
    a.post('/admincp/logout', {})
    a.login('conc-super')
    a.rc = re.search(r'value="([^"]+)" data-rc-token', a.get('/admincp/khotab/main/video/repair-counts').body).group(1)
    same = step(a, run, 1)
    a.post('/admincp/logout', {})
    a.login('conc-both')
    other_page = a.get('/admincp/khotab/main/video/repair-counts')
    other = step(a, run, 2) if 'data-rc-token' in other_page.body else None
    ok = same.status == 200 and (same.json() or {}).get('outcome') == 'executed' and other_page.status in (302, 403) and other is None
    return verdict(ok, same_admin=(same.json() or {}).get('outcome'), other_admin_page=other_page.status)


def h11():  # a lost HTTP response after the state was saved: the client asks again and gets the stored result
    skew()
    a = Session().login('conc-super')
    run = start_run(a)
    lost = step(a, run, 0, pause(r'^update nuke_islamic_authors', 3), timeout=1)   # the client gives up after 1 s
    time.sleep(4)                                                                 # the server finished the step anyway
    again = step(a, run, 0)
    b = again.json() or {}
    _, last, _ = drive(a, run, b.get('seq', 1))
    ok = lost.status == 0 and b.get('outcome') == 'replayed' and b.get('seq') == 1 and last.get('status') == 'complete' and counters_exact()
    return verdict(ok, lost=repr(lost), again=b.get('outcome'))


def h12():  # D38: the process killed after committing authors but before saving the run state — never replayed
    # automatically: "busy" while the dead step's lock lives (its lifetime), then "uncertain"; only the explicit recovery
    # continues; the repeated slice writes no counter or audit row twice; the run completes exactly
    skew()
    a = Session().login('conc-super')
    run = start_run(a)
    step(a, run, 0)
    killed = step(a, run, 1, {'X-Conc-Kill-Cache': RUN_KEY})
    audit_after_kill = n("select count(*) n from admin_audit_log where action = 'repair_counts'")
    t0, outcomes = time.time(), []
    while time.time() - t0 < 400:
        b = step(a, run, 1).json() or {}
        outcomes.append(b.get('outcome'))
        if b.get('outcome') != 'busy':
            break
        time.sleep(5)
    busy_s = round(time.time() - t0)
    stopped = outcomes[-1] == 'uncertain' and n("select count(*) n from admin_audit_log where action = 'repair_counts'") == audit_after_kill
    page = a.get('/admincp/khotab/main/video/repair-counts').body
    a.post('/admincp/khotab/main/video/repair-counts', {'recover': '1'})
    _, last, _ = drive(a, run, 1)
    # the authors the killed step had committed are not written again: one repair_counts row per changed author
    per_author = q("select entity_id, count(*) c from admin_audit_log where action = 'repair_counts' and json_extract(metadata, '$.final_group_count') is null group by entity_id having c > 1")
    ok = killed.status in (0, 500, 502, 503) and stopped and 'data-rc-recover>' in page and last.get('status') == 'complete' and last.get('recoveries') == 1 \
        and per_author == [] and counters_exact()
    return verdict(ok, killed=repr(killed), busy_seconds=busy_s, outcomes=outcomes[-3:], final=last.get('status'))


def h13():  # the run's cache state lost (cleared): the next step says expired; nothing restarts without the explicit start
    a = Session().login('conc-super')
    run = start_run(a)
    step(a, run, 0)
    subprocess.run(['docker', 'exec', 'w2a-conc-http', 'sh', '-c', 'rm -rf /app/storage/framework/cache/data/*'], check=True)
    audit = n("select count(*) n from admin_audit_log where action = 'repair_counts'")
    r = step(a, run, 1)
    page = a.get('/admincp/khotab/main/video/repair-counts').body
    ok = r.status == 410 and 'data-rc-new>' in page and n("select count(*) n from admin_audit_log where action = 'repair_counts'") == audit
    return verdict(ok, step_status=r.status)


def h14():  # D38: a step that outlives its lock (held 330 s > 325 s): another request is never executed — "uncertain" —
    # and the slow step, finishing, saves its result (it still owns the step); the run then continues normally
    skew()
    a = Session().login('conc-super')
    run = start_run(a)
    slow = later(0, lambda: step(a, run, 0, pause(r'^update nuke_islamic_authors', 330), timeout=900))
    time.sleep(328)
    mid = step(a, run, 0).json() or {}
    audit_mid = n("select count(*) n from admin_audit_log where action = 'repair_counts'")
    rs = slow.result()
    sb = rs.json() or {}
    page = a.get('/admincp/khotab/main/video/repair-counts').body
    _, last, _ = drive(a, run, sb.get('seq', 1))
    ok = mid.get('outcome') == 'uncertain' and sb.get('outcome') == 'executed' and sb.get('seq') == 1 and last.get('status') == 'complete' and counters_exact()
    return verdict(ok, mid=mid.get('outcome'), slow=sb.get('outcome'), audit_mid=audit_mid, page_uncertain_cleared='data-rc-recover>' not in page)


SCEN = {'H1': h1, 'H2': h2, 'H3': h3, 'H4': h4, 'H5': h5, 'H6': h6, 'H7': h7, 'H8': h8, 'H8b': h8b,
        'H9': h9, 'H9b': h9b, 'H10': h10, 'H10b': h10b, 'H11': h11, 'H12': h12, 'H13': h13, 'H14': h14}

if __name__ == '__main__':
    only = sys.argv[2:]
    results = {}
    for name, fn in SCEN.items():
        if (only and name not in only) or (not only and name in ('H12', 'H14')):   # the two lock-lifetime runs (~6 min each) only on request
            continue
        reset()
        try:
            results[name] = fn()
        except Exception as e:
            results[name] = {'pass': False, 'harness_error': repr(e)[:500]}
        print(json.dumps({name: results[name]}, ensure_ascii=False), flush=True)
    print(json.dumps({'summary': {k: v['pass'] for k, v in results.items()}, 'engine': sys.argv[1], 'base': BASE,
                      'version': q('select version() v')[0]['v']}))
