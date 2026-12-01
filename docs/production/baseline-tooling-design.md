# Design: read-only baseline collection and drift comparison

**Status:** design only. Not implemented, and not required for the 2026-11-30 release. The goal is that the next release re-confirms the baseline in minutes instead of a manual investigation, while dynamic checks are always fresh.

## 1. Principles

- **Read-only by construction:**
  - shell commands only read files and status;
  - SQL runs in a `SET SESSION TRANSACTION READ ONLY` session, as an account that needs only `SELECT` and `PROCESS`.
- **No secrets in output.** Configuration is read through `artisan config:show <key>` for an allow-list of keys, never by dumping `.env` or `config.php`. Credential keys are never requested.
- **Deterministic output:** one JSON document per run, keys sorted, with a timestamp and the collector version, so two runs diff cleanly.
- **Two classes of check:**
  - **static**: compared with the approved baseline; a difference is *drift*;
  - **dynamic**: recorded every time; compared with thresholds, never with the baseline.

## 2. Collector (`baseline-collect`, run by the owner on the server)

| Section | Static items | Source |
|---|---|---|
| server | OS release, Apache version and MPM, PHP handler, PHP version, selected ini values (`max_execution_time`, `memory_limit`, `ignore_user_abort`, `opcache.*`, `disable_functions`) | `/etc/os-release`, `httpd -V`, `$PHP -i` filtered by key |
| laravel | version, `config:show` allow-list (cache / session drivers and paths, `app.debug`, `admin_audit.legacy_compatibility_writes`, `database.connections.main.{driver,charset,collation,strict}`), `bootstrap/cache` file list, `schedule:list` | artisan |
| code | SHA-256 of every file under `app config routes resources/views database/migrations bootstrap/app.php`, plus `composer.lock` | `find … | sha256sum` |
| filesystem | owner and mode of the storage and cache directories; filesystem type of the storage mount | `stat`, `df --output=fstype` |
| database | version; global and session variables (isolation, snapshot isolation, lock wait, `sql_mode`, FK checks, autocommit, `max_statement_time`, charset / collation); table list with engine and collation; `migrations` rows | `information_schema`, `SHOW VARIABLES` |
| schema detail | columns (type, charset, collation, nullability) of the tables the application writes; indexes; foreign keys with rules; triggers and their definers; routines; definer accounts present | `information_schema.{COLUMNS,STATISTICS,REFERENTIAL_CONSTRAINTS,TRIGGERS,ROUTINES}` |
| writers | latest legacy audit row; Laravel audit counts per day (30 days); crontab entries (paths only) | SQL, `crontab -l` |

| Dynamic items (always fresh) | Threshold (initial) |
|---|---|
| Newest backup: age, size, checksum file present | < 24 h before deployment, or a fresh one |
| Disk free on the app and backup filesystems | ≥ 5 GB and ≥ 2 × the DB dump |
| Load average, memory | below the normal daytime peak |
| `Threads_connected` / `max_connections` | < 50 % |
| Long transactions (`INNODB_TRX`), long statements (`PROCESSLIST` > 5 s), lock waits | none at deployment |
| Error-log lines in the last hour | no new error class |
| Recent content writes (latest audit row) | known, so that backup freshness can be judged |

## 3. Drift comparison (`baseline-compare`, local)

- **Input:** the approved baseline JSON and a new collection.
- **Output:** a Markdown report with three lists.
  - **Expected:** differences declared by the release record, such as the 69 files, 2 tables or 1 migration.
  - **Unexpected drift:** any other static difference. It blocks the release until explained.
  - **Dynamic:** values against thresholds.
- **Code drift** is judged per file against the expected baseline checksums, which generalizes gate G2 to the whole tree. A file changed on the server outside a release is reported by name.
- **Schema drift** is judged per column, index, foreign key and trigger. A changed trigger definer or a missing cascade is always blocking.

## 4. Storage and approval

- Each collection is stored as `docs/production/snapshots/<date>-<pre|post>-<release>.json`, after a check that it contains no value from a credential key.
- A post-deployment collection whose only differences are the expected ones becomes the new approved baseline. The owner approves, and the Markdown baseline file is regenerated from it.

## 5. Minimal first increment (for the next release)

1. A single read-only shell script: the code checksums, `config:show` allow-list, `bootstrap/cache` list, `$PHP -v` and the dynamic checks.
2. One SQL file with the `information_schema` queries above, run in a read-only session.
3. A Python comparator for the code checksum list and the schema JSON.

Estimated effort: about 1 day, plus one dry run on the server. Until it exists, the release gates in each kit manifest are the collection procedure.
