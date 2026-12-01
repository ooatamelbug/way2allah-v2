#!/usr/bin/env python3
"""Migration and code-rollback rehearsal (final verification §8, §9) on the disposable database of one engine.

    python3 rehearsal/rehearse.py <my57|maria> <previous-release-tree>

<previous-release-tree> is the release being upgraded: `git archive 8fc84f8` with its own copy of vendor/ (no .env:
its database settings come only from this script's environment, pointing at the disposable database). Both trees
are served through the real HTTP lab (http/up.sh: Apache + mod_fcgid + php-cgi), one after the other, as a code
switch does. Steps, in the mandatory release order:

 1. the previous release's database: the large legacy fixture (p1L, ~105k materials), the family tables absent;
 2. backup and verify: a dump, restored into a scratch database of the same server, every table checksum compared;
 3. the previous runtime, smoke-tested;
 4. install the approved migration file (into the previous tree — the code is not switched yet);
 5. apply it (`artisan migrate --database=main --path=…`, the previous tree);
 6. verify the schema: exactly two new tables, their three indexes, no foreign key; every legacy table's definition
    and checksum unchanged; both tables empty (no backfill);
 7. the mixed window: the previous runtime with the tables present, smoke-tested; it writes no family row;
 8. activate the candidate; clear only the caches the switch needs (views, routes, config);
 9. smoke tests on the candidate: a historical material managed (edit, mirror, delete), a new multi-author creation
    with a mirror forming a valid family, the family panel, a family mirror insertion, a bulk-deletion review
    cancelled, a single delete of a family member;
10. code rollback: the previous runtime again, with the tables populated: public and admin workflows, including the
    deletion and the reassignment of a family member; the family tables are never written; the migration record stays;
11. return to the candidate: the verified memberships are intact, the member deleted by the previous release is an
    inert row that is skipped (D13/D28) and never removed automatically.
Writes one JSON line per step and a summary to stdout."""
import hashlib
import json
import os
import re
import subprocess
import sys
import time

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
APP = os.path.dirname(os.path.dirname(ROOT))
if len(sys.argv) != 3 or sys.argv[1] not in ('my57', 'maria') or not os.path.isfile(os.path.join(sys.argv[2], 'artisan')):
    sys.exit(__doc__)
ENGINE, PREV = sys.argv[1], os.path.abspath(sys.argv[2])
os.environ['W2A_CONC_ENGINE'] = ENGINE
sys.path.insert(0, os.path.join(ROOT, 'lib'))
sys.path.insert(0, os.path.join(ROOT, 'http'))
import conc  # noqa: E402
from conc import n, q  # noqa: E402
from client import Session  # noqa: E402

MIGRATION = '2026_11_28_100000_create_khotab_material_family_tables.php'
FAMILY = ('khotab_material_families', 'khotab_material_family_members')
VAR = os.path.join(ROOT, 'var')
steps = {}


def record(name, ok, **evidence):
    steps[name] = {'pass': bool(ok), **evidence}
    print(json.dumps({name: steps[name]}, ensure_ascii=False), flush=True)


def sh(*args, env=None, cwd=None, check=True):
    out = subprocess.run(list(args), capture_output=True, text=True, env=env, cwd=cwd)
    if check and out.returncode != 0:
        raise RuntimeError(' '.join(args)[:120] + ': ' + (out.stderr or out.stdout)[-600:])
    return out


def legacy_tables():
    return [r['t'] for r in q("select table_name t from information_schema.tables where table_schema = database() and table_name not in "
                               "('migrations', 'w2a_concurrency_marker', 'khotab_material_families', 'khotab_material_family_members') order by table_name")]


def definitions(tables):
    out = {}
    for t in tables:
        create = q(f'show create table `{t}`')[0]
        out[t] = hashlib.sha256(re.sub(r' AUTO_INCREMENT=\d+', '', create.get('Create Table') or create.get('Create View') or '').encode()).hexdigest()[:16]
    return out


def checksums(tables):
    rows = q('checksum table ' + ', '.join(f'`{t}`' for t in tables))
    return {r['Table'].split('.')[-1]: r['Checksum'] for r in rows}


def lab(tree):
    sh(os.path.join(ROOT, 'http', 'down.sh'), check=False)
    env = dict(os.environ, W2A_CONC_HTTP_SRC=tree)
    sh(os.path.join(ROOT, 'http', 'up.sh'), ENGINE, env=env)


def prev_env():
    """The previous tree's artisan, pointed ONLY at the disposable database (no .env in that tree)."""
    cfg = json.load(open(os.path.join(VAR, f'{ENGINE}.json')))
    return dict(os.environ, APP_ENV='local', APP_KEY='base64:' + 'A' * 43 + '=', DB_CONNECTION='sqlite', DB_DATABASE=os.path.join(VAR, 'rehearsal-default.sqlite'),
                DB_MAIN_HOST='127.0.0.1', DB_MAIN_PORT=str(cfg['port']), DB_MAIN_DATABASE='w2a_conc', DB_MAIN_USERNAME='w2a_conc_user',
                DB_MAIN_PASSWORD=open(os.path.join(VAR, f'{ENGINE}.pw')).read().strip(), CACHE_STORE='array', SESSION_DRIVER='array')


def family_state():
    return [q(f'select * from {t} order by id') for t in FAMILY]


def ok_status(r, *codes):
    return r.status in (codes or (200,))


def public_smoke(ids):
    s = Session()
    pages = {f'/khotab-item-{i}.htm': s.get(f'/khotab-item-{i}.htm').status for i in ids}
    pages['/khotab-series-40.htm'] = s.get('/khotab-series-40.htm').status
    pages['/khotab-series-40.grx'] = s.get('/khotab-series-40.grx').status
    return pages


def creation(s, link, additional, mirrors=()):
    s.get('/admincp/khotab/authors/7/video/items/create')
    data = {'link': link, 'title': 'مادة الاختبار ' + link[-12:], 'size': '1', 'Location': '0', 'newslist': '1', 'additional_authors[]': [str(a) for a in additional]}
    for i, m in enumerate(mirrors):
        data[f'mirrors[{i}][link]'] = m
        data[f'mirrors[{i}][vedio]'] = '1'
    return s.post('/admincp/khotab/authors/7/video/items', data)


def admin_smoke(tag, edit_id, mirror_id, delete_id):
    s = Session().login('conc-super')
    out = {'edit_page': s.get(f'/admincp/khotab/items/{edit_id}/edit').status}
    out['update'] = s.post(f'/admincp/khotab/items/{edit_id}', {'title': f'تعديل {tag}', 'Location': '0'}, method='PUT').status
    s.get(f'/admincp/mirrors/khotab/items/{mirror_id}')
    out['mirror'] = s.post(f'/admincp/mirrors/khotab/items/{mirror_id}', {'link': conc.U + f'{tag}-mirror.mp4', 'vedio': '1'}).status
    s.get(f'/admincp/khotab/items/{delete_id}/delete')
    out['delete'] = s.post(f'/admincp/khotab/items/{delete_id}', {}, method='DELETE').status
    out['creation'] = creation(s, conc.U + f'{tag}-new.mp4', [8]).status
    ok = out == {'edit_page': 200, 'update': 302, 'mirror': 302, 'delete': 302, 'creation': 302} \
        and n(f"select count(*) n from nuke_islamic_mirror where link = '{conc.U}{tag}-mirror.mp4'") == 1 \
        and n(f'select count(*) n from nuke_islamic_khotab where id = {delete_id}') == 0 and len(conc.created(conc.U + f'{tag}-new.mp4')) == 2
    return ok, out, s


def main():
    if not os.path.isfile(os.path.join(VAR, 'browser.sqlite')):
        sh('cp', os.path.join(APP, 'database', 'database.sqlite'), os.path.join(VAR, 'browser.sqlite'))
    sh('cp', os.path.join(VAR, 'browser.sqlite'), os.path.join(VAR, 'rehearsal-default.sqlite'))
    assert not os.path.exists(os.path.join(PREV, '.env')), 'the previous tree must have no .env (its settings come from this script only)'

    # 1. the previous release's database
    sh('php', os.path.join(ROOT, 'browser', 'seed.php'), ENGINE, 'rehearsal')
    q('drop table if exists khotab_material_family_members')
    q('drop table if exists khotab_material_families')
    q("delete from migrations where migration like '%khotab_material_family%'")
    record('1_previous_database', not any(n(f"select count(*) n from information_schema.tables where table_schema = database() and table_name = '{t}'") for t in FAMILY),
           materials=n('select count(*) n from nuke_islamic_khotab'), tables=len(legacy_tables()))

    # 2. backup and verify (root of the disposable server; the dump goes to var/, never printed)
    tables = legacy_tables()
    before_sums, before_defs = checksums(tables), definitions(tables)
    dump = os.path.join(VAR, f'rehearsal-backup-{ENGINE}.sql')
    container = json.load(open(os.path.join(VAR, f'{ENGINE}.json')))['container']
    client = 'mariadb' if ENGINE == 'maria' else 'mysql'
    dumper = 'mariadb-dump' if ENGINE == 'maria' else 'mysqldump'
    pw = 'MARIADB_ROOT_PASSWORD' if ENGINE == 'maria' else 'MYSQL_ROOT_PASSWORD'
    with open(dump, 'w') as fh:
        subprocess.run(['docker', 'exec', container, 'sh', '-c', f'{dumper} -uroot -p"${pw}" --single-transaction --routines --triggers w2a_conc 2>/dev/null'], stdout=fh, check=True)
    digest = hashlib.sha256(open(dump, 'rb').read()).hexdigest()
    root_sql = lambda sql: subprocess.run(['docker', 'exec', '-i', container, 'sh', '-c', f'{client} -uroot -p"${pw}" -N 2>/dev/null'], input=sql, capture_output=True, text=True, check=True).stdout  # noqa: E731
    root_sql('DROP DATABASE IF EXISTS w2a_conc_restore; CREATE DATABASE w2a_conc_restore CHARACTER SET utf8 COLLATE utf8_unicode_ci;')
    subprocess.run(['docker', 'exec', '-i', container, 'sh', '-c', f'{client} -uroot -p"${pw}" w2a_conc_restore 2>/dev/null'], stdin=open(dump), check=True)
    restored = dict(line.split('\t')[:2] for line in root_sql('CHECKSUM TABLE ' + ', '.join(f'w2a_conc_restore.`{t}`' for t in tables) + ';').strip().splitlines())
    restored = {k.split('.')[-1]: (int(v) if v not in ('NULL', '') else None) for k, v in restored.items()}
    root_sql('DROP DATABASE w2a_conc_restore;')
    record('2_backup_verified', restored == before_sums, dump_sha256=digest[:16], tables=len(tables))

    # 3. the previous runtime
    lab(PREV)
    ok3, out3, _ = admin_smoke('prev', 121, 101, 122)
    pub3 = public_smoke([101, 111])
    record('3_previous_runtime', ok3 and set(pub3.values()) == {200}, admin=out3, public=pub3)

    # 4 + 5. install the approved migration file into the previous tree and apply it with the previous tree's artisan
    sh('cp', os.path.join(APP, 'database', 'migrations', MIGRATION), os.path.join(PREV, 'database', 'migrations', MIGRATION))
    tables = legacy_tables()
    mid_sums, mid_defs = checksums(tables), definitions(tables)
    sh('php', os.path.join(ROOT, 'lib', 'sql.php'), ENGINE, 'query', 'SELECT 1 AS marker_ok')   # fail closed first
    t0 = time.time()
    mig = sh('php', 'artisan', 'migrate', '--database=main', '--path=database/migrations/' + MIGRATION, '--force', env=prev_env(), cwd=PREV)
    record('4_5_migration_applied', 'DONE' in mig.stdout or 'Migrated' in mig.stdout or 'Running' in mig.stdout, seconds=round(time.time() - t0, 2),
           output=re.sub(r'\s+', ' ', mig.stdout)[-200:])

    # 6. verify the schema
    idx = q("select table_name t, index_name i, non_unique u, group_concat(column_name order by seq_in_index) c from information_schema.statistics "
            "where table_schema = database() and table_name like 'khotab_material_famil%' group by table_name, index_name, non_unique order by t, i")
    fks = n("select count(*) n from information_schema.referential_constraints where constraint_schema = database() and (table_name like 'khotab_material_famil%' or referenced_table_name like 'khotab_material_famil%')")
    engines = q("select table_name t, engine e, table_collation c from information_schema.tables where table_schema = database() and table_name like 'khotab_material_famil%' order by t")
    after_sums, after_defs = checksums(tables), definitions(tables)
    new_tables = sorted(set(r['t'] for r in q("select table_name t from information_schema.tables where table_schema = database()")) - set(tables) - {'migrations', 'w2a_concurrency_marker'})
    rows = [n(f'select count(*) n from {t}') for t in FAMILY]
    recorded = n(f"select count(*) n from migrations where migration = '{MIGRATION[:-4]}'")
    expect_idx = [{'t': 'khotab_material_families', 'i': 'PRIMARY', 'u': 0, 'c': 'id'}, {'t': 'khotab_material_families', 'i': 'idx_kmf_primary', 'u': 1, 'c': 'primary_khotab_id'},
                  {'t': 'khotab_material_family_members', 'i': 'PRIMARY', 'u': 0, 'c': 'id'}, {'t': 'khotab_material_family_members', 'i': 'uq_kmfm_family_position', 'u': 0, 'c': 'family_id,position'},
                  {'t': 'khotab_material_family_members', 'i': 'uq_kmfm_khotab', 'u': 0, 'c': 'khotab_id'}]
    key = lambda r: (r['t'], r['i'])  # noqa: E731  (the collation orders index names case-insensitively)
    ok6 = new_tables == sorted(FAMILY) and sorted(idx, key=key) == sorted(expect_idx, key=key) and fks == 0 and after_sums == mid_sums and after_defs == mid_defs == before_defs and rows == [0, 0] and recorded == 1 \
        and all(e['e'] == 'InnoDB' and e['c'] == 'utf8mb4_unicode_ci' for e in engines)
    record('6_schema_verified', ok6, new_tables=new_tables, indexes=len(idx), foreign_keys=fks, legacy_definitions_unchanged=after_defs == before_defs,
           legacy_data_unchanged_by_migration=after_sums == mid_sums, family_rows=rows, migration_recorded=recorded)

    # 7. the mixed window: the previous runtime with the tables present
    ok7, out7, _ = admin_smoke('mixed', 111, 113, 131)
    record('7_mixed_window_previous_runtime', ok7 and [n(f'select count(*) n from {t}') for t in FAMILY] == [0, 0], admin=out7, family_rows_written=0)

    # 8 + 9. activate the candidate (a fresh copy: views compile anew; no route / config cache exists) and smoke-test it
    lab(APP)
    s = Session().login('conc-super')
    hist = {'edit': s.get('/admincp/khotab/items/112/edit').status, 'mirror_page': s.get('/admincp/mirrors/khotab/items/112').status}
    hist['mirror'] = s.post('/admincp/mirrors/khotab/items/112', {'link': conc.U + 'cand-hist.mp4', 'vedio': '1'}).status
    s.get('/admincp/khotab/items/132/delete')
    hist['delete'] = s.post('/admincp/khotab/items/132', {}, method='DELETE').status
    c = creation(s, conc.U + 'cand-family.mp4', [8, 9], [conc.U + 'cand-family-m.mp4'])
    fam_ids = conc.created(conc.U + 'cand-family.mp4')
    fam = q('select family_id f, khotab_id k, material_time t from khotab_material_family_members order by position')
    valid = len(fam_ids) == 3 and [r['k'] for r in fam] == fam_ids and all(n(f"select time n from nuke_islamic_khotab where id = {r['k']}") == r['t'] for r in fam)
    panel = all('data-family-panel' in s.get(f'/admincp/khotab/items/{i}/edit').body for i in fam_ids)
    page = f'/admincp/mirrors/khotab/items/{fam_ids[0]}'
    s.get(page)
    fm = s.post(page, {'link': conc.U + 'cand-fam-bulk.mp4', 'vedio': '1', 'family_form': '1', 'targets[]': [str(i) for i in fam_ids]}).status
    s.get(f'/admincp/khotab/items/{fam_ids[0]}/delete')
    rv = s.post(f'/admincp/khotab/items/{fam_ids[0]}/delete/review', {'scope': 'family'}).status
    review = s.get(f'/admincp/khotab/items/{fam_ids[0]}/delete/review')
    cancelled = s.get(f'/admincp/khotab/items/{fam_ids[0]}/delete').status == 200 and n('select count(*) n from nuke_islamic_khotab where id in (' + ','.join(map(str, fam_ids)) + ')') == 3
    s.get(f'/admincp/khotab/items/{fam_ids[2]}/delete')
    single = s.post(f'/admincp/khotab/items/{fam_ids[2]}', {}, method='DELETE').status
    members_left = [r['k'] for r in q('select khotab_id k from khotab_material_family_members order by position')]
    pub9 = public_smoke([fam_ids[0], 101])
    # D18: the deleted member's own mirrors (its creation mirror and the family mirror) stay as orphans, by design
    deleted_mirrors = n(f'select count(*) n from nuke_islamic_mirror where khid = {fam_ids[2]}')
    inv9 = conc.inv(allow_orphans=deleted_mirrors)
    ok9 = hist == {'edit': 200, 'mirror_page': 200, 'mirror': 302, 'delete': 302} and c.status == 302 and valid and panel and fm == 302 \
        and n(f"select count(*) n from nuke_islamic_mirror where link = '{conc.U}cand-fam-bulk.mp4'") == 3 and rv == 302 and 'name="nonce"' in review.body and cancelled \
        and single == 302 and members_left == fam_ids[:2] and set(pub9.values()) == {200} and all(v == 0 for v in inv9.values())
    record('8_9_candidate_smoke', ok9, historical=hist, creation=c.status, family_valid=valid, panel_on_every_member=panel, family_mirror=fm,
           review_cancelled=cancelled, single_member_delete=single, public=pub9, invariants_off={k: v for k, v in inv9.items() if v})

    # 10. code rollback: the previous runtime with populated family tables
    os.remove(os.path.join(PREV, 'database', 'migrations', MIGRATION))   # the previous release does not ship the file
    fam_before = family_state()
    lab(PREV)
    p = Session().login('conc-super')
    r10 = {'edit_member': p.get(f'/admincp/khotab/items/{fam_ids[0]}/edit').status, 'mirror_member': p.get(f'/admincp/mirrors/khotab/items/{fam_ids[0]}').status}
    p.get(f'/admincp/mirrors/khotab/items/{fam_ids[0]}')
    r10['mirror_add'] = p.post(f'/admincp/mirrors/khotab/items/{fam_ids[0]}', {'link': conc.U + 'prev-member-m.mp4', 'vedio': '1'}).status
    p.get(f'/admincp/khotab/items/{fam_ids[1]}/move')
    r10['move_member'] = p.post(f'/admincp/khotab/items/{fam_ids[1]}/move', {'author_id': '9', 'group_id': '0', 'ser_id': '0'}, method='PUT').status
    p.get(f'/admincp/khotab/items/{fam_ids[0]}/delete')
    r10['delete_member'] = p.post(f'/admincp/khotab/items/{fam_ids[0]}', {}, method='DELETE').status
    pub10 = public_smoke([fam_ids[1], 101])
    status = sh('php', 'artisan', 'migrate:status', '--database=main', env=prev_env(), cwd=PREV, check=False)
    again = sh('php', 'artisan', 'migrate', '--database=main', '--force', '--pretend', env=prev_env(), cwd=PREV, check=False)
    fam_after = family_state()
    checks10 = {'operations': r10 == {'edit_member': 200, 'mirror_member': 200, 'mirror_add': 302, 'move_member': 302, 'delete_member': 302},
                'public': set(pub10.values()) == {200}, 'family_tables_unchanged': fam_after == fam_before,
                'migration_record_kept': n(f"select count(*) n from migrations where migration = '{MIGRATION[:-4]}'") == 1,
                # the previous release's migrate never touches the family tables (its other pending migrations — download
                # telemetry — were simply never applied to this disposable database)
                'previous_migrate_ignores_family': 'khotab_material_famil' not in (again.stdout or '')}
    ok10 = all(checks10.values())
    record('10_code_rollback_previous_runtime', ok10, checks=checks10, operations=r10, public=pub10, family_tables_unchanged=fam_after == fam_before,
           previous_migrate_pretend=re.sub(r'\s+', ' ', again.stdout)[-160:])

    # 11. return to the candidate: verified memberships intact; the member deleted by the previous release is inert
    lab(APP)
    s = Session().login('conc-super')
    panel11 = s.get(f'/admincp/khotab/items/{fam_ids[1]}/edit').body
    inert = q(f'select khotab_id k from khotab_material_family_members where khotab_id = {fam_ids[0]}')
    shown = [int(x) for x in re.findall(r"data-fam-member=\"(\d+)\"", panel11)]
    s.get(f'/admincp/khotab/items/{fam_ids[1]}/delete')
    d11 = s.post(f'/admincp/khotab/items/{fam_ids[1]}', {}, method='DELETE').status
    kept = n('select count(*) n from khotab_material_families') == 1 and q(f'select khotab_id k from khotab_material_family_members where khotab_id = {fam_ids[0]}') == inert
    ok11 = 'data-family-panel' not in panel11 or fam_ids[0] not in shown
    ok11 = ok11 and inert == [{'k': fam_ids[0]}] and d11 == 302 and kept
    record('11_return_to_candidate', ok11, inert_member_kept=inert == [{'k': fam_ids[0]}], deleted_member_shown=fam_ids[0] in shown,
           delete_after_return=d11, family_kept_by_inert_row=kept)

    sh(os.path.join(ROOT, 'http', 'down.sh'), check=False)
    for f in (dump, os.path.join(VAR, 'rehearsal-default.sqlite')):
        if os.path.exists(f):
            os.remove(f)
    print(json.dumps({'summary': {k: v['pass'] for k, v in steps.items()}, 'engine': ENGINE, 'version': q('select version() v')[0]['v']}))


if __name__ == '__main__':
    main()
