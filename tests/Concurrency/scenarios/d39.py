"""Final verification — D39 on the real engines: what removes a material's category-index rows, and that a failed bulk
deletion restores them. No application code writes khotab_category_index: the database does it, through
`fk_khotab_category` (khotab_category_index.khotab_id -> nuke_islamic_khotab.id ON DELETE CASCADE) and the trigger
`trg_khotab_after_delete` (DELETE FROM khotab_category_index WHERE khotab_id = OLD.id), both inside the deleting
statement and therefore inside its transaction. Every fixture material is in category 5 (lib/sql.php).

The temporary schema objects below exist ONLY in the disposable database and are removed by the scenario itself: a
BEFORE DELETE test trigger that aborts one delete (to fail a bulk deletion part-way), and — to show that either
mechanism alone suffices — the foreign key or the delete trigger dropped and recreated with their original definition.
Fixture p5. Run: python3 run.py <engine> d39"""
from conc import *  # noqa: F401,F403

FIXTURE = 'p5'
CAT = lambda ids: n('select count(*) n from khotab_category_index where khotab_id in (' + ','.join(map(str, ids)) + ')')  # noqa: E731
DELETE_TRIGGER = 'CREATE TRIGGER trg_khotab_after_delete AFTER DELETE ON nuke_islamic_khotab FOR EACH ROW BEGIN DELETE FROM khotab_category_index WHERE khotab_id = OLD.id; END'
FK = 'ALTER TABLE khotab_category_index ADD CONSTRAINT fk_khotab_category FOREIGN KEY (khotab_id) REFERENCES nuke_islamic_khotab (id) ON DELETE CASCADE'


def state():
    return [q('select category_id, khotab_id from khotab_category_index order by khotab_id, category_id'), q('select id from nuke_islamic_khotab order by id'),
            q('select family_id, khotab_id from khotab_material_family_members order by khotab_id'), n('select count(*) n from admin_audit_log'),
            q('select id, vedio, audio from nuke_islamic_authors order by id')]


def schema():
    fk = q("select delete_rule r from information_schema.referential_constraints where constraint_schema = database() and constraint_name = 'fk_khotab_category'")
    tr = q("select action_statement s from information_schema.triggers where trigger_schema = database() and trigger_name = 'trg_khotab_after_delete'")
    return {'fk': fk[0]['r'] if fk else None, 'delete_trigger': bool(tr)}


def bulk(item, scope, targets=()):
    r = done(start('bulk-review', {'item': item, 'scope': scope, 'targets': list(targets)}))
    assert r['ok'], r
    return done(start('bulk-execute', {'payload': r['result']}))


def d39a():   # a successful bulk deletion removes exactly the deleted materials' category rows
    before = CAT(range(601, 612))
    r = bulk(501, 'family')
    ok = r['ok'] and CAT([501, 502, 503]) == 0 and CAT(range(601, 612)) == before == 11 and CAT([101, 201, 202, 301]) == 4
    return verdict(ok, r, schema=schema())


def d39b():   # a bulk deletion that fails at its third target: every category row (and everything else) is restored
    q("CREATE TRIGGER conc_fail_delete BEFORE DELETE ON nuke_islamic_khotab FOR EACH ROW BEGIN IF OLD.id = 503 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'conc: forced failure'; END IF; END")
    try:
        before = state()
        r = bulk(501, 'selected', [501, 502, 503])
        after = state()
    finally:
        q('DROP TRIGGER IF EXISTS conc_fail_delete')
    ok = (not r['ok']) and 'forced failure' in r['error'] and after == before and CAT([501, 502, 503]) == 3 and r['queries'] > 0
    return verdict(ok, r, restored=after == before)


def d39c():   # the delete trigger alone (foreign key dropped) removes the rows
    q('ALTER TABLE khotab_category_index DROP FOREIGN KEY fk_khotab_category')
    try:
        mid = schema()
        r = done(start('delete', {'item': 101}))
        removed = CAT([101]) == 0
    finally:
        q(FK)
    return verdict(r['ok'] and removed and mid == {'fk': None, 'delete_trigger': True} and schema() == {'fk': 'CASCADE', 'delete_trigger': True}, r, during=mid)


def d39d():   # the foreign key alone (delete trigger dropped) removes the rows
    q('DROP TRIGGER trg_khotab_after_delete')
    try:
        mid = schema()
        r = done(start('delete', {'item': 301}))
        removed = CAT([301]) == 0
    finally:
        q(DELETE_TRIGGER)
    return verdict(r['ok'] and removed and mid == {'fk': 'CASCADE', 'delete_trigger': False} and schema() == {'fk': 'CASCADE', 'delete_trigger': True}, r, during=mid)


def d39e():   # the single delete through the shared deletion: the same removal, and a forced deadlock retry leaves it exact
    rb_b = blocker(2.0, HEAVY + ';select id from nuke_islamic_authors where id = 9 for update', 'select id from nuke_islamic_khotab where id = 503 for update')
    time.sleep(1.0)
    y = start('delete', {'item': 503})
    rb, ry = done(rb_b), done(y)
    ok = rb['ok'] and ry['ok'] and (ry.get('attempts') or 0) >= 2 and CAT([503]) == 0 and CAT([501, 502]) == 2
    return verdict(ok, rb, ry, retried=(ry.get('attempts') or 0) >= 2)


SCEN = {'D39a': d39a, 'D39b': d39b, 'D39c': d39c, 'D39d': d39d, 'D39e': d39e}
