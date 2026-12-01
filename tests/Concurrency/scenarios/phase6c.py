"""Phase 6C on the real engines — the all-authors counter repair driven as sequential steps (each a call of the approved
D22 action resumed from the previous progress, as KhotabRepairSweepRun does). Fixture p6c: 313 authors with wrong
counters (300 extra authors with three materials each) and a stale group only phase 2 can fix.
Run: python3 run.py <engine> phase6c"""
from conc import *  # noqa: F401,F403

FIXTURE = 'p6c'


def snapshot():
    return {
        'authors': q('select id, vedio, audio from nuke_islamic_authors order by id'),
        'groups': q('select id, count from nuke_islamic_groups order by id'),
        'series': q('select id, count, group_id from nuke_islamic_series order by id'),
        'items': q('select id, group_id, channel_id from nuke_islamic_khotab order by id'),
        'audit': q("select entity_type, entity_id, metadata from admin_audit_log where action = 'repair_counts' order by entity_id, id"),
    }


def steps(budget, limit=400):
    progress, out = None, []
    for _ in range(limit):
        r = done(start('sweep-step', {'progress': progress, 'budget': budget}))
        assert r['ok'], r
        out.append(r)
        progress = r['result']['progress']
        if r['result']['complete']:
            break
    return out


def c1():   # the step-by-step run ends in exactly the state and audit rows of one uninterrupted sweep (both phases)
    one = steps(None)
    reference = snapshot()
    reset(FIXTURE)
    many = steps(0.25)
    state = snapshot()
    ok = len(one) == 1 and len(many) > 1 and many[-1]['result']['complete'] and state == reference \
        and n("select count n from nuke_islamic_groups where id = 30") == 0
    return verdict(ok, many[-1], steps=len(many), peak_step_ms=max(r['ms'] for r in many), total_ms=sum(r['ms'] for r in many))


def c2():   # unrelated admin operations while a sweep step is running (paused 3 s holding author 7): none of them waits
    x = start('sweep-step', {'progress': None, 'budget': None}, AUTHOR_LOCKED, 3)
    time.sleep(1.0)
    others = [start('create-author', {'author': 1200, 'title': 'مادة', 'link': U + 'u1.mp4'}),
              start('mirror-add', {'item': 10600, 'link': U + 'u2.mp4'}),
              start('delete', {'item': 10850})]
    ro = [done(o) for o in others]
    rx = done(x)
    if rx['ok'] and not rx['result']['complete']:
        steps(None)
    ok = rx['ok'] and all(r['ok'] for r in ro) and all(r['ms'] < 2000 for r in ro)
    return verdict(ok, rx, *ro, unrelated_ms=[r['ms'] for r in ro])


def c3():   # a creation for the author the sweep holds (7) waits for that author's transaction; counters end exact
    x = start('sweep-step', {'progress': None, 'budget': None}, AUTHOR_LOCKED, 3)
    y = start('create-author', {'author': 7, 'title': 'مادة', 'link': U + 'same.mp4'}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    if rx['ok'] and not rx['result']['complete']:
        steps(None)
    ok = rx['ok'] and ry['ok'] and n("select vedio n from nuke_islamic_authors where id = 7") == n("select count(*) n from nuke_islamic_khotab where author = 7 and vedio = 1")
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


SCEN = {'C1': c1, 'C2': c2, 'C3': c3}
