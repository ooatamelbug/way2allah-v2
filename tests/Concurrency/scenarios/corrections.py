"""Phase 4 corrections on the real engines (D31, D32). Fixture p4. Run: python3 run.py <engine> corrections

D31 — for every pair (a, b) of the corpus, three real decisions must agree:
  repeat   — a creation submitting mirrors [a, b] is refused on row 2 (within-submission comparison);
  creation — with `a` stored on author 8's material, a creation for authors 7 + 8 submitting [b] is refused;
  single   — with `a` stored on author 8's material 201, the single mirror insert of `b` on 202 is refused (OLD's rule).
Each decision starts from a fresh fixture. A link the utf8 column cannot store (4-byte characters) is reported, not
compared: it can never become an existing mirror (and OLD's duplicate query rejects it on MySQL 5.7, see the report).
D32 — a creation whose group / series changes section while the creation waits for its lock is re-authorized on the
locked row: a video-only moderator's creation is refused (403) and writes nothing; the same race on a change that
does not touch the section still succeeds (control)."""
from conc import *  # noqa: F401,F403

FIXTURE = 'p4'
B = U + 'd31/'
CORPUS = {
    'identical': (B + 'x.mp4', B + 'x.mp4'),
    'case': (B + 'Lecture.MP4', B + 'lecture.mp4'),
    'trailing space': (B + 'x.mp4', B + 'x.mp4 '),
    'trailing tab': (B + 'x.mp4', B + 'x.mp4\t'),
    'leading space': (B + 'x.mp4', ' ' + B + 'x.mp4'),
    'accent': (B + 'café.mp4', B + 'cafe.mp4'),
    'composed / decomposed': (B + 'café.mp4', B + 'café.mp4'),
    'arabic diacritics': (B + 'مُحَمَّد.mp4', B + 'محمد.mp4'),
    'arabic hamza': (B + 'أحمد.mp4', B + 'احمد.mp4'),
    'alef maksura / ya': (B + 'مصطفى.mp4', B + 'مصطفي.mp4'),
    'sharp s': (B + 'straße.mp4', B + 'strasse.mp4'),
    'full-width': (B + 'ｘ.mp4', B + 'x.mp4'),
    'ligature': (B + 'ﬁle.mp4', B + 'file.mp4'),
    'percent-encoded': (B + 'A.mp4', B + '%41.mp4'),
    'distinct': (B + 'x.mp4', B + 'y.mp4'),
    'supplementary (4-byte)': (B + '\U0001F600.mp4', B + '\U0001F603.mp4'),
}


def d31():
    cases = {}
    for name, (a, b) in CORPUS.items():
        reset('p4')
        repeat = done(start('create-author', {'author': 7, 'title': 'مادة', 'link': U + 'r.mp4', 'additional': [8], 'mirrors': [{'link': a, 'vedio': 1}, {'link': b, 'vedio': 1}]}))
        store = "insert into nuke_islamic_mirror (khid, link, comment, linksize, time, vedio, backupme) values (201, " \
            + json.dumps(a, ensure_ascii=False).replace('"', "'") + ", '', 0, 1, 1, 0)"
        reset('p4')
        stored = php('sql.php', ENGINE, 'query', store)
        storable = stored.returncode == 0 and 'affected' in stored.stdout
        single = None
        if storable:
            php('sql.php', ENGINE, 'query', 'update nuke_islamic_khotab set mirror = 2 where id = 201')
            single = done(start('mirror-add', {'item': 202, 'link': b}))
            reset('p4')
            php('sql.php', ENGINE, 'query', store)
            php('sql.php', ENGINE, 'query', 'update nuke_islamic_khotab set mirror = 2 where id = 201')
        creation = done(start('create-author', {'author': 7, 'title': 'مادة', 'link': U + 'c.mp4', 'additional': [8], 'mirrors': [{'link': b, 'vedio': 1}]}))
        decisions = {
            'repeat_refused': 'mirrors.1.link' in (repeat.get('error') or ''),
            'creation_refused': storable and 'mirrors.0.link' in (creation.get('error') or ''),
            'single_refused': storable and single is not None and (not single['ok']) and '"link"' in (single.get('error') or ''),
        }
        other_errors = [r.get('error') for r in (repeat, creation) + ((single,) if single else ())
                        if r and not r['ok'] and 'ValidationException' not in (r.get('error') or '')]
        agree = (decisions['repeat_refused'] == decisions['creation_refused'] == decisions['single_refused']) if storable else None
        cases[name] = {'equal': decisions['repeat_refused'], **decisions, 'storable': storable, 'agree': agree,
                       'unexpected_errors': [e[:200] for e in other_errors if e]}
    # Storable links: all three decisions agree and nothing but the duplicate refusal occurred. A link the utf8 column
    # cannot store (4-byte) is informational: it can never become an existing mirror to compare with.
    ok = all(c['agree'] and not c['unexpected_errors'] for c in cases.values() if c['storable'])
    return {'cases': cases, 'invariants': {}, 'pass': ok}


def section_race(op, container, table, change, additional=(), mirrors=(), expect_refused=True):
    blk = blocker(3.0, f"update {table} set {change} where id = {container}")
    time.sleep(0.8)   # the creation loads its container (committed: video) and waits for its lock inside the transaction
    target = {'group': container} if op == 'create-group' else {'series': container}
    x = start(op, {'title': 'مادة', 'link': U + 'sec.mp4', 'additional': list(additional), 'mirrors': list(mirrors), **target}, auth='video-only')
    peak = waits([blk, x])
    rb, rx = done(blk), done(x)
    made = created(U + 'sec.mp4')
    if expect_refused:
        ok = rb['ok'] and not rx['ok'] and 'AuthorizationException' in (rx.get('error') or '') and made == [] \
            and n("select count(*) n from nuke_islamic_mirror where id <> 900") == 0 and n("select count(*) n from admin_audit_log") == 0
    else:
        ok = rb['ok'] and rx['ok'] and len(made) == 1 + len(additional)
    return verdict(ok, rb, rx, waited=peak, race_observed=peak >= 1)


def d32a():   # group: section changes to audio while the creation waits on the group lock — refused, nothing written
    return section_race('create-group', 30, 'nuke_islamic_groups', 'vedio = 0')


def d32b():   # series: the same
    return section_race('create-series', 40, 'nuke_islamic_series', 'vedio = 0')


def d32c():   # group, multi-author with mirrors: the whole submission refused
    return section_race('create-group', 30, 'nuke_islamic_groups', 'vedio = 0', additional=(8, 9), mirrors=(mir('sec1'),))


def d32d():   # control: a concurrent change that keeps the section (the title) — the creation waits, then succeeds
    return section_race('create-group', 30, 'nuke_islamic_groups', "title = 'g30 renamed'", additional=(8,), expect_refused=False)


SCEN = {'D31': d31, 'D32a': d32a, 'D32b': d32b, 'D32c': d32c, 'D32d': d32d}
