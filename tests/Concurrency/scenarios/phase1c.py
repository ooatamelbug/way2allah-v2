"""RESTORED — Phase 1C extended locking scenarios (design §20.7): series edit (D23) U1–U8, mirror move against
material deletion (D25) V1 / V2, and the all-authors counter sweep (D22) W1–W5. Small fixture p1; large fixture p1L
(W2A_CONC_LARGE=1). Group 32 (author 7, empty) is where the series edit moves series 40. The sweep scenarios start
from wrong counters for author 7, its series 40 and group 30, so the sweep really writes (and holds its locks) while
the other operation collides with it. Run: python3 run.py <engine> phase1c"""
from restored import *  # noqa: F401,F403

FIXTURE = 'p1'
LARGE = 'p1L'
EDIT = ('series-edit', {'series': 40, 'group': 32})
S40 = 'select count(*) n from nuke_islamic_khotab where ser_id = 40 and group_id <> '
# OLD's series edit (and detach) never recounts the groups it moves materials between (unchanged, §20.3; 8fc84f8 the
# same): the group-count invariant applies only to the sweep scenarios W1–W5, as in the original §20.7 matrix.
SERIES_EDIT = ('group_count_off',)


def series_group(sid=40):
    return n(f'select group_id n from nuke_islamic_series where id = {sid}')


def new_item(link='new'):
    ids = created(U + link + '.mp4')
    return ids[0] if ids else None


def skew():
    q('update nuke_islamic_authors set vedio = 99 where id = 7')
    q('update nuke_islamic_series set count = 99 where id = 40')
    q('update nuke_islamic_groups set count = 99 where id = 30')


# ─────────────────────────────── series edit (D23) ───────────────────────────────
def u1():   # creation in the series, then edit into group 32: the edit restarts once; the new material follows
    rx, ry, peak = pair(('create-series', {'series': 40, 'title': 'مادة', 'link': U + 'new.mp4'}), EDIT)
    m = new_item()
    ok = rx['ok'] and ry['ok'] and ry['attempts'] == 2 and series_group() == 32 and m is not None and group_of(m) == 32 and n(S40 + '32') == 0
    return strict(ok and peak >= 1, rx, ry, waited=peak, ignore=SERIES_EDIT)

def u2():   # edit, then creation: the new material follows the new group
    rx, ry, peak = pair(EDIT, ('create-series', {'series': 40, 'title': 'مادة', 'link': U + 'new.mp4'}))
    m = new_item()
    ok = rx['ok'] and ry['ok'] and m is not None and group_of(m) == 32 and n(S40 + '32') == 0
    return strict(ok and peak >= 1, rx, ry, waited=peak, ignore=SERIES_EDIT)

def u3():   # a move into the series, then edit: the moved material follows too
    rx, ry, peak = pair(('move', {'item': 101, 'author': 7, 'group': 30, 'series': 40}), EDIT)
    ok = rx['ok'] and ry['ok'] and group_of(101) == 32 and n(S40 + '32') == 0
    return strict(ok and peak >= 1, rx, ry, waited=peak, ignore=SERIES_EDIT)

def u4():   # edit into group 32, then that group's deletion: the delete restarts once; the series is detached
    rx, ry, peak = pair(EDIT, ('group-delete', {'group': 32}))
    ok = rx['ok'] and ry['ok'] and ry['attempts'] == 2 and not exists('nuke_islamic_groups', 32) and series_group() == 0 and n(S40 + '0') == 0
    return strict(ok and peak >= 1, rx, ry, waited=peak, ignore=SERIES_EDIT)

def u5():   # group 32 deletion, then an edit into it: «بدون مجموعة» (the series ends without a group)
    rx, ry, peak = pair(('group-delete', {'group': 32}), EDIT)
    ok = rx['ok'] and ry['ok'] and not exists('nuke_islamic_groups', 32) and series_group() == 0 and n(S40 + '0') == 0
    return strict(ok and peak >= 1, rx, ry, waited=peak, ignore=SERIES_EDIT)

def u6():   # detach, then edit into group 32 (OLD's detach does not recount group 30: that invariant is not applied)
    rx, ry, peak = pair(('series-detach', {'series': 40}), EDIT)
    ok = rx['ok'] and ry['ok'] and series_group() == 32 and n(S40 + '32') == 0
    return strict(ok and peak >= 1, rx, ry, waited=peak, ignore=SERIES_EDIT)


def u7():   # a single deletion in the series, then edit: no deadlock
    rx, ry, peak = pair(('delete', {'item': 111}), EDIT)
    ok = rx['ok'] and ry['ok'] and rx['attempts'] == 1 and ry['attempts'] == 1 and not exists('nuke_islamic_khotab', 111) and series_group() == 32
    return strict(ok and peak >= 1, rx, ry, waited=peak, allow_orphans=1, ignore=SERIES_EDIT)   # fixture mirror 910 of 111 (D18)

def u8():   # edit, then a re-arrange of the group it left (group 30)
    listed = items('select id from nuke_islamic_khotab where group_id = 30 and ser_id = 0 order by id')
    rx, ry, peak = pair(EDIT, ('group-rearrange', {'group': 30, 'order': {str(i): k + 1 for k, i in enumerate(listed)}}))
    ok = rx['ok'] and ry['ok'] and series_group() == 32 and weights(listed) == {i: k + 1 for k, i in enumerate(listed)}
    return strict(ok and peak >= 1, rx, ry, waited=peak, ignore=SERIES_EDIT)


# ─────────────────────────────── mirror move against material deletion (D25) ───────────────────────────────

def v1():   # the destination deleted first (locks held), then the mirror move onto it: refused (D25)
    rx, ry, peak = pair(('delete', {'item': 301}), ('mirror-move', {'mirror': 910, 'target': 301}), r'^delete from nuke_islamic_khotab')
    ok = rx['ok'] and not ry['ok'] and 'KhotabMirrorTargetMissing' in ry['error'] and q('select khid from nuke_islamic_mirror where id = 910') == [{'khid': 111}] \
        and audits('move_mirror') == 0
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def v2():   # the mirror move first (locks held), then the destination deleted: the mirror stays where it was moved (D18)
    rx, ry, peak = pair(('mirror-move', {'mirror': 910, 'target': 301}), ('delete', {'item': 301}), r'^update nuke_islamic_mirror')
    ok = rx['ok'] and ry['ok'] and not exists('nuke_islamic_khotab', 301) and q('select khid from nuke_islamic_mirror where id = 910') == [{'khid': 301}]
    return strict(ok and peak >= 1, rx, ry, waited=peak, allow_orphans=1)


# ─────────────────────────────── the all-authors sweep (D22) ───────────────────────────────
SWEEP = ('sweep-step', {})


def sweep_with(other):
    skew()
    rx, ry, peak = pair(SWEEP, other)
    ok = rx['ok'] and ry['ok'] and rx['result']['complete'] and rx['result']['failed'] == []
    return rx, ry, peak, ok


def w1():   # sweep with a concurrent creation (author 7, the author being repaired)
    rx, ry, peak, ok = sweep_with(('create-series', {'series': 40, 'title': 'مادة', 'link': U + 'new.mp4'}))
    return strict(ok and peak >= 1 and new_item() is not None, rx, ry, waited=peak)


def w2():   # sweep with a concurrent move
    rx, ry, peak, ok = sweep_with(('move', {'item': 111, 'author': 8, 'group': 31, 'series': 41}))
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def w3():   # sweep with a concurrent deletion
    rx, ry, peak, ok = sweep_with(('delete', {'item': 111}))
    return strict(ok and peak >= 1 and not exists('nuke_islamic_khotab', 111), rx, ry, waited=peak, allow_orphans=1)   # mirror 910 (D18)


def w4():   # a sliced sweep (one author per call, resumed from the progress) beside a series edit: no stale group count
    skew()
    x = start(EDIT[0], EDIT[1], FIRST_WRITE, 3)
    y = start('sweep-step', {'budget': 0}, delay=1.0)
    peak = waits([x, y], 30.0)
    rx, ry = done(x), done(y)
    slices = [ry]
    while slices[-1]['ok'] and not slices[-1]['result']['complete'] and len(slices) < 200:
        slices.append(done(start('sweep-step', {'budget': 0, 'progress': slices[-1]['result']['progress']})))
    last = slices[-1]
    ok = rx['ok'] and all(s['ok'] for s in slices) and last['result']['complete'] and last['result']['failed'] == [] and len(slices) > 3 and series_group() == 32
    return strict(ok and peak >= 1, rx, last, waited=peak, slices=len(slices))


def w5():   # forced deadlock inside the sweep (author 7's transaction): retried, exactly one audit row for the author
    skew()
    rb, ry, peak, dl = forced('select id from nuke_islamic_groups where id = 30 for update', 'select id from nuke_islamic_khotab where id = 111 for update', SWEEP)
    ok = rb['ok'] and ry['ok'] and ry['result']['complete'] and ry['result']['failed'] == [] \
        and n("select count(*) n from admin_audit_log where action = 'repair_counts' and entity_id = 7 and json_extract(metadata, '$.final_group_count') is null") == 1
    return strict(ok and dl, rb, ry, waited=peak, deadlock_detected=dl)


SCEN = {'U1': u1, 'U2': u2, 'U3': u3, 'U4': u4, 'U5': u5, 'U6': u6, 'U7': u7, 'U8': u8, 'V1': v1, 'V2': v2,
        'W1': w1, 'W2': w2, 'W3': w3, 'W4': w4, 'W5': w5}
