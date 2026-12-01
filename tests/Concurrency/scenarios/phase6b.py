"""Phase 6B concurrency — the family bulk deletion (DeleteKhotabFamilyItemsAction, executing a reviewed confirmation)
racing every relevant writer, on the real engines. Fixture p5: family 1 = 501 (author 7), 502 (8), 503 (9);
family 2 = 601 (7), 602–611 (20–29). Each scenario reviews first (bulk-review, a plain read, as the review page),
then races the execution. Run: python3 run.py <engine> phase6b [X1 …]

The execution's first plain read (its check phase, after every lock) is the mirror count of its targets — the pause
point CHECK. Every scenario proves its race (LOCK WAIT observed, a retry, or the interleaving's outcome) and checks the
invariants, including series / group counts and bulk audit correlation."""
from conc import *  # noqa: F401,F403

FIXTURE = 'p5'
CHECK = r'^select khid, count\(\*\) as n from nuke_islamic_mirror where khid in'
STALE = 'KhotabBulkDeletionStale'


def review(item, scope='selected', targets=()):
    r = done(start('bulk-review', {'item': item, 'scope': scope, 'targets': list(targets)}))
    assert r['ok'], r
    return r['result']


def execute(payload, pause=None, secs=0, delay=0.0, claim=False):
    return start('bulk-execute', {'payload': payload, 'claim': claim}, pause, secs, delay)


def exists(i):
    return n(f"select count(*) n from nuke_islamic_khotab where id = {i}") == 1


def members(family):
    return [int(r['khotab_id']) for r in q(f"select khotab_id from khotab_material_family_members where family_id = {family} order by khotab_id")]


def err(r):
    return r.get('error') or ''


def x1():   # overlapping bulk deletions [501,502] and [502,503]: the second waits, finds 502 gone, deletes NOTHING (503 stays)
    a, b = review(501, targets=[501, 502]), review(503, targets=[502, 503])
    x = execute(a, CHECK, 3)
    y = execute(b, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and STALE in err(ry) and not exists(501) and not exists(502) and exists(503) and members(1) == [503]
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x2():   # a single delete of 502 first (locks held): the bulk deletion of [501,502] waits, then refuses entirely
    p = review(501, targets=[501, 502])
    x = start('delete', {'item': 502}, r'^delete from nuke_islamic_khotab', 3)
    y = execute(p, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and STALE in err(ry) and exists(501) and not exists(502) and members(1) == [501, 503]
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x2b():  # the bulk deletion first: the single delete of 502 waits and finds it gone (404); one deletion only
    p = review(501, targets=[501, 502])
    x = execute(p, CHECK, 3)
    y = start('delete', {'item': 502}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and ('404' in err(ry) or 'NotFound' in err(ry) or 'HttpException' in err(ry)) \
        and n("select count(*) n from admin_audit_log where action = 'del_item' and entity_id = 502") == 1
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x3():   # an ordinary mirror insertion on 502 first: the bulk deletion waits; 502's mirror count changed -> refused
    p = review(501, targets=[501, 502])
    x = start('mirror-add', {'item': 502, 'link': U + 'late.mp4'}, DUP_CHECK, 3)
    y = execute(p, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and STALE in err(ry) and exists(501) and exists(502) and mirrors_of(502) == [U + 'late.mp4']
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x3b():  # the bulk deletion first: the mirror insertion on 502 waits and is refused as missing (D21) — no orphan
    p = review(501, targets=[501, 502])
    x = execute(p, CHECK, 3)
    y = start('mirror-add', {'item': 502, 'link': U + 'late.mp4'}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'KhotabMirrorTargetMissing' in err(ry) and n("select count(*) n from nuke_islamic_mirror where id <> 900") == 0
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x4():   # a family mirror insertion on [501,503] first: the bulk deletion of 503 waits; its mirrors changed -> refused
    p = review(501, targets=[503])
    x = start('family-mirror', {'item': 501, 'targets': [501, 503], 'link': U + 'fam.mp4'}, DUP_CHECK, 3)
    y = execute(p, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and STALE in err(ry) and exists(503) and mirrors_of(503) == [U + 'fam.mp4']
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x4b():  # the bulk deletion of 503 first: the family mirror insertion on [501,503] waits and is refused entirely
    p = review(501, targets=[503])
    x = execute(p, CHECK, 3)
    y = start('family-mirror', {'item': 501, 'targets': [501, 503], 'link': U + 'fam.mp4'}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and '"targets"' in err(ry) and mirrors_of(501) == [] and not exists(503)
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x5():   # 502 reassigned to author 20 first: the bulk deletion waits; the author changed since review -> refused
    p = review(501, targets=[502])
    x = start('move', {'item': 502, 'author': 20, 'group': 0, 'series': 0}, r'^update nuke_islamic_khotab', 3)
    y = execute(p, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and STALE in err(ry) and exists(502) and n("select author n from nuke_islamic_khotab where id = 502") == 20
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x5b():  # the bulk deletion first: the reassignment of 502 waits and finds it gone
    p = review(501, targets=[502])
    x = execute(p, CHECK, 3)
    y = start('move', {'item': 502, 'author': 20, 'group': 0, 'series': 0}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and not exists(502)
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x6():   # a material edit of 502 (hidden) first: the bulk deletion waits; edited since review -> refused
    p = review(501, targets=[501, 502])
    x = start('update', {'item': 502, 'hidden': 1}, r'^update nuke_islamic_khotab set', 3)
    y = execute(p, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and STALE in err(ry) and exists(501) and exists(502)
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def in_series():   # 502 joins series 41 / group 31 (author 8's), counts kept exact
    q('update nuke_islamic_khotab set ser_id = 41, group_id = 31 where id = 502')
    q('update nuke_islamic_series set count = count + 1 where id = 41')
    q('update nuke_islamic_groups set count = count + 1 where id = 31')


def x7():   # the bulk deletion of 502 (series 41 / group 31) vs a creation in series 41: serialized on the series; counts exact
    in_series()
    p = review(501, targets=[502])
    x = execute(p, CHECK, 3)
    y = start('create-series', {'series': 41, 'title': 'مادة', 'link': U + 'ser.mp4'}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and ry['ok'] and not exists(502) and n("select count n from nuke_islamic_series where id = 41") == 3
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x7b():  # the creation in series 41 first: the bulk deletion waits on the series, then deletes 502; counts exact
    in_series()
    p = review(501, targets=[502])
    x = start('create-series', {'series': 41, 'title': 'مادة', 'link': U + 'ser.mp4'}, ALL_AUTHORS_LOCKED, 3)
    y = execute(p, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and ry['ok'] and not exists(502) and n("select count n from nuke_islamic_series where id = 41") == 3 \
        and n("select count n from nuke_islamic_groups where id = 31") == 3
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x8():   # two simultaneous submissions of ONE confirmation: exactly one claims it and deletes; the other is refused as used
    p = review(501, targets=[501, 502])
    x = execute(p, CHECK, 3, claim=True)
    y = execute(p, delay=1.0, claim=True)
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'USED' in err(ry) and not exists(501) and not exists(502) \
        and n("select count(*) n from admin_audit_log where action = 'bulk_del_item'") == 1
    return verdict(ok, rx, ry)


def x8b():  # the same confirmation executed twice WITHOUT the token layer: the second waits, finds the targets gone, refuses
    p = review(501, targets=[501, 502])
    x = execute(p, CHECK, 3)
    y = execute(p, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and STALE in err(ry) and n("select count(*) n from admin_audit_log where action = 'del_item'") == 2
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x9():   # the last members deleted concurrently — bulk [501,502] and a single delete of 503: the family goes exactly once
    p = review(501, targets=[501, 502])
    x = execute(p, CHECK, 3)
    y = start('delete', {'item': 503}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and ry['ok'] and n("select count(*) n from khotab_material_families where id = 1") == 0 \
        and n("select count(*) n from admin_audit_log where action = 'del_family'") == 1 and members(1) == []
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x9b():  # the single delete of 503 first, then the bulk deletion of [501,502]: the bulk one removes the family, once
    p = review(501, targets=[501, 502])
    x = start('delete', {'item': 503}, r'^delete from nuke_islamic_khotab', 3)
    y = execute(p, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    bulk = q("select json_unquote(json_extract(metadata, '$.family_removed')) f from admin_audit_log where action = 'bulk_del_item'")
    ok = rx['ok'] and ry['ok'] and n("select count(*) n from khotab_material_families where id = 1") == 0 \
        and n("select count(*) n from admin_audit_log where action = 'del_family'") == 1 and bulk and bulk[0]['f'] == 'true'
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def x10():  # forced deadlock: the bulk deletion holds 501/502 and waits for author 8; the blocker holds author 8 and asks for
    # 501 — the bulk deletion is the victim, retried (D17) as a whole: exactly one deletion of each, one bulk row
    p = review(501, targets=[501, 502])
    blk = blocker(2.0, HEAVY + ';select id from nuke_islamic_authors where id = 8 for update', 'select id from nuke_islamic_khotab where id = 501 for update')
    time.sleep(1.0)
    y = execute(p)
    peak = waits([blk, y])
    rb, ry = done(blk), done(y)
    ok = ry['ok'] and (ry.get('attempts') or 0) >= 2 and not exists(501) and not exists(502) \
        and n("select count(*) n from admin_audit_log where action = 'del_item'") == 2 and n("select count(*) n from admin_audit_log where action = 'bulk_del_item'") == 1
    return verdict(ok, rb, ry, waited=peak, retried=(ry.get('attempts') or 0) >= 2)


def x11():  # the whole maximum family (11) deleted while a new multi-author family is created (authors 8 + 9): no wait
    p = review(601, scope='family')
    x = execute(p, CHECK, 3)
    time.sleep(1.0)
    ry = done(start('create-author', {'author': 9, 'title': 'مادة', 'link': U + 'fresh.mp4', 'additional': [8]}))
    rx = done(x)
    ok = rx['ok'] and ry['ok'] and ry['ms'] < 2500 and n("select count(*) n from khotab_material_families where id = 2") == 0 \
        and n("select count(*) n from nuke_islamic_khotab where id between 601 and 611") == 0
    return verdict(ok, rx, ry, creation_ms_while_deletion_held=ry['ms'])


SCEN = {'X1': x1, 'X2': x2, 'X2b': x2b, 'X3': x3, 'X3b': x3b, 'X4': x4, 'X4b': x4b, 'X5': x5, 'X5b': x5b, 'X6': x6,
        'X7': x7, 'X7b': x7b, 'X8': x8, 'X8b': x8b, 'X9': x9, 'X9b': x9b, 'X10': x10, 'X11': x11}
