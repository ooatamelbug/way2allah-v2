"""RESTORED — Phase 1 locking scenarios (design §18.6; S5 per D21 and S5b per §19.7). Reconstructed for the final
verification from the recorded scenario descriptions; the lost harness is not available. Fixture p1 (§restored in
lib/sql.php): series 40 and 43 in group 30 (author 7), series 41 in group 31 (author 8); materials 111–113 (series 40),
121–122 (group 30), 131–132 (series 43), 101 (author 7), 211 (author 8), 201–202 (series 41), 301 (author 9); mirrors
900 (on 201, the taken link), 910 (on 111), 911 (on 112). Run: python3 run.py <engine> phase1"""
from restored import *  # noqa: F401,F403

FIXTURE = 'p1'


def s1():   # identical single-mirror submissions on the same material: one mirror; the second waits, then is refused
    rx, ry, peak = pair(('mirror-add', {'item': 111, 'link': U + 'same.mp4'}), ('mirror-add', {'item': 111, 'link': U + 'same.mp4'}), AUTHOR_LOCKED)
    ok = rx['ok'] and not ry['ok'] and 'ValidationException' in ry['error'] and mirrors_of(111) == [U + 'm910.mp4', U + 'same.mp4']
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def s2():   # the same link on two materials of the same author: one mirror (refused after waiting on the author)
    rx, ry, peak = pair(('mirror-add', {'item': 111, 'link': U + 'pair.mp4'}), ('mirror-add', {'item': 112, 'link': U + 'pair.mp4'}), AUTHOR_LOCKED)
    ok = rx['ok'] and not ry['ok'] and n(f"select count(*) n from nuke_islamic_mirror where link = '{U}pair.mp4'") == 1
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def s3():   # opposite moves with a series / group change: both succeed, counters exact
    rx, ry, peak = pair(('move', {'item': 111, 'author': 8, 'group': 31, 'series': 41}), ('move', {'item': 201, 'author': 7, 'group': 30, 'series': 40}))
    ok = rx['ok'] and ry['ok'] and q('select id, author, ser_id, group_id from nuke_islamic_khotab where id in (111, 201) order by id') == [
        {'id': 111, 'author': 8, 'ser_id': 41, 'group_id': 31}, {'id': 201, 'author': 7, 'ser_id': 40, 'group_id': 30}]
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def s3b():  # opposite author moves, no container change: no deadlock (one attempt each), counters exact
    rx, ry, peak = pair(('move', {'item': 101, 'author': 8, 'group': 0, 'series': 0}), ('move', {'item': 211, 'author': 7, 'group': 0, 'series': 0}))
    ok = rx['ok'] and ry['ok'] and rx['attempts'] == 1 and ry['attempts'] == 1 \
        and q('select id, author from nuke_islamic_khotab where id in (101, 211) order by id') == [{'id': 101, 'author': 8}, {'id': 211, 'author': 7}]
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def s4():   # reassignment to an author who already has the link + a mirror insert: refused by the CURRENT author
    rx, ry, peak = pair(('move', {'item': 301, 'author': 8, 'group': 0, 'series': 0}), ('mirror-add', {'item': 301, 'link': U + 'taken.mp4'}))
    ok = rx['ok'] and not ry['ok'] and 'الوصلة #900' in ry['error'] and mirrors_of(301) == []
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def s5():   # D21: the material deleted first, then a mirror insert: refused, no mirror, no audit row
    rx, ry, peak = pair(('delete', {'item': 101}), ('mirror-add', {'item': 101, 'link': U + 'late.mp4'}), r'^delete from nuke_islamic_khotab')
    ok = rx['ok'] and not ry['ok'] and 'KhotabMirrorTargetMissing' in ry['error'] and audits('add_mirror') == 0 \
        and n(f"select count(*) n from nuke_islamic_mirror where link = '{U}late.mp4'") == 0
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def s5b():  # the mirror inserted first, then the material deleted: the mirror remains (D18)
    rx, ry, peak = pair(('mirror-add', {'item': 101, 'link': U + 'early.mp4'}), ('delete', {'item': 101}), r'^insert into nuke_islamic_mirror')
    ok = rx['ok'] and ry['ok'] and not exists('nuke_islamic_khotab', 101) and mirrors_of(101) == [U + 'early.mp4']
    return strict(ok and peak >= 1, rx, ry, waited=peak, allow_orphans=1)


def s6():   # a series creation + a delete in another series of the same group: no deadlock, one attempt each
    rx, ry, peak = pair(('create-series', {'series': 40, 'title': 'مادة', 'link': U + 'new.mp4'}), ('delete', {'item': 131}))
    ok = rx['ok'] and ry['ok'] and rx['attempts'] == 1 and ry['attempts'] == 1 and len(created(U + 'new.mp4')) == 1 and not exists('nuke_islamic_khotab', 131)
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def s7():   # forced deadlock, the mirror insert as victim: retried; one mirror, counter + 1, exactly two audit rows
    rb, ry, peak, dl = forced('select id from nuke_islamic_authors where id = 7 for update', 'select id from nuke_islamic_khotab where id = 101 for update',
                              ('mirror-add', {'item': 101, 'link': U + 'retry.mp4'}))
    ok = rb['ok'] and ry['ok'] and (ry.get('attempts') or 0) >= 2 and mirrors_of(101) == [U + 'retry.mp4'] and audits('add_mirror') == 2
    return strict(ok and dl, rb, ry, waited=peak, deadlock_detected=dl)


def s7b():  # forced deadlock, the single delete as victim: retried; one deletion, counters - 1, exactly one del_item
    rb, ry, peak, dl = forced('select id from nuke_islamic_authors where id = 7 for update', 'select id from nuke_islamic_khotab where id = 101 for update',
                              ('delete', {'item': 101}))
    ok = rb['ok'] and ry['ok'] and (ry.get('attempts') or 0) >= 2 and not exists('nuke_islamic_khotab', 101) and audits('del_item', 'item', 101) == 1
    return strict(ok and dl, rb, ry, waited=peak, deadlock_detected=dl)


def s8():   # opposite mirror moves between two materials: both succeed, counters exact
    rx, ry, peak = pair(('mirror-move', {'mirror': 910, 'target': 112}), ('mirror-move', {'mirror': 911, 'target': 111}))
    ok = rx['ok'] and ry['ok'] and q('select id, khid from nuke_islamic_mirror where id in (910, 911) order by id') == [{'id': 910, 'khid': 112}, {'id': 911, 'khid': 111}]
    return strict(ok and peak >= 1, rx, ry, waited=peak)


def s9():   # an edit with a location change + a move of a sibling: serialized on the owners, both succeed
    rx, ry, peak = pair(('update', {'item': 111, 'location': 1}), ('move', {'item': 112, 'author': 7, 'group': 30, 'series': 43}))
    ok = rx['ok'] and ry['ok'] and n('select location_id n from nuke_islamic_khotab where id = 111') == 1 \
        and q('select ser_id, group_id from nuke_islamic_khotab where id = 112') == [{'ser_id': 43, 'group_id': 30}]
    return strict(ok and peak >= 1, rx, ry, waited=peak)


SCEN = {'S1': s1, 'S2': s2, 'S3': s3, 'S3b': s3b, 'S4': s4, 'S5': s5, 'S5b': s5b, 'S6': s6, 'S7': s7, 'S7b': s7b, 'S8': s8, 'S9': s9}
