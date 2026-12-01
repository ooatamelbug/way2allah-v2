"""Final verification — D37 on the real engines: every stored text field of the creation and mirror insertion
workflows. Before D37 each of these was a 500 (1366 on the insert; 1267 on the material-link duplicate lookup); now a
4-byte character or invalid UTF-8 is refused by the action on the field's own key before any transaction, supported
Unicode is stored byte-identical, and a `utf8mb4` column gets no restriction (decided from the live column).
Fixture p5. Run: python3 run.py <engine> d37"""
from conc import *  # noqa: F401,F403

FIXTURE = 'p5'
EMOJI = '\U0001F600'
TEXT = 'خطبة «الإيمان» — 讲座 ① %F0%9F%98%80'
FIELDS = ['title', 'description', 'MoreInfo', 'meta_keywords', 'meta_description', 'link']
ENTRIES = {'create-author': {'author': 7}, 'create-group': {'group': 30}, 'create-series': {'series': 40}}


def state():
    return [n('select count(*) n from nuke_islamic_khotab'), n('select count(*) n from nuke_islamic_mirror'), n('select count(*) n from admin_audit_log'),
            n('select count(*) n from khotab_material_families'), q('select id, vedio, audio from nuke_islamic_authors order by id'),
            q('select id, count from nuke_islamic_groups order by id'), q('select id, count from nuke_islamic_series order by id')]


def args(entry, field, value, **more):
    a = {'title': 'عنوان المادة', 'link': U + f'{entry}-{field}.mp4', 'additional': [8], **ENTRIES[entry], **more}
    if field in ('title', 'link'):
        a[field] = value
    else:
        a['fields'] = {field: value}
    return a


def d37a():   # every field, every entry point: refused on its own key, nothing written
    before, out = state(), {}
    for entry in ENTRIES:
        for field in FIELDS:
            value = (U + f'x-{EMOJI}.mp4') if field == 'link' else f'نص {EMOJI}'
            r = done(start(entry, args(entry, field, value)))
            out[f'{entry}/{field}'] = (not r['ok']) and 'ValidationException' in r['error'] and r['error'].split('"')[1] == field
    return verdict(all(out.values()) and state() == before, checks=out)


def d37b():   # invalid UTF-8 refused the same way (the comment field of a group-flow creation)
    before = state()
    r = done(start('create-group', {'group': 30, 'title': 'عنوان المادة', 'link': U + 'bad.mp4', 'fields_hex': {'MoreInfo': b'bad-\xc3('.hex()}}))
    return verdict((not r['ok']) and '"MoreInfo"' in r['error'] and state() == before, r)


def d37c():   # mirror comments: the single path, the family path, a creation row — each refused, nothing written
    before = state()
    r1 = done(start('mirror-add', {'item': 101, 'link': U + 'c1.mp4', 'comment': f'تعليق {EMOJI}'}))
    r2 = done(start('family-mirror', {'item': 501, 'targets': [501, 502], 'link': U + 'c2.mp4', 'comment': EMOJI}))
    r3 = done(start('create-author', {'author': 7, 'title': 'مادة', 'link': U + 'c3.mp4', 'additional': [8],
                                      'mirrors': [mir('c3a'), {**mir('c3b'), 'comment': f'تعليق {EMOJI}'}]}))
    ok = all(not r['ok'] for r in (r1, r2, r3)) and '"comment"' in r1['error'] and '"comment"' in r2['error'] and '"mirrors.1.comment"' in r3['error']
    return verdict(ok and state() == before, r1, r2, r3)


def d37d():   # supported Unicode in every field, on every entry point and in a mirror comment: stored byte-identical
    out = {}
    for entry in ENTRIES:
        link = U + f'{entry}-محاضرة-%D9%85.mp4'
        a = {'title': TEXT, 'link': link, 'additional': [8], **ENTRIES[entry], 'mirrors': [{**mir(entry + '-m'), 'comment': TEXT}],
             'fields': {'description': TEXT, 'MoreInfo': TEXT, 'meta_keywords': TEXT, 'meta_description': TEXT}}
        r = done(start(entry, a))
        rows = q(f"select id, title, description, notes, meta_keywords, meta_description from nuke_islamic_khotab where link = '{link}' order by id")
        comments = [c['comment'] for c in q('select comment from nuke_islamic_mirror where khid in (' + ','.join(str(x['id']) for x in rows) + ') order by id')] if rows else []
        out[entry] = r['ok'] and len(rows) == 2 and all([x['title'], x['description'], x['notes'], x['meta_keywords'], x['meta_description']] == [TEXT] * 5 for x in rows) \
            and comments == [TEXT, TEXT]
    r = done(start('mirror-add', {'item': 101, 'link': U + 'محاضرة.mp4', 'comment': TEXT}))
    out['mirror-add'] = r['ok'] and q('select comment from nuke_islamic_mirror where khid = 101')[0]['comment'] == TEXT
    return verdict(all(out.values()), checks=out)


def d37e():   # the decision follows the live column: on a utf8mb4 title column (disposable copy only) the emoji is stored
    q('alter table nuke_islamic_khotab modify title varchar(250) character set utf8mb4 collate utf8mb4_unicode_ci default null')
    try:
        r = done(start('create-author', {'author': 7, 'title': f'عنوان {EMOJI}', 'link': U + 'mb4.mp4'}))
        stored = q(f"select title from nuke_islamic_khotab where link = '{U}mb4.mp4'")
        r2 = done(start('create-author', {'author': 7, 'title': 'عنوان', 'link': U + 'mb4b.mp4', 'fields': {'description': f'وصف {EMOJI}'}}))
    finally:   # this scenario's own rows only (utf8mb4 content cannot be converted back), then the original column
        q(f"delete from nuke_islamic_khotab where link in ('{U}mb4.mp4', '{U}mb4b.mp4')")
        q('update nuke_islamic_authors a set vedio = (select count(*) from nuke_islamic_khotab k where k.author = a.id and k.vedio = 1) where id = 7')
        q('alter table nuke_islamic_khotab modify title varchar(250) character set utf8 collate utf8_unicode_ci default null')
    restored = q("select character_set_name cs from information_schema.columns where table_schema = database() and table_name = 'nuke_islamic_khotab' and column_name = 'title'")[0]['cs']
    ok = r['ok'] and stored == [{'title': f'عنوان {EMOJI}'}] and (not r2['ok']) and '"description"' in r2['error'] and restored in ('utf8', 'utf8mb3')
    return verdict(ok, r, r2, restored_charset=restored)


SCEN = {'D37a': d37a, 'D37b': d37b, 'D37c': d37c, 'D37d': d37d, 'D37e': d37e}
