# Khotab Material Family — production read-only pre-checks

**For:** the owner, to run on production before the release package is prepared.
**Nature:** every command and query below **only reads**: no write, no configuration change, no schema change. Nothing here was run by the implementer; production was not accessed.
**Date:** 2026-11-29 · candidate = working tree on `8fc84f8` (feature freeze, final verification).
**Outcome (added 2026-12-01):** the owner ran the production inspection on 2026-11-30. The results are recorded in `docs/production/baseline/2026-11-30-production-baseline.md`; the release was deployed on 2026-12-01 (`docs/production/releases/2026-11-30-khotab-family-grx.md`). The checklist below is unchanged.

Send the full output of each numbered block back unedited. Expected values come from the local verification (`khotab-material-family-final-verification.md`) and earlier owner-run production checks (`khotab-multi-author-material-investigation.md` §B1, 2026-11-25). An unexpected value is not necessarily a blocker; the "If different" column says what it would mean.

## 0. Variables (set them first; nothing is assumed)

```sh
# The Laravel application root: the directory that contains `artisan`. The owner recorded that production serves
# /home/w2acp/public_html, while some documents assume a separate application directory: confirm which applies.
APP=/path/to/the/laravel/application        # the directory containing artisan
WEB=/path/to/the/web/root                   # the directory containing index.php that the site serves
PHP=$(command -v php)                       # the CLI PHP the site's cron / deploy uses; may differ from the web PHP
cd "$APP" && ls artisan                     # must print: artisan
```

## 1. Application and infrastructure (shell, read-only)

| # | Check | Command | Expected / note | If different |
|---|---|---|---|---|
| 1.1 | PHP version and SAPI of the **web** requests | Create nothing. In cPanel → *MultiPHP Manager* / *PHP Selector*, note the version and handler for the domain. Then: `$PHP -v; $PHP -r 'echo php_ini_loaded_file(), PHP_EOL;'` | 8.3.x; handler `cgi` / `fcgi` / `lsapi` / `fpm` (record which) | report: the lab used Apache prefork + mod_fcgid and plain CGI (§4 of the final report) |
| 1.2 | Execution limits | `$PHP -i \| grep -E '^(max_execution_time|memory_limit|ignore_user_abort|output_buffering|disable_functions|zend.exception_ignore_args) '` ; cPanel → *MultiPHP INI Editor* for the web values | `set_time_limit` / `ignore_user_abort` not disabled (the repair step uses both) | **blocker for the repair run** if `set_time_limit` or `ignore_user_abort` is in `disable_functions` |
| 1.3 | Laravel version | `cd "$APP" && $PHP artisan --version` | Laravel 13.x | report |
| 1.4 | Cache and session stores **as resolved** | `cd "$APP" && $PHP artisan config:show cache \| grep -E '^ *(default\|stores ⇁ file ⇁ (driver\|path\|lock_path))'; $PHP artisan config:show session \| grep -E '^ *(driver\|files\|lifetime) '` (prints configuration only; no secret is in these keys) | `file  <APP>/storage/framework/cache/data  file  <APP>/storage/framework/sessions` | any store other than `file` / `database` / `redis`: report before release |
| 1.5 | Ownership / permissions of the cache and session directories | `ls -ld "$APP"/storage "$APP"/storage/framework "$APP"/storage/framework/{cache,cache/data,sessions}; stat -c '%U:%G %a %n' "$APP"/storage/framework/cache/data` | owned by the account user that runs PHP (w2acp), writable by it, not world-writable | a different owner means some PHP processes cannot take the file locks: report |
| 1.6 | Do all PHP processes share **one** cache directory? | `df -h "$APP"/storage/framework/cache/data; mount \| grep -F "$(df --output=target "$APP"/storage | tail -1)"` | a local filesystem (ext4/xfs), not NFS/CIFS; one server | NFS/CIFS: `flock` semantics are not guaranteed — **release gate** (D38) |
| 1.7 | More than one web server? | cPanel → *Server Information*; ask the host whether the account is load-balanced or replicated | one server | more than one: the confirmation claim and the repair step lock are per server — **release gate** (D38; a shared store needs an owner decision) |
| 1.8 | Web-server and proxy timeouts | cPanel / host: Apache `Timeout`, any `FcgidIOTimeout` / `FcgidBusyTimeout` / LiteSpeed / Cloudflare / proxy timeout in front of the site | **≥ 90 s recommended** (one repair step = the 25 s budget + the last author's transaction: **59 s observed** on the real-data copy, final verification §9) | < 70 s: a step can be cut — still safe (D38: the run stops as *uncertain* and needs the explicit recovery), but large authors may not progress: **release gate** — report the values |
| 1.9 | Disk space | `df -h "$APP" "$WEB"; du -sh "$APP"/storage` | free space for a full database backup and the release | report |
| 1.10 | Backup readiness | cPanel → *Backup* / the host's backup: date of the last full database backup of the `main` database and that it can be downloaded | a backup newer than the release window, verified downloadable | **release gate**: no migration without a verified backup |
| 1.11 | Scheduled tasks | `crontab -l`; cPanel → *Cron Jobs* | list them all | any job writing Khotab tables: see §3 |

## 2. Database (SQL, read-only; run in phpMyAdmin or the `mysql` client as the application's database user, on the `main` database)

```sql
-- 2.1 Server, isolation, snapshot isolation, lock settings
SELECT VERSION() AS version, @@GLOBAL.transaction_isolation AS global_isolation, @@SESSION.transaction_isolation AS session_isolation,
       @@GLOBAL.innodb_snapshot_isolation AS snapshot_isolation, @@GLOBAL.innodb_lock_wait_timeout AS lock_wait_timeout,
       @@GLOBAL.innodb_deadlock_detect AS deadlock_detect, @@GLOBAL.in_predicate_conversion_threshold AS in_conversion_threshold,
       @@GLOBAL.sql_mode AS sql_mode, @@GLOBAL.max_statement_time AS max_statement_time, @@GLOBAL.wait_timeout AS wait_timeout,
       @@GLOBAL.character_set_server AS cs_server, @@GLOBAL.collation_server AS coll_server;
```
Expected: `10.11.19-MariaDB…`, `REPEATABLE-READ` (both), snapshot isolation OFF or ON (both verified locally), lock wait timeout 50 (default), deadlock detect ON, in-conversion threshold 1000, `STRICT_TRANS_TABLES` present. **If different:** another isolation level — report; `innodb_lock_wait_timeout` above 95 s — report (a repair step's last author may then outlive the step lock; still safe under D38, but the run would stop as *uncertain*); `max_statement_time` > 0 — report.

```sql
-- 2.2 Storage engines and table collations
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION, TABLE_ROWS FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('nuke_islamic_khotab','nuke_islamic_mirror','nuke_islamic_authors','nuke_islamic_series',
  'nuke_islamic_groups','khotab_category_index','series_category_index','admin_audit_log','nuke_islamic_logs','nuke_authors','migrations',
  'khotab_material_families','khotab_material_family_members') ORDER BY TABLE_NAME;
```
Expected: InnoDB everywhere; the two family tables **absent** before the migration. **If different:** MyISAM on any listed table — **blocker** (no row locks, no transactions); a family table already present — see 2.9.

```sql
-- 2.3 Indexes (especially group_id and ser_id)
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns
FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('nuke_islamic_khotab','nuke_islamic_mirror','nuke_islamic_series','nuke_islamic_groups','nuke_islamic_authors','khotab_category_index')
GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE ORDER BY TABLE_NAME, INDEX_NAME;
```
Expected (from the 2026-11-25 owner check and the local copy): `nuke_islamic_khotab` has `PRIMARY` as its only unique index and `idx_ser_id_hidden (ser_id, hidden)`; no index on `group_id` (none locally either); `nuke_islamic_mirror` has `idx_mirror_khid (khid)`. **If different:** a unique index on `link` / `(author, link)` — report (duplicate handling); no index on `khid` — report (mirror counters scan).

```sql
-- 2.4 Query plans of the hot statements (EXPLAIN only reads; pick any existing ids for the placeholders)
SET @s = (SELECT id FROM nuke_islamic_series ORDER BY count DESC LIMIT 1), @g = (SELECT id FROM nuke_islamic_groups ORDER BY count DESC LIMIT 1),
    @a = (SELECT author FROM nuke_islamic_khotab GROUP BY author ORDER BY COUNT(*) DESC LIMIT 1);
EXPLAIN SELECT id FROM nuke_islamic_khotab WHERE ser_id = @s;                       -- repair / detach / series edit discovery
EXPLAIN SELECT id FROM nuke_islamic_khotab WHERE group_id = @g;                     -- group delete / repair discovery
EXPLAIN SELECT id FROM nuke_islamic_khotab WHERE author = @a;                       -- repair discovery
EXPLAIN SELECT m.id, m.khid FROM nuke_islamic_mirror AS m INNER JOIN nuke_islamic_khotab AS k ON k.id = m.khid
        WHERE k.author = @a AND m.link = CONVERT('https://archive.org/download/x/y.mp4' USING utf8mb3) COLLATE utf8mb3_unicode_ci;   -- D31 duplicate check
EXPLAIN SELECT khid, COUNT(*) FROM nuke_islamic_mirror WHERE khid IN (1, 2, 3) GROUP BY khid;                                       -- bulk-deletion mirror count
SELECT @s AS series_id, @g AS group_id, @a AS author_id;
```
Expected: `ref` on `idx_ser_id_hidden` for `ser_id`; `ALL` (full scan) for `group_id` (known, accepted: §20.2); `ref` on the author index; the duplicate check `ref` on the author index joined `eq_ref` PRIMARY. **If different:** report the rows column — it decides the repair duration (§9 of the final report), not its correctness.

```sql
-- 2.5 Charsets / collations of every field D36 / D37 decide on (the live column is what the application reads)
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, CHARACTER_SET_NAME, COLLATION_NAME FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND ((TABLE_NAME = 'nuke_islamic_khotab' AND COLUMN_NAME IN ('title','link','description','notes','meta_keywords','meta_description'))
   OR (TABLE_NAME = 'nuke_islamic_mirror' AND COLUMN_NAME IN ('link','comment'))) ORDER BY TABLE_NAME, COLUMN_NAME;
```
Expected: `utf8mb3` / `utf8mb3_unicode_ci` (MariaDB 10.11 reports `utf8` as `utf8mb3`). **If different:** `utf8mb4` on a column — the application then accepts 4-byte characters there automatically (no change needed); a non-Unicode charset — report.

```sql
-- 2.6 Materials without an author, or with a missing one
SELECT SUM(author IS NULL) AS null_author, SUM(author = 0) AS zero_author FROM nuke_islamic_khotab;
SELECT COUNT(*) AS missing_author FROM nuke_islamic_khotab k LEFT JOIN nuke_islamic_authors a ON a.id = k.author WHERE k.author IS NOT NULL AND a.id IS NULL;
```
Expected: report the counts (not recorded before). They are not changed by this release: a material without an existing author is never offered as a family member or a copy, and the counter repair counts only existing authors.

```sql
-- 2.7 Category index: foreign keys and triggers (D39) — re-confirm; the state may have changed since 2026-11-25
SELECT CONSTRAINT_NAME, TABLE_NAME, REFERENCED_TABLE_NAME, DELETE_RULE, UPDATE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME IN ('khotab_category_index','series_category_index');
SELECT TRIGGER_NAME, ACTION_TIMING, EVENT_MANIPULATION, EVENT_OBJECT_TABLE, DEFINER, ACTION_STATEMENT FROM information_schema.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE() ORDER BY EVENT_OBJECT_TABLE, TRIGGER_NAME;
SELECT ROUTINE_NAME, DEFINER FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE() AND ROUTINE_NAME LIKE '%categor%';
SELECT COUNT(*) AS orphan_category_rows FROM khotab_category_index c LEFT JOIN nuke_islamic_khotab k ON k.id = c.khotab_id WHERE k.id IS NULL;
```
Expected: `fk_khotab_category` with `DELETE_RULE = CASCADE` (**never confirmed in an owner output so far** — only expected); exactly six triggers (`trg_khotab_after_insert/update/delete`, `trg_series_after_insert/update/delete`), the delete trigger `DELETE FROM khotab_category_index WHERE khotab_id = OLD.id` (confirmed 2026-11-25), every `DEFINER` an existing user; `orphan_category_rows` 0. **If different:** neither the cascade nor the delete trigger present — the review page's «وتُزال تصنيفاتها» would be **false**: **release gate**; one of the two present — the statement is accurate (verified locally: either alone removes the rows, D39c/d); an extra trigger on `nuke_islamic_khotab` — send its definition (it would run inside every deletion transaction).

```sql
-- 2.8 Definers of the triggers exist (a missing definer fails every insert / delete on that table)
SELECT DISTINCT DEFINER FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE();
SELECT CURRENT_USER() AS app_user;
-- then, as a privileged account in phpMyAdmin → User accounts: confirm each listed definer exists (do not create one).
```

```sql
-- 2.9 Family table name conflicts and migration status
SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'khotab\_material\_famil%';
```
```sh
cd "$APP" && $PHP artisan migrate:status 2>&1 | tail -25     # the migrations table lives on the DEFAULT connection, not necessarily `main`
$PHP artisan migrate --pretend --path=database/migrations/2026_11_28_100000_create_khotab_material_family_tables.php 2>&1 | head -5   # ONLY after the new file is installed; --pretend runs nothing
```
Expected: no `khotab_material_famil…` table; `2026_11_28_100000_create_khotab_material_family_tables` absent from `migrate:status` (then *Pending* once the file is installed). **If different:** a table with that name already exists — **blocker** (stop; send its `SHOW CREATE TABLE`).

```sql
-- 2.10 Privileges of the application's database user (the migration needs CREATE on `main`; DROP only for its own failure clean-up / down)
SHOW GRANTS FOR CURRENT_USER();
```
Expected: `CREATE`, `DROP`, `INDEX`, `SELECT`, `INSERT`, `UPDATE`, `DELETE` on the `main` database (or `ALL PRIVILEGES`). **If different:** no `CREATE` — the migration cannot run as this user: report (an owner/DBA run is then needed).

## 3. External writers (identify; do not disable anything)

| Writer | Status | What to send |
|---|---|---|
| **OLD AdminCP** (legacy PHP admin) | **Confirmed present** in the code base and preserved by the owner's parity rule; whether admins **still use** it for Khotab materials, mirrors, authors, series or groups is **[P] unknown** | whether the OLD AdminCP URL is reachable on production, and who uses it for Khotab (yes/no per action: add / edit / move / delete material, mirrors, series, groups) |
| **Gen 2 admincp** (`7amlat`) | present in the repository; production use **[P] unknown** | same question |
| Legacy public PHP scripts writing Khotab tables (counters, hits) | hits / download counters are known writers of `nuke_islamic_khotab`; they do not move materials or mirrors | confirm none rewrites `author`, `ser_id`, `group_id`, `mirror` or deletes rows |
| Scheduled tasks / maintenance scripts | **[P]** | the output of 1.11 |
| Direct database writers (phpMyAdmin, ad-hoc SQL, the backup client) | **[P]**; the Desktop backup client's write behaviour is unverified (design §1.4) | whether anyone edits Khotab tables directly |

**Read-only evidence query** (recent writes not made by Laravel are invisible to its audit; compare activity):
```sql
SELECT action, COUNT(*) AS n, FROM_UNIXTIME(MAX(created_at)) AS last FROM admin_audit_log
WHERE module = 'khotab' AND created_at > UNIX_TIMESTAMP() - 30 * 86400 GROUP BY action ORDER BY n DESC;
SELECT module, type, COUNT(*) AS n, FROM_UNIXTIME(MAX(mytime)) AS last FROM nuke_islamic_logs
WHERE mytime > UNIX_TIMESTAMP() - 30 * 86400 GROUP BY module, type ORDER BY n DESC LIMIT 30;   -- OLD's own log
```
Interpretation: OLD log rows for Khotab item / mirror actions in the last 30 days mean OLD AdminCP is an **active external writer** (outside the lock protocol: possible duplicates, counter drift, deadlocks on the legacy side). Not a blocker by itself (§16.2): the release decision is the owner's.

## 4. Audit consumers (compatibility of the new keys and actions)

New in this release, all on `admin_audit_log` (`main`), additive only:

| Item | Where |
|---|---|
| `family_id` | metadata of `add_item`, `add_mirror`, `del_item` rows of family members |
| `add_family`, `del_family` | new actions, entity type `family` |
| `source` (`single` / `creation` / `family_bulk`) | metadata of every `add_mirror` row (D33) |
| `bulk_del_item` (entity `family`), `bulk_id`, `scope` | the bulk deletion's summary row; `bulk_id` / `scope` also on each of its `del_item` rows |
| `sweep`, `final_group_count` | already present before (repair) |

Checks: (a) list every consumer of `admin_audit_log` outside this Laravel application — reports, exports, BI queries, scripts, the backup client — and confirm each ignores unknown metadata keys and unknown actions; (b) if `ADMIN_AUDIT_LEGACY_COMPATIBILITY_WRITES` is enabled in production (`grep -n ADMIN_AUDIT_LEGACY "$APP/.env"` — prints the setting only), OLD's `nuke_islamic_logs` views receive the mirrored rows: confirm they tolerate the new action names. Locally verified: the Laravel audit views and presenters (D33, design §24.3).

## 5. Release gates — local evidence versus owner evidence

| Gate | Locally verified | Needs owner production evidence |
|---|---|---|
| Migration creates only the two tables and three indexes; no legacy change; no backfill | **yes** (rehearsal) | 2.2, 2.9, 2.10 |
| Backup verified before migration | — | **1.10** |
| Category removal on delete (review-page statement) | yes, both mechanisms, both engines, rollback restores (D39) | **2.7** |
| D36 / D37 decisions follow the live columns | yes (both engines; utf8mb4 column accepted automatically) | 2.5 |
| One-time confirmation and repair step lock (file cache, D38) | yes on one host, real processes and real HTTP | **1.4–1.7** |
| Repair run within server limits | yes (lab) | 1.2, 1.8, 2.1 (`innodb_lock_wait_timeout`) |
| Isolation / snapshot isolation | both settings verified | 2.1 |
| Index-dependent durations | measured locally | 2.3, 2.4 |
| External writers | outside the protocol by design | **§3** |
| Audit consumers | Laravel views | **§4** |
