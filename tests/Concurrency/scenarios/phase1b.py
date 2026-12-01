"""RESTORED — Phase 1B container and repair scenarios (design §19.7): group delete, series detach, re-arrange, author
counter repair, and a forced deadlock with the group delete as victim (recorded as F1 in §19.7; GF1 here, so it is
not confused with Phase 5's F1). Small fixture p1; large fixture p1L (W2A_CONC_LARGE=1: group 30 with 5,000 more
materials, 3,000 of them in series 40, plus 100,000 filler materials). Run: python3 run.py <engine> phase1b"""
from restored import *  # noqa: F401,F403

FIXTURE = 'p1'
LARGE = 'p1L'
G30 = 'select id from nuke_islamic_khotab where group_id = 30 and ser_id = 0 order by id'
# OLD's detach writes no counter (§19.1: same writes as OLD): group 30 keeps its stored count, so the group-count
# invariant does not apply to the detach scenarios; they assert instead that the detach changed it by nothing (only
# the first operation's own creation / move into group 30 counts, + 1 in D1 and D3).
DETACH = ('group_count_off',)


def g30_count():
    return n('select count n from nuke_islamic_groups where id = 30')


def order(ids, reverse=False):   # OLD's form: Khotab[id] => number
    ids = sorted(ids, reverse=reverse)
    return {str(i): k + 1 for k, i in enumerate(ids)}


def new_item(link='new'):
    ids = created(U + link + '.mp4')
    return ids[0] if ids else None


# ─────────────────────────────── group delete ───────────────────────────────
def g1():   # creation in the group, then the group delete: the delete restarts once and covers the new material
    rx, ry, peak = pair(('create-group', {'group': 30, 'title': 'مادة', 'link': U + 'new.mp4'}), ('group-delete', {'group': 30}))
    m = new_item()
    ok = rx['ok'] and ry['ok'] and ry['attempts'] == 2 and not exists('nuke_islamic_groups', 30) and m is not None and group_of(m) == 0
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def g2():   # group delete, then creation in the group: the creation gets 404 (the group is gone)
    rx, ry, peak = pair(('group-delete', {'group': 30}), ('create-group', {'group': 30, 'title': 'مادة', 'link': U + 'new.mp4'}))
    ok = rx['ok'] and not ry['ok'] and 'HttpException' in ry['error'] and new_item() is None
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def g3():   # move into the group, then the group delete: both succeed, the moved material leaves with the rest
    rx, ry, peak = pair(('move', {'item': 101, 'author': 7, 'group': 30, 'series': 0}), ('group-delete', {'group': 30}))
    ok = rx['ok'] and ry['ok'] and not exists('nuke_islamic_groups', 30) and group_of(101) == 0
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def g4():   # group delete, then a move into the group: the move is refused
    rx, ry, peak = pair(('group-delete', {'group': 30}), ('move', {'item': 101, 'author': 7, 'group': 30, 'series': 0}))
    ok = rx['ok'] and not ry['ok'] and 'خطأ في المجموعة المختارة' in ry['error'] and group_of(101) == 0
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def g5():   # single delete in the group, then the group delete: no deadlock
    rx, ry, peak = pair(('delete', {'item': 121}), ('group-delete', {'group': 30}))
    ok = rx['ok'] and ry['ok'] and rx['attempts'] == 1 and ry['attempts'] == 1 and not exists('nuke_islamic_khotab', 121) and not exists('nuke_islamic_groups', 30)
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def g6():   # group delete, then a single delete in the group: no deadlock
    rx, ry, peak = pair(('group-delete', {'group': 30}), ('delete', {'item': 121}))
    ok = rx['ok'] and ry['ok'] and rx['attempts'] == 1 and ry['attempts'] == 1 and not exists('nuke_islamic_khotab', 121) and not exists('nuke_islamic_groups', 30)
    return strict(ok and peak >= 1, rx, ry, waited=peak)


# ─────────────────────────────── series detach ───────────────────────────────
def d1():   # creation in the series, then detach: the detach restarts once and covers the new material
    before = g30_count()
    rx, ry, peak = pair(('create-series', {'series': 40, 'title': 'مادة', 'link': U + 'new.mp4'}), ('series-detach', {'series': 40}))
    m = new_item()
    ok = rx['ok'] and ry['ok'] and ry['attempts'] == 2 and m is not None and group_of(m) == 0 \
        and n('select group_id n from nuke_islamic_series where id = 40') == 0 and n('select count(*) n from nuke_islamic_khotab where ser_id = 40 and group_id <> 0') == 0
    return strict(ok and peak >= 1 and g30_count() == before + 1, rx, ry, waited=peak, ignore=DETACH)


def d2():   # detach, then creation in the series: the new material gets group 0
    before = g30_count()
    rx, ry, peak = pair(('series-detach', {'series': 40}), ('create-series', {'series': 40, 'title': 'مادة', 'link': U + 'new.mp4'}))
    m = new_item()
    ok = rx['ok'] and ry['ok'] and m is not None and group_of(m) == 0
    return strict(ok and peak >= 1 and g30_count() == before, rx, ry, waited=peak, ignore=DETACH)


def d3():   # move into the series, then detach: both succeed
    before = g30_count()
    rx, ry, peak = pair(('move', {'item': 101, 'author': 7, 'group': 30, 'series': 40}), ('series-detach', {'series': 40}))
    ok = rx['ok'] and ry['ok'] and q('select ser_id, group_id from nuke_islamic_khotab where id = 101') == [{'ser_id': 40, 'group_id': 0}]
    return strict(ok and peak >= 1 and g30_count() == before + 1, rx, ry, waited=peak, ignore=DETACH)


def d4():   # detach, then a move into the series / its old group: the move is refused, no deadlock
    before = g30_count()
    rx, ry, peak = pair(('series-detach', {'series': 40}), ('move', {'item': 101, 'author': 7, 'group': 30, 'series': 40}))
    ok = rx['ok'] and not ry['ok'] and 'ValidationException' in ry['error'] and rx['attempts'] == 1 \
        and q('select ser_id, group_id from nuke_islamic_khotab where id = 101') == [{'ser_id': 0, 'group_id': 0}]
    return strict(ok and peak >= 1 and g30_count() == before, rx, ry, waited=peak, ignore=DETACH)


# ─────────────────────────────── re-arrange ───────────────────────────────
def r1():   # creation in the group, then the group re-arrange: weights exact; the new material is not written
    listed = items(G30)
    rx, ry, peak = pair(('create-group', {'group': 30, 'title': 'مادة', 'link': U + 'new.mp4'}), ('group-rearrange', {'group': 30, 'order': order(listed, True)}))
    m = new_item()
    expect = {i: k + 1 for k, i in enumerate(sorted(listed, reverse=True))}
    ok = rx['ok'] and ry['ok'] and weights(listed) == expect and m is not None and weights([m]) == {m: m}
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def r2():   # a listed material moved out, then the group re-arrange: the moved one is not written
    listed = items(G30)
    rx, ry, peak = pair(('move', {'item': 121, 'author': 7, 'group': 0, 'series': 0}), ('group-rearrange', {'group': 30, 'order': order(listed)}))
    expect = {i: k + 1 for k, i in enumerate(sorted(listed)) if i != 121}
    ok = rx['ok'] and ry['ok'] and weights([121]) == {121: 0} and {i: w for i, w in weights(listed).items() if i != 121} == expect
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def r3():   # group re-arrange, then a listed material deleted: no deadlock
    listed = items(G30)
    rx, ry, peak = pair(('group-rearrange', {'group': 30, 'order': order(listed)}), ('delete', {'item': 121}))
    ok = rx['ok'] and ry['ok'] and rx['attempts'] == 1 and ry['attempts'] == 1 and not exists('nuke_islamic_khotab', 121)
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def r4():   # creation in the series, then the series re-arrange
    listed = items('select id from nuke_islamic_khotab where ser_id = 40 order by id')
    rx, ry, peak = pair(('create-series', {'series': 40, 'title': 'مادة', 'link': U + 'new.mp4'}), ('series-rearrange', {'series': 40, 'order': order(listed, True)}))
    expect = {i: k + 1 for k, i in enumerate(sorted(listed, reverse=True))}
    ok = rx['ok'] and ry['ok'] and weights(listed) == expect and new_item() is not None
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def r5():   # series re-arrange, then a listed material moved out: no deadlock
    listed = items('select id from nuke_islamic_khotab where ser_id = 40 order by id')
    rx, ry, peak = pair(('series-rearrange', {'series': 40, 'order': order(listed)}), ('move', {'item': 111, 'author': 7, 'group': 0, 'series': 0}))
    ok = rx['ok'] and ry['ok'] and rx['attempts'] == 1 and ry['attempts'] == 1 and q('select ser_id, group_id from nuke_islamic_khotab where id = 111') == [{'ser_id': 0, 'group_id': 0}]
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def r6():   # a listed material deleted, then the series re-arrange: no deadlock
    listed = items('select id from nuke_islamic_khotab where ser_id = 40 order by id')
    rx, ry, peak = pair(('delete', {'item': 111}), ('series-rearrange', {'series': 40, 'order': order(listed)}))
    ok = rx['ok'] and ry['ok'] and rx['attempts'] == 1 and ry['attempts'] == 1 and not exists('nuke_islamic_khotab', 111)
    return strict(ok and peak >= 1, rx, ry, waited=peak, allow_orphans=1)   # fixture mirror 910 of 111 (D18)


# ─────────────────────────────── author counter repair ───────────────────────────────
def skew():   # wrong counters for author 7, its series and group: the repair then writes, holding all its locks
    q('update nuke_islamic_authors set vedio = 99 where id = 7')
    q('update nuke_islamic_series set count = 99 where id = 40')
    q('update nuke_islamic_groups set count = 99 where id = 30')


def p1():   # creation, then repair: the repair restarts once; counters equal the rows
    rx, ry, peak = pair(('create-series', {'series': 40, 'title': 'مادة', 'link': U + 'new.mp4'}), ('author-repair', {'author': 7}))
    ok = rx['ok'] and ry['ok'] and ry['attempts'] == 2
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def p2():   # repair, then creation: counters equal the rows
    skew()
    rx, ry, peak = pair(('author-repair', {'author': 7}), ('create-series', {'series': 40, 'title': 'مادة', 'link': U + 'new.mp4'}))
    ok = rx['ok'] and ry['ok']
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def p3():   # a move from author 8 to 7, then repair: the repair restarts once; counters exact
    rx, ry, peak = pair(('move', {'item': 201, 'author': 7, 'group': 30, 'series': 40}), ('author-repair', {'author': 7}))
    ok = rx['ok'] and ry['ok'] and ry['attempts'] == 2
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def p4():   # repair, then a single delete: counters exact, no deadlock
    skew()
    rx, ry, peak = pair(('author-repair', {'author': 7}), ('delete', {'item': 111}))
    ok = rx['ok'] and ry['ok'] and rx['attempts'] == 1 and ry['attempts'] == 1
    return strict(ok and peak >= 1, rx, ry, waited=peak, allow_orphans=1)   # fixture mirror 910 of 111 (D18)


def p5():   # repair, then a move: counters exact, no deadlock
    skew()
    rx, ry, peak = pair(('author-repair', {'author': 7}), ('move', {'item': 112, 'author': 8, 'group': 0, 'series': 0}))
    ok = rx['ok'] and ry['ok'] and rx['attempts'] == 1 and ry['attempts'] == 1
    return strict(ok and peak >= 1, rx, ry, waited=peak)


# ─────────────────────────────── forced deadlock ───────────────────────────────
def gf1():  # forced deadlock with the group delete as victim: retried; one deletion, one del_group audit row
    rb, ry, peak, dl = forced('select id from nuke_islamic_groups where id = 30 for update', 'select id from nuke_islamic_khotab where id = 121 for update',
                              ('group-delete', {'group': 30}))
    ok = rb['ok'] and ry['ok'] and (ry.get('attempts') or 0) >= 2 and not exists('nuke_islamic_groups', 30) and audits('del_group') == 1
    return strict(ok and dl, rb, ry, waited=peak, deadlock_detected=dl)


SCEN = {'G1': g1, 'G2': g2, 'G3': g3, 'G4': g4, 'G5': g5, 'G6': g6, 'D1': d1, 'D2': d2, 'D3': d3, 'D4': d4,
        'R1': r1, 'R2': r2, 'R3': r3, 'R4': r4, 'R5': r5, 'R6': r6, 'P1': p1, 'P2': p2, 'P3': p3, 'P4': p4, 'P5': p5, 'GF1': gf1}
