"""Phase 6A — D36 on the real engines: a mirror link the `utf8` link column cannot store is refused with the localized
validation message (not a 500) on all three insertion paths, writing nothing; supported links (Arabic, BMP, the
percent-encoded form of the same characters) are accepted, and D31 duplicate detection still applies to them.
Fixture p5 (family 1 = 501 / 502 / 503). Run: python3 run.py <engine> phase6a"""
from conc import *  # noqa: F401,F403

FIXTURE = 'p5'
MSG = 'تحتوي الوصلة على أحرف لا يدعمها نظام التخزين الحالي'
EMOJI = U + 'lecture-\U0001F600.mp4'
EXT_B = U + '\U00020000.mp4'
ARABIC = U + 'محاضرة-الجمعة.mp4'
PCT = U + 'lecture-%F0%9F%98%80.mp4'


def written():
    return n("select count(*) n from nuke_islamic_mirror where id <> 900") + n("select count(*) n from admin_audit_log") \
        + n("select count(*) n from nuke_islamic_khotab where id > 611")


def refused(r, key='"link"'):
    e = r.get('error') or ''
    return (not r['ok']) and 'ValidationException' in e and MSG in e and key in e and 'QueryException' not in e


def paths(link):
    return [
        ('single', 'mirror-add', {'item': 301, 'link': link}, '"link"'),
        ('creation', 'create-author', {'author': 7, 'title': 'مادة', 'link': U + 'new.mp4', 'additional': [8],
                                       'mirrors': [{'link': U + 'ok.mp4', 'vedio': 1}, {'link': link, 'vedio': 1}]}, '"mirrors.1.link"'),
        ('family', 'family-mirror', {'item': 501, 'targets': [501, 503], 'link': link}, '"link"'),
    ]


def unsupported(link):
    out, ok = {}, True
    for name, op, args, key in paths(link):
        before = written()
        r = done(start(op, args))
        out[name] = {'refused_with_message': refused(r, key), 'nothing_written': written() == before, 'error': (r.get('error') or '')[:160]}
        ok = ok and out[name]['refused_with_message'] and out[name]['nothing_written']
    return verdict(ok, paths=out)


def d36a():   # an emoji (4-byte) link: refused on every path with the message, never a QueryException; nothing written
    return unsupported(EMOJI)


def d36b():   # a CJK extension-B character (4-byte) — the same
    return unsupported(EXT_B)


def d36c():   # supported links: Arabic and the percent-encoded form of the emoji are accepted on every path
    results = {}
    for name, op, args, key in paths(ARABIC):
        r = done(start(op, args))
        results[name] = r['ok']
        reset('p5')
    for name, op, args, key in paths(PCT):
        r = done(start(op, args))
        results[name + ' (percent-encoded)'] = r['ok']
        reset('p5')
    return verdict(all(results.values()), accepted=results)


def d36d():   # D31 still applies to supported links: the Arabic link on 501 (author 7) refuses it for 101 (author 7)
    a = done(start('mirror-add', {'item': 501, 'link': ARABIC}))
    b = done(start('mirror-add', {'item': 101, 'link': ARABIC}))
    c = done(start('family-mirror', {'item': 501, 'targets': [501, 502], 'link': ARABIC}))
    ok = a['ok'] and not b['ok'] and 'ValidationException' in (b.get('error') or '') and MSG not in (b.get('error') or '') \
        and not c['ok'] and 'target.501' in (c.get('error') or '') and mirrors_of(502) == []
    return verdict(ok, a, b, c)


SCEN = {'D36a': d36a, 'D36b': d36b, 'D36c': d36c, 'D36d': d36d}
