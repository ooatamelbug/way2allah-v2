"""Phase 5 concurrency — post-creation family mirror insertion (InsertKhotabFamilyMirrorAction) racing every
relevant writer, on the real engines. Fixture p5: family 1 = 501 (author 7), 502 (8), 503 (9); family 2 = 601
(author 7), 602–611 (authors 20–29), the maximum; historical 101 (7), 201 / 202 (8, mirror 900 «taken» on 201), 301 (9).
Run: python3 run.py <engine> phase5 [F1 …]

Every scenario proves its race happened (a LOCK WAIT observed while both ran, a retry, or the documented
interleaving's outcome) and checks the database invariants afterwards (conc.inv)."""
from conc import *  # noqa: F401,F403

FIXTURE = 'p5'
L = U + 'L.mp4'


def bulk(item, targets, link=L, pause=None, secs=0, delay=0.0, auth='all'):
    return start('family-mirror', {'item': item, 'targets': list(targets), 'link': link, 'comment': 'c', 'linksize_mb': '1'}, pause, secs, delay, auth)


def err(r):
    return r.get('error') or ''


def f1():   # two identical bulk insertions: the second waits for the first, sees its mirrors and is refused entirely
    x = bulk(501, [501, 502, 503], pause=DUP_CHECK, secs=3)
    y = bulk(501, [501, 502, 503], delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and all(f'target.{t}' in err(ry) for t in (501, 502, 503)) and all(mirrors_of(t) == [L] for t in (501, 502, 503))
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def f2():   # overlapping target sets, same link: the second is refused on the shared author (502), 503 gets nothing
    x = bulk(501, [501, 502], pause=DUP_CHECK, secs=3)
    y = bulk(502, [502, 503], delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'target.502' in err(ry) and 'target.503' not in err(ry) and mirrors_of(503) == [] and mirrors_of(502) == [L]
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def f2b():  # overlapping target sets, different links: serialized on the shared rows, both complete
    x = bulk(501, [501, 502], link=U + 'L1.mp4', pause=DUP_CHECK, secs=3)
    y = bulk(502, [502, 503], link=U + 'L2.mp4', delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and ry['ok'] and mirrors_of(502) == [U + 'L1.mp4', U + 'L2.mp4'] and mirrors_of(501) == [U + 'L1.mp4'] and mirrors_of(503) == [U + 'L2.mp4']
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def f3():   # bulk first, then the ordinary single insert of the same link for author 8 (on 202): the single one is refused
    x = bulk(501, [501, 502], pause=DUP_CHECK, secs=3)
    y = start('mirror-add', {'item': 202, 'link': L}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'ValidationException' in err(ry) and mirrors_of(202) == [] and mirrors_of(502) == [L]
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def f3b():  # the single insert first (author 8 locked): the bulk insertion is refused entirely, on 502
    x = start('mirror-add', {'item': 202, 'link': L}, AUTHOR_LOCKED, 3)
    y = bulk(501, [501, 502, 503], delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'target.502' in err(ry) and all(mirrors_of(t) == [] for t in (501, 502, 503))
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def f4():   # a multi-author creation with mirror L (authors 9 + 8) first: the bulk insertion is refused on 502 and 503
    x = start('create-author', {'author': 9, 'title': 'مادة', 'link': U + 'new.mp4', 'additional': [8], 'mirrors': [mir('L')]}, ALL_AUTHORS_LOCKED, 3)
    y = bulk(501, [501, 502, 503], delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'target.502' in err(ry) and 'target.503' in err(ry) and all(mirrors_of(t) == [] for t in (501, 502, 503)) \
        and len(created(U + 'new.mp4')) == 2
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def f4b():  # the bulk insertion first: the creation (authors 9 + 8) waits, sees the mirrors and is refused entirely
    x = bulk(501, [501, 502, 503], pause=DUP_CHECK, secs=3)
    y = start('create-author', {'author': 9, 'title': 'مادة', 'link': U + 'new.mp4', 'additional': [8], 'mirrors': [mir('L')]}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'mirrors.0.link' in err(ry) and created(U + 'new.mp4') == [] and n("select count(*) n from khotab_material_families") == 2
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def f5():   # the delete of 503 first (its locks held): the bulk insertion waits, finds 503 gone and is refused entirely
    x = start('delete', {'item': 503}, r'^delete from nuke_islamic_khotab', 3)
    y = bulk(501, [501, 503], delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and '"targets"' in err(ry) and mirrors_of(501) == [] \
        and n("select count(*) n from khotab_material_family_members where family_id = 1") == 2
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def f5b():  # the bulk insertion first: the delete of 503 waits, then deletes it (its new mirror stays, D18), family kept
    x = bulk(501, [501, 503], pause=DUP_CHECK, secs=3)
    y = start('delete', {'item': 503}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and ry['ok'] and mirrors_of(501) == [L] and n("select count(*) n from nuke_islamic_khotab where id = 503") == 0 \
        and [int(r['khotab_id']) for r in q("select khotab_id from khotab_material_family_members where family_id = 1 order by khotab_id")] == [501, 502]
    return verdict(ok, rx, ry, allow_orphans=1, waited=peak, race_observed=peak >= 1)


def f6():   # 503 is reassigned to author 8 first: the bulk insertion on [502, 503] — now one author — is refused, named
    x = start('move', {'item': 503, 'author': 8, 'group': 0, 'series': 0}, r'^update nuke_islamic_khotab', 3)
    y = bulk(502, [502, 503], delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and not ry['ok'] and 'للداعية نفسه' in err(ry) and 'target.502' in err(ry) and 'target.503' in err(ry) \
        and mirrors_of(502) == [] and mirrors_of(503) == []
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def f6b():  # the bulk insertion first (authors 8 and 9 then): it completes; the move waits and then completes too
    x = bulk(502, [502, 503], pause=DUP_CHECK, secs=3)
    y = start('move', {'item': 503, 'author': 8, 'group': 0, 'series': 0}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and ry['ok'] and mirrors_of(502) == [L] and mirrors_of(503) == [L] and n("select author n from nuke_islamic_khotab where id = 503") == 8
    # The move itself never checked mirrors (existing behaviour): author 8 now has L twice — the dup invariant is waived.
    return verdict(ok, rx, ry, allow_dup_per_author=True, waited=peak, race_observed=peak >= 1)


def f7():   # 503's section changes to audio while a video-only moderator's bulk insertion waits on it: refused (403)
    blk = blocker(3.0, 'update nuke_islamic_khotab set vedio = 0 where id = 503', 'update nuke_islamic_authors set vedio = vedio - 1, audio = audio + 1 where id = 9')
    time.sleep(0.8)
    y = bulk(501, [501, 503], auth='video-only')
    peak = waits([blk, y])
    rb, ry = done(blk), done(y)
    ok = rb['ok'] and not ry['ok'] and 'AuthorizationException' in err(ry) and mirrors_of(501) == [] and mirrors_of(503) == []
    return verdict(ok, rb, ry, waited=peak, race_observed=peak >= 1)


def f7b():  # control: a concurrent change that keeps the section (the title) — the bulk insertion waits, then succeeds
    blk = blocker(3.0, "update nuke_islamic_khotab set title = 'renamed' where id = 503")
    time.sleep(0.8)
    y = bulk(501, [501, 503], auth='video-only')
    peak = waits([blk, y])
    rb, ry = done(blk), done(y)
    ok = rb['ok'] and ry['ok'] and mirrors_of(501) == [L] and mirrors_of(503) == [L]
    return verdict(ok, rb, ry, waited=peak, race_observed=peak >= 1)


def f8():   # different members of one family at once: [501, 502] from 501's page and [503] from 503's page — both
    # need the family row (L5), so they serialize there; both complete
    x = bulk(501, [501, 502], link=U + 'L1.mp4', pause=DUP_CHECK, secs=3)
    y = bulk(503, [503], link=U + 'L2.mp4', delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and ry['ok'] and mirrors_of(501) == [U + 'L1.mp4'] and mirrors_of(502) == [U + 'L1.mp4'] and mirrors_of(503) == [U + 'L2.mp4']
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def f8b():  # the single delete of member 501 while a bulk insertion from 502's page targets [502, 503]: both complete
    x = bulk(502, [502, 503], pause=DUP_CHECK, secs=3)
    y = start('delete', {'item': 501}, delay=1.0)
    peak = waits([x, y])
    rx, ry = done(x), done(y)
    ok = rx['ok'] and ry['ok'] and mirrors_of(502) == [L] and mirrors_of(503) == [L] \
        and [int(r['khotab_id']) for r in q("select khotab_id from khotab_material_family_members where family_id = 1 order by khotab_id")] == [502, 503]
    return verdict(ok, rx, ry, waited=peak, race_observed=peak >= 1)


def f9():   # forced deadlock: the bulk insertion holds 501/502 and waits for author 8; the blocker holds author 8 and asks
    # for 501 — one is the victim; the bulk insertion is retried (D17) and completes with exactly one row per target
    blk = blocker(2.0, HEAVY + ';select id from nuke_islamic_authors where id = 8 for update', 'select id from nuke_islamic_khotab where id = 501 for update')
    time.sleep(1.0)
    y = bulk(501, [501, 502])
    peak = waits([blk, y])
    rb, ry = done(blk), done(y)
    ok = ry['ok'] and (ry.get('attempts') or 0) >= 2 and mirrors_of(501) == [L] and mirrors_of(502) == [L] \
        and n("select count(*) n from admin_audit_log where action = 'add_mirror'") == 4
    return verdict(ok, rb, ry, waited=peak, retried=(ry.get('attempts') or 0) >= 2)


def f10():  # the maximum family (2, the newest member ids) held by a bulk insertion while a multi-author creation makes a
    # NEW family: member rows are point-locked (no gap lock), so the creation does not wait
    x = bulk(601, list(range(601, 612)), pause=DUP_CHECK, secs=3)
    time.sleep(1.0)
    y = start('create-author', {'author': 9, 'title': 'مادة', 'link': U + 'fresh.mp4', 'additional': [8], 'mirrors': [mir('fresh')]})
    ry = done(y)
    rx = done(x)
    ok = rx['ok'] and ry['ok'] and ry['ms'] < 2500 and all(mirrors_of(t) == [L] for t in range(601, 612)) and n("select count(*) n from khotab_material_families") == 3
    return verdict(ok, rx, ry, creation_ms_while_family_held=ry['ms'])


SCEN = {'F1': f1, 'F2': f2, 'F2b': f2b, 'F3': f3, 'F3b': f3b, 'F4': f4, 'F4b': f4b, 'F5': f5, 'F5b': f5b,
        'F6': f6, 'F6b': f6b, 'F7': f7, 'F7b': f7b, 'F8': f8, 'F8b': f8b, 'F9': f9, 'F10': f10}
