"""RESTORED — Phase 3 family lifecycle scenarios FC1–FC9 (design §22.7). Fixture p3: family 1 = 501 (author 7),
502 (8), 503 (9); family 2 = the 11-member family of p5; family 3 = 521 (author 20), 522 (author 21). FC9 (D28) is
sequential by nature: a stale member row on the id the next copy will receive, read from the real AUTO_INCREMENT.
Run: python3 run.py <engine> phase3"""
from restored import *  # noqa: F401,F403

FIXTURE = 'p3'


def members(family):
    return [int(r['khotab_id']) for r in q(f'select khotab_id from khotab_material_family_members where family_id = {family} order by position')]


def family_exists(f):
    return n(f'select count(*) n from khotab_material_families where id = {f}') == 1


def fc1():  # two members of a three-member family deleted at once: the family is kept with the survivor
    rx, ry, peak = pair(('delete', {'item': 501}), ('delete', {'item': 502}))
    ok = rx['ok'] and ry['ok'] and family_exists(1) and members(1) == [503]
    return verdict(ok and peak >= 1, rx, ry, waited=peak)


def fc2():  # the last two members deleted at once: the family is removed exactly once
    rx, ry, peak = pair(('delete', {'item': 521}), ('delete', {'item': 522}))
    ok = rx['ok'] and ry['ok'] and not family_exists(3) and audits('del_family', 'family', 3) == 1
    return verdict(ok and peak >= 1, rx, ry, waited=peak)


def fc3():  # one member deleted while another is reassigned to the deleting member's author
    rx, ry, peak = pair(('delete', {'item': 501}), ('move', {'item': 502, 'author': 7, 'group': 0, 'series': 0}))
    ok = rx['ok'] and ry['ok'] and members(1) == [502, 503] and n('select author n from nuke_islamic_khotab where id = 502') == 7
    return verdict(ok and peak >= 1, rx, ry, waited=peak)


def fc4():  # the same member reassigned, then deleted: serialized on L1
    rx, ry, peak = pair(('move', {'item': 502, 'author': 7, 'group': 0, 'series': 0}), ('delete', {'item': 502}))
    ok = rx['ok'] and ry['ok'] and not exists('nuke_islamic_khotab', 502) and members(1) == [501, 503]
    return verdict(ok and peak >= 1, rx, ry, waited=peak)


def fc4b():  # the same member deleted, then reassigned: the move gets 404 and writes nothing
    rx, ry, peak = pair(('delete', {'item': 502}), ('move', {'item': 502, 'author': 7, 'group': 0, 'series': 0}))
    ok = rx['ok'] and not ry['ok'] and 'HttpException' in ry['error'] and members(1) == [501, 503] and audits('move_item') == 0
    return verdict(ok and peak >= 1, rx, ry, waited=peak)


def fc5():  # a creation holding an author lock while a member of another family with that author is deleted
    rx, ry, peak = pair(('create-author', {'author': 7, 'title': 'مادة', 'link': U + 'new.mp4', 'additional': [20]}), ('delete', {'item': 501}), ALL_AUTHORS_LOCKED)
    new = created(U + 'new.mp4')
    fam = q(f'select family_id f from khotab_material_family_members where khotab_id = {new[0]}') if new else []
    ok = rx['ok'] and ry['ok'] and len(new) == 2 and len(fam) == 1 and members(fam[0]['f']) == new and members(1) == [502, 503]
    return verdict(ok and peak >= 1, rx, ry, waited=peak)


def fc6():  # two creations with overlapping authors: two disjoint, complete families
    rx, ry, peak = pair(('create-author', {'author': 7, 'title': 'مادة', 'link': U + 'x.mp4', 'additional': [8]}),
                        ('create-author', {'author': 9, 'title': 'مادة', 'link': U + 'y.mp4', 'additional': [8]}), ALL_AUTHORS_LOCKED)
    xs, ys = created(U + 'x.mp4'), created(U + 'y.mp4')
    fams = [q(f'select family_id f from khotab_material_family_members where khotab_id = {i[0]}')[0]['f'] for i in (xs, ys) if i]
    ok = rx['ok'] and ry['ok'] and len(fams) == 2 and fams[0] != fams[1] and members(fams[0]) == xs and members(fams[1]) == ys
    return verdict(ok and peak >= 1, rx, ry, waited=peak)


def fc7():  # forced deadlock, the delete as victim (author lock first)
    rb, ry, peak, dl = forced('select id from nuke_islamic_authors where id = 7 for update', 'select id from nuke_islamic_khotab where id = 501 for update',
                              ('delete', {'item': 501}))
    ok = rb['ok'] and ry['ok'] and (ry.get('attempts') or 0) >= 2 and members(1) == [502, 503] and audits('del_item', 'item', 501) == 1
    return verdict(ok and dl, rb, ry, waited=peak, deadlock_detected=dl)


def fc7b():  # forced deadlock, the delete as victim (its member row first — L5)
    rb, ry, peak, dl = forced('select id from khotab_material_family_members where khotab_id = 501 for update', 'select id from nuke_islamic_khotab where id = 501 for update',
                              ('delete', {'item': 501}))
    ok = rb['ok'] and ry['ok'] and (ry.get('attempts') or 0) >= 2 and members(1) == [502, 503] and audits('del_item', 'item', 501) == 1
    return verdict(ok and dl, rb, ry, waited=peak, deadlock_detected=dl)


def fc8():  # forced deadlock, the creation as victim: retried; one family, two add_item rows, one add_family
    rb, ry, peak, dl = forced('select id from nuke_islamic_authors where id = 8 for update', 'select id from nuke_islamic_authors where id = 7 for update',
                              ('create-author', {'author': 7, 'title': 'مادة', 'link': U + 'new.mp4', 'additional': [8]}))
    new = created(U + 'new.mp4')
    ok = rb['ok'] and ry['ok'] and (ry.get('attempts') or 0) >= 2 and len(new) == 2 and audits('add_item') == 2 and audits('add_family') == 1 \
        and n('select count(*) n from khotab_material_families') == 4
    return verdict(ok and dl, rb, ry, waited=peak, deadlock_detected=dl)


def fc9():  # D28 on the real AUTO_INCREMENT: a stale member row on the next copy's id — refused atomically, then retried
    nxt = n("select auto_increment n from information_schema.tables where table_schema = database() and table_name = 'nuke_islamic_khotab'")
    q('insert into khotab_material_families (id, primary_khotab_id, created_by_admin_id, created_at) values (99, 999999, 1, 1600000000)')
    q(f'insert into khotab_material_family_members (family_id, khotab_id, position, material_time, author_id_at_creation, created_at) values (99, {nxt + 1}, 1, 1600000001, 8, 1600000000)')
    snap = lambda: [n('select count(*) n from nuke_islamic_khotab'), n('select count(*) n from admin_audit_log'), q('select id, vedio, audio from nuke_islamic_authors order by id'),  # noqa: E731
                    q('select * from khotab_material_family_members where family_id = 99'), n('select count(*) n from khotab_material_families')]
    before = snap()
    r1 = done(start('create-author', {'author': 7, 'title': 'مادة', 'link': U + 'd28.mp4', 'additional': [8]}))
    refused = (not r1['ok']) and '"additional_authors"' in r1['error'] and snap() == before
    r2 = done(start('create-author', {'author': 7, 'title': 'مادة', 'link': U + 'd28.mp4', 'additional': [8]}))
    new = created(U + 'd28.mp4')
    ok = refused and r2['ok'] and len(new) == 2 and min(new) > nxt + 1 and q('select * from khotab_material_family_members where family_id = 99') == before[3]
    return verdict(ok, r1, r2, next_id=nxt, retried_ids=new)


SCEN = {'FC1': fc1, 'FC2': fc2, 'FC3': fc3, 'FC4': fc4, 'FC4b': fc4b, 'FC5': fc5, 'FC6': fc6, 'FC7': fc7, 'FC7b': fc7b, 'FC8': fc8, 'FC9': fc9}
