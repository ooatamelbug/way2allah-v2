"""Phase 4 concurrency (design §23.6), persisted from the session harness (D35): 4A — the single-mirror path through the
shared KhotabMirrorWriter; 4B — mirrors at material creation. Fixture p4. Run: python3 run.py <engine> phase4"""
from conc import *  # noqa: F401,F403

FIXTURE = 'p4'


def create(op='create-author', author=7, additional=(8,), mirrors=(), link=U + 'mat.mp4', pause=None, secs=0, delay=0.0, **target):
    args = {'title': 'مادة', 'link': link, 'additional': list(additional), 'mirrors': list(mirrors)}
    args.update(target or {'author': author})
    return start(op, args, pause, secs, delay)


# ───────────────────────────── Phase 4A: the single-mirror path through the shared writer ─────────────────────────────
def a1():   # two identical submissions on the same material: one mirror, the other refused
    x = start('mirror-add', {'item': 101, 'link': U + 'same.mp4'}, AUTHOR_LOCKED, 3)
    y = start('mirror-add', {'item': 101, 'link': U + 'same.mp4'}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'ValidationException' in ry['error'] and mirrors_of(101) == [U + 'same.mp4']
    return verdict(ok, rx, ry, waited=peak)


def a2():   # the same link on two materials of the same author: the per-author rule holds across materials
    x = start('mirror-add', {'item': 201, 'link': U + 'pair.mp4'}, AUTHOR_LOCKED, 3)
    y = start('mirror-add', {'item': 202, 'link': U + 'pair.mp4'}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'ValidationException' in ry['error'] and n(f"select count(*) n from nuke_islamic_mirror where link = '{U}pair.mp4'") == 1
    return verdict(ok, rx, ry, waited=peak)


def a3():   # the target is reassigned to an author who already has the link: the CURRENT author refuses it
    x = start('move', {'item': 301, 'author': 8, 'group': 0, 'series': 0}, r'^update nuke_islamic_khotab', 3)
    y = start('mirror-add', {'item': 301, 'link': U + 'taken.mp4'}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'الوصلة #900' in ry['error'] and mirrors_of(301) == []
    return verdict(ok, rx, ry, waited=peak)


def a4():   # the target is deleted meanwhile: refused (D21), no orphan mirror, no audit row
    x = start('delete', {'item': 101}, r'^delete from nuke_islamic_khotab', 3)
    y = start('mirror-add', {'item': 101, 'link': U + 'late.mp4'}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'KhotabMirrorTargetMissing' in ry['error'] and n("select count(*) n from admin_audit_log where action = 'add_mirror'") == 0
    return verdict(ok, rx, ry, waited=peak)


def a5():   # forced deadlock: the mirror insert is the victim and is retried; one row, one audit pair, counter 1
    b = blocker(2.0, HEAVY + ';select id from nuke_islamic_authors where id = 7 for update', 'select id from nuke_islamic_khotab where id = 101 for update')
    time.sleep(1.0)
    y = start('mirror-add', {'item': 101, 'link': U + 'retry.mp4'})
    peak = waits([b, y])
    rb, ry = done(b), done(y)
    ok = ry['ok'] and (ry.get('attempts') or 0) >= 2 and mirrors_of(101) == [U + 'retry.mp4']
    return verdict(ok, rb, ry, waited=peak, retried=(ry.get('attempts') or 0) >= 2)


SCEN = {'A1': a1, 'A2': a2, 'A3': a3, 'A4': a4, 'A5': a5}


def b1():   # creation with mirror L for authors 7+8 (first) vs a single-mirror add of L on author 8's material: refused
    x = create(mirrors=[mir('L')], pause=ALL_AUTHORS_LOCKED, secs=3)
    y = start('mirror-add', {'item': 201, 'link': U + 'L.mp4'}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ids = created(U + 'mat.mp4')
    ok = rx['ok'] and not ry['ok'] and 'ValidationException' in ry['error'] and len(ids) == 2 \
        and all(mirrors_of(i) == [U + 'L.mp4'] for i in ids) and mirrors_of(201) == [U + 'taken.mp4']
    return verdict(ok, rx, ry, waited=peak)


def b1b():  # the single-mirror add of L on author 8 first: the whole multi-author creation is refused, nothing written
    x = start('mirror-add', {'item': 201, 'link': U + 'L.mp4'}, AUTHOR_LOCKED, 3)
    y = create(mirrors=[mir('L'), mir('M')], delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'mirrors.0.link' in ry['error'] and 'الوصلة #' in ry['error'] and created(U + 'mat.mp4') == [] \
        and n("select count(*) n from khotab_material_families") == 0 and n("select count(*) n from admin_audit_log where action = 'add_item'") == 0
    return verdict(ok, rx, ry, waited=peak, refusal=ry.get('error', '')[:300])


def b2():   # two multi-author creations sharing author 8 and the same mirror link: the second is refused entirely
    x = create(author=7, additional=(8,), mirrors=[mir('S')], link=U + 'x.mp4', pause=ALL_AUTHORS_LOCKED, secs=3)
    y = create(author=9, additional=(8,), mirrors=[mir('S')], link=U + 'y.mp4', delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'mirrors.0.link' in ry['error'] and len(created(U + 'x.mp4')) == 2 and created(U + 'y.mp4') == [] \
        and n(f"select count(*) n from nuke_islamic_mirror where link = '{U}S.mp4'") == 2 and n("select count(*) n from khotab_material_families") == 1
    return verdict(ok, rx, ry, waited=peak)


def b2b():  # the same two creations with different mirror links: both complete, disjoint families, 2 × 2 × 2 mirrors
    x = create(author=7, additional=(8,), mirrors=[mir('xa'), mir('xb', 0)], link=U + 'x.mp4', pause=ALL_AUTHORS_LOCKED, secs=3)
    y = create(author=9, additional=(8,), mirrors=[mir('ya'), mir('yb', 0)], link=U + 'y.mp4', delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    xs, ys = created(U + 'x.mp4'), created(U + 'y.mp4')
    ok = rx['ok'] and ry['ok'] and len(xs) == 2 and len(ys) == 2 and all(mirrors_of(i) == [U + 'xa.mp4', U + 'xb.mp4'] for i in xs) \
        and all(mirrors_of(i) == [U + 'ya.mp4', U + 'yb.mp4'] for i in ys) and n("select count(*) n from khotab_material_families") == 2 \
        and n("select count(*) n from khotab_material_family_members") == 4
    return verdict(ok, rx, ry, waited=peak)


def b3():   # forced deadlock: the creation with mirrors is the victim and is retried — no duplicate rows of any kind
    blk = blocker(2.0, HEAVY + ';select id from nuke_islamic_authors where id = 8 for update', 'select id from nuke_islamic_authors where id = 7 for update')
    time.sleep(1.0)
    y = create(additional=(8, 9), mirrors=[mir('d1'), mir('d2', 0)])
    peak = waits([blk, y])
    rb, ry = done(blk), done(y)
    ids = created(U + 'mat.mp4')
    ok = ry['ok'] and (ry.get('attempts') or 0) >= 2 and len(ids) == 3 and all(mirrors_of(i) == [U + 'd1.mp4', U + 'd2.mp4'] for i in ids) \
        and n("select count(*) n from admin_audit_log where action = 'add_item'") == 3 and n("select count(*) n from admin_audit_log where action = 'add_family'") == 1 \
        and n("select count(*) n from admin_audit_log where action = 'add_mirror'") == 12 and n("select count(*) n from khotab_material_families") == 1
    return verdict(ok, rb, ry, waited=peak, retried=(ry.get('attempts') or 0) >= 2)


def b4():   # series-flow creation with mirrors (series 41, author 8) vs the delete of a material of that series
    x = create('create-series', additional=(9,), mirrors=[mir('s1')], pause=r'^insert into nuke_islamic_mirror', secs=3, series=41)
    y = start('delete', {'item': 202}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ids = created(U + 'mat.mp4')
    ok = rx['ok'] and ry['ok'] and len(ids) == 2 and all(mirrors_of(i) == [U + 's1.mp4'] for i in ids) \
        and n("select count from nuke_islamic_series where id = 41") == n("select count(*) n from nuke_islamic_khotab where ser_id = 41")
    return verdict(ok, rx, ry, waited=peak)


def b1c():  # the creation paused after locking only author 7: the single add takes author 8 first and wins; the creation,
    # locking author 8 afterwards, sees that mirror and refuses itself entirely — serialized per author, either way
    x = create(mirrors=[mir('L')], pause=AUTHOR_LOCKED, secs=3)
    y = start('mirror-add', {'item': 201, 'link': U + 'L.mp4'}, delay=1.0)
    rx, ry = done(x), done(y)
    ok = not rx['ok'] and 'mirrors.0.link' in rx['error'] and ry['ok'] and created(U + 'mat.mp4') == [] and mirrors_of(201) == [U + 'taken.mp4', U + 'L.mp4']
    return verdict(ok, rx, ry)


def b2c():  # the same early interleaving for two creations sharing author 8: exactly one of them gets the link
    x = create(author=7, additional=(8,), mirrors=[mir('S')], link=U + 'x.mp4', pause=AUTHOR_LOCKED, secs=3)
    y = create(author=9, additional=(8,), mirrors=[mir('S')], link=U + 'y.mp4', delay=1.0)
    rx, ry = done(x), done(y)
    ok = rx['ok'] != ry['ok'] and n(f"select count(*) n from nuke_islamic_mirror where link = '{U}S.mp4'") == 2 and n("select count(*) n from khotab_material_families") == 1
    return verdict(ok, rx, ry, winner='first' if rx['ok'] else 'second')


SCEN.update({'B1c': b1c, 'B2c': b2c, 'B1': b1, 'B1b': b1b, 'B2': b2, 'B2b': b2b, 'B3': b3, 'B4': b4})
