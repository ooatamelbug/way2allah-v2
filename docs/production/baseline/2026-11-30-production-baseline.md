# Production baseline — 2026-11-30

**Status:** HISTORICAL, the pre-deployment baseline. It was superseded on 2026-12-01 by [`2026-12-01-post-deployment-baseline.md`](2026-12-01-post-deployment-baseline.md) after the Khotab Material Family + GRX release was deployed. The evidence below is kept unchanged as recorded on 2026-11-30.
**Code state:** commit `8fc84f8ad465b74afe3cdcc2bddd2c48576c029a`. That is release 2026-11-19 (base `a31fda7`) plus release 2026-11-26 (Khotab multi-author). The 19 files of 2026-11-26 equal `8fc84f8` byte for byte [LOCAL]; on the server, gate G2 of the next release proves it.
**Evidence tags:** see [`../README.md`](../README.md). The production inspection was performed read-only by the owner on 2026-11-30.

## 1. Server and application

| Item | Value | Evidence |
|---|---|---|
| OS | AlmaLinux 10.2 | [PROD 2026-11-30] |
| Web server | Apache 2.4.69, prefork MPM | [PROD 2026-11-30] |
| PHP handler (main site) | CGI with `ea-php83`; PHP-FPM disabled for the main site | [PROD 2026-11-30] |
| PHP | 8.3.36; no disabled functions reported | [PROD 2026-11-30] |
| PHP limits (CGI) | `max_execution_time` 3060 s; `memory_limit` 2028M; `ignore_user_abort` Off | [PROD 2026-11-30] |
| Apache `Timeout` | 300 s | [PROD 2026-11-30] |
| Laravel | 13.23.0; configuration **cached**; `APP_DEBUG=false` | [PROD 2026-11-30] |
| Paths | application `/home/w2acp/laravel-app`; public `/home/w2acp/public_html`; account `w2acp` | [PROD 2026-11-30] |
| Route cache | not recorded; gate G7 of each release records `bootstrap/cache/` | [PENDING] |
| Scheduled tasks | Laravel reports none | [PROD 2026-11-30] |
| Legacy cron entries | some reference missing PHP files. The HTTP-based legacy cron routes are not fully verified. **Do not modify.** | [PROD 2026-11-30] / [PENDING] |
| Topology | single web server | [PENDING owner confirmation] |
| Proxy / CDN in front of the site, and its timeout | unknown | [PENDING owner confirmation] |

## 2. Cache and sessions

| Item | Value | Evidence |
|---|---|---|
| Cache driver | `file`; data and lock path `storage/framework/cache/data` | [PROD 2026-11-30] |
| Session driver | `file`; path `storage/framework/sessions`; lifetime 120 min | [PROD 2026-11-30] |
| Permissions | cache, session and `bootstrap/cache` directories writable by `w2acp` | [PROD 2026-11-30] |
| Filesystem | local ext4; no network filesystem identified | [PROD 2026-11-30] |

**D38 note:** the one-time confirmation claim and the repair step lock rely on `flock` on this local file cache. They are correct on **one host**, which is why the single-web-server confirmation stays a gate.

## 3. Database server and connection

| Item | Value | Evidence |
|---|---|---|
| Server | MariaDB 10.11.19 | [PROD 2026-11-30] |
| Database | `w2acp_db2025-2`; Laravel `default` and `main` resolve to it | [PROD 2026-11-30] |
| Application account | ALL PRIVILEGES on the main database | [PROD 2026-11-30] |
| Isolation (global and application session) | REPEATABLE READ; `innodb_snapshot_isolation` OFF | [PROD 2026-11-30] |
| `innodb_lock_wait_timeout` | 50 | [PROD 2026-11-30] |
| `foreign_key_checks` / `autocommit` / `max_statement_time` | ON / ON / 0 | [PROD 2026-11-30] |
| Connection charset / collation | utf8mb4 / utf8mb4_unicode_ci | [PROD 2026-11-30] |
| Application session `sql_mode` | `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION` | [PROD 2026-11-30] |
| Database default charset | latin1; the legacy content columns keep their own utf8mb3 collations | [PROD 2026-11-30] |

**SQL mode origin:** the `main` connection has `strict => true` and no `modes`. Laravel therefore sets this exact session mode on connect, because MariaDB reports a version ≥ 8.0.11 to PDO, whatever the server's global `sql_mode`.

**Lab parity [LOCAL 2026-11-30]:** the disposable MariaDB 10.11.19 lab, through the same `main` configuration, measured the following, all equal to production:
- session `sql_mode` byte-identical;
- REPEATABLE-READ, utf8mb4 / utf8mb4_unicode_ci;
- lock wait 50, autocommit 1, FK checks 1, `max_statement_time` 0.

The lab's *global* mode differs (`STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_AUTO_CREATE_USER,NO_ENGINE_SUBSTITUTION`), but the application never runs under it.

## 4. Schema evidence

| Item | Value | Evidence |
|---|---|---|
| Tables | 269, all InnoDB; about 1.18 GB estimated | [PROD 2026-11-30] |
| Laravel migrations | 12 ran, none pending | [PROD 2026-11-30] |
| Material-family tables | absent; migration file not installed | [PROD 2026-11-30] |
| `nuke_islamic_khotab` indexes | `idx_ser_id_hidden (ser_id, hidden)`, `idx_group_id (group_id, vedio)`, `idx_khotab_author_listing (author, vedio, ser_id, group_id)` | [PROD 2026-11-30] |
| `nuke_islamic_mirror` index | `idx_khid (khid, id)` | [PROD 2026-11-30] |
| Query plans | representative series, group, author and mirror queries use existing indexes | [PROD 2026-11-30] |
| Index changes | **none authorized** | [OWNER] |

### D37: text columns (input storability follows these live definitions)

| Column | Type | Collation | Form field (creation) |
|---|---|---|---|
| `nuke_islamic_khotab.title` | varchar(250) | utf8mb3_unicode_ci | `title` |
| `nuke_islamic_khotab.notes` | varchar(255) | utf8mb3_unicode_ci | `MoreInfo` (edit form: `Des`) |
| `nuke_islamic_khotab.description` | text | utf8mb3_general_ci | `description` |
| `nuke_islamic_khotab.meta_keywords` | text | utf8mb3_general_ci | `meta_keywords` |
| `nuke_islamic_khotab.meta_description` | text | utf8mb3_general_ci | `meta_description` |
| `nuke_islamic_khotab.link` | text | utf8mb3_unicode_ci | `link` |
| `nuke_islamic_mirror.comment` | varchar(255) | utf8mb3_unicode_ci | mirror `comment` |

All seven are [PROD 2026-11-30]. The lab fixture has identical definitions [LOCAL 2026-11-30].

### D39: category cleanup

- **Foreign keys** [PROD 2026-11-30], all ON DELETE CASCADE:
  - `fk_khotab_category`
  - `fk_series_category`
  - `w2a_category_series_ibfk_4`
- **Supporting objects** [PROD 2026-11-30]:
  - `w2a_category_series` is InnoDB;
  - all six material/series category synchronization triggers exist, as do both synchronization procedures and their definer accounts;
  - no category-index orphans.
- **Not tested** [PROD 2026-11-30]: no production deletion test was performed.

## 5. Data observations

| Item | Value | Evidence |
|---|---|---|
| Materials with NULL author | 2, historical. Preserve them; no cleanup (D24) | [PROD 2026-11-30] |
| Zero-author or missing-author references | none in the inspected population | [PROD 2026-11-30] |

## 6. Writers and audit

| Item | Value | Evidence |
|---|---|---|
| OLD administrative system | closed about 3–4 days before 2026-11-30 | [OWNER] |
| Latest legacy audit activity | 2026-11-26 05:20:18 | [PROD 2026-11-30] |
| Latest Laravel Khotab activity; events in the last 30 days | 2026-11-30 19:09:00; 2,560 | [PROD 2026-11-30] |
| `admin_audit.legacy_compatibility_writes` | false | [PROD 2026-11-30] |
| Audit tables | both exist; structures verified; modern `metadata` is longtext | [PROD 2026-11-30] |
| No other external writer | assessed from the owner's confirmation and audit evidence, not proven | [OWNER] |

## 7. Backups (as of this baseline)

| Item | Value | Evidence |
|---|---|---|
| Weekly cPanel backup | `/backup/weekly/2026-11-30/accounts/w2acp.tar.gz`, 45,566,986,604 bytes, `Backup::Success (0)`. Warning: the previous deployment staging directory could not be archived (permissions) | [PROD 2026-11-30] |
| Remote transport of the weekly backup | not verified | [PENDING] |
| Selective logical backup | `/backup/way2allah-predeploy-khotab-family-grx-20261130-192616` (see details below) | [PROD 2026-11-30] |
| Restore test | **none performed**. Not a tested recovery snapshot, and not a complete copy of all data | [PROD 2026-11-30] |

The selective logical backup contains `database.sql.gz` (149 MB), `SHA256SUMS`, `backup-manifest.txt` and `database-dump.stderr.log`. Its checks:
- gzip integrity passed;
- SHA-256 passed;
- completion marker present;
- zero warnings.

Its coverage:
- all structures;
- routines, triggers and events;
- **all data except `download_rejections`** (its CREATE TABLE is present, with zero INSERTs).

It is root-only.

## 8. Changes expected from the next release

See [`../releases/2026-11-30-khotab-family-grx.md`](../releases/2026-11-30-khotab-family-grx.md). After it is deployed, the next baseline adds:
- 2 tables;
- 13 migrations;
- the 69 files;
- the new route set.
