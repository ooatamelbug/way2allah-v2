# Production baseline — 2026-12-01 (after the Khotab Material Family + GRX release)

**Status: current approved baseline.** It supersedes [`2026-11-30-production-baseline.md`](2026-11-30-production-baseline.md), which stays unchanged as the pre-deployment record.

**Code state.** Commit `8fc84f8ad465b74afe3cdcc2bddd2c48576c029a` plus the 69 files of release `khotab-family-grx-2026-11-30`.
- Every one of the 69 files matches `release-files.sha256` [PROD 2026-12-01].
- That check covers **only the 69 release files**. It does not prove the other application files on production are unchanged: no full-tree comparison against a production snapshot was made after the deployment. Before deployment, gate G2 proved only the 34 replaced files equal `8fc84f8`.
- The release is **uncommitted** in the local tree. Once the owner commits it, that commit will describe production.

**Deployment.** Performed manually by the owner on 2026-12-01. Record: [`../releases/2026-11-30-khotab-family-grx.md`](../releases/2026-11-30-khotab-family-grx.md).

**How to read this file.**
- Evidence tags are defined in [`../README.md`](../README.md).
- Facts observed again on 2026-12-01 carry that date.
- Facts that were **not** re-observed keep their 2026-11-30 tag and are marked *(unchanged by the release; not re-observed)*.

## 1. Server and application

| Item | Value | Evidence |
|---|---|---|
| OS / Apache / handler / PHP / PHP limits / Apache `Timeout` | AlmaLinux 10.2; Apache 2.4.69 prefork; CGI `ea-php83`; PHP 8.3.36; `max_execution_time` 3060 s, `memory_limit` 2028M, `ignore_user_abort` Off; `Timeout` 300 s | [PROD 2026-11-30] *(unchanged by the release; not re-observed)*. No Apache or PHP restart, and no server configuration change, during the deployment [PROD 2026-12-01] |
| Hardware (snapshot) | 36 logical CPUs; 96 GiB available RAM | [PROD 2026-12-01] |
| Laravel | 13.23.0; configuration **cached** (rebuilt at deployment); `APP_DEBUG=false` | [PROD 2026-12-01] (cache rebuild); version and debug flag [PROD 2026-11-30] |
| Time zones | server CET; Laravel `Africa/Cairo` (UTC+02:00). Production log timestamps are Cairo time, one hour ahead of the server clock in winter | [PROD 2026-12-01] |
| Route cache | **none**: production does not cache routes. Verified explicitly before deployment; `route:clear` at deployment followed kit rule G7 | [PROD 2026-12-01] |
| Compiled views | cleared at deployment; recompiled on demand | [PROD 2026-12-01] |
| Application cache (file) | **not** cleared | [PROD 2026-12-01] |
| `.env` | unchanged | [PROD 2026-12-01] |
| Paths and account | `/home/w2acp/laravel-app`, `/home/w2acp/public_html`, `w2acp` | [PROD 2026-11-30] |
| Scheduled tasks / legacy cron | Laravel reports none. Legacy cron entries reference missing files; **do not modify** | [PROD 2026-11-30] *(not re-observed)* |
| Topology | **single Laravel web server** | [OWNER 2026-12-01] (explicit owner confirmation) |
| Front-end path and timeouts | the main domain and `www` resolve to the server's public IP, and Apache `Timeout` is 300 s. An effective end-to-end HTTP timeout of ≥ 90 s has **not** been independently demonstrated | DNS and Apache [PROD 2026-12-01]; end-to-end timeout **[PENDING]** |

## 2. Cache and sessions

The cache and session settings are unchanged by the release [PROD 2026-11-30]:
- file cache at `storage/framework/cache/data`;
- file sessions, with a 120-minute lifetime;
- writable by `w2acp`;
- on local ext4.

## 3. Database server and connection

These settings are unchanged by the release; the migration changes no setting [PROD 2026-11-30]:
- MariaDB 10.11.19, database `w2acp_db2025-2`;
- REPEATABLE READ, `innodb_lock_wait_timeout` 50;
- application session `sql_mode` `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`;
- connection charset and collation utf8mb4 / utf8mb4_unicode_ci.

| Snapshot after deployment | Value | Evidence |
|---|---|---|
| Database connections / running threads | 18 / 1 | [PROD 2026-12-01] |
| Current InnoDB row lock waits | 0 | [PROD 2026-12-01] |
| Load average | 6.46, 6.09, 6.21 | [PROD 2026-12-01] |

## 4. Schema

| Item | Value | Evidence |
|---|---|---|
| Laravel migrations | **13 / 13 Ran.** The new one, `2026_11_28_100000_create_khotab_material_family_tables`, ran in **batch 8** | [PROD 2026-12-01] |
| New tables | `khotab_material_families` and `khotab_material_family_members`, **empty** at internal verification and at the post-deployment check. No backfill | [PROD 2026-12-01] |
| New table definitions | InnoDB / utf8mb4_unicode_ci; PRIMARY ×2, `idx_kmf_primary`, `uq_kmfm_khotab`, `uq_kmfm_family_position`; no foreign key | as rehearsed [LOCAL]; production creation confirmed [PROD 2026-12-01]. Index-level detail was not reported separately |
| Table count | 269 + 2 = **271** (derived) | derived; not re-counted |
| Legacy table schemas | not altered by the migration | [PROD 2026-12-01] |
| Indexes, D37 text columns, D39 cascades / triggers / procedures | as in the 2026-11-30 baseline, §4 | [PROD 2026-11-30] *(unchanged by the release; not re-observed)* |

## 5. Application behaviour now live (verified on production, non-destructively)

| Behaviour | Evidence |
|---|---|
| Homepage 200; the previously affected series category page 200 | [PROD 2026-12-01] |
| `/khotab-series-12242-38.grx` and `/khotab-series-12242.grx` both return 200 (were 500), with the attachment and content-type headers. Arabic file name encoded correctly. 3,594 bytes each, Windows-1256 decodes, CRLF. Both SHA-256 `d10b23d92fab9408a9a90a11684948dc29dea43e5d390c58808d3335f835ebe3` | [PROD 2026-12-01]; equals the local result (3,594 bytes, 14 records) [LOCAL] |
| AdminCP pages render: material 26245 edit and delete-confirmation; author 188 video creation form; archive.org metadata extraction; the optional mirror section (two groups added dynamically); additional-author search; the Repair Counts page (sweep budget 25 s) | [PROD 2026-12-01] |
| **Not production-tested** (owner declined artificial production data): family creation and persistence, mirror creation and distribution, family member selection, the family panel for a persisted family, selective or full family deletion, a repair sweep execution, complete GetRight compatibility, the full audio / group / series creation workflows | covered only by local evidence [LOCAL]: `docs/reports/khotab-material-family-final-verification.md` |

## 6. Writers and audit

Unchanged:
- the OLD admin is closed [OWNER];
- the latest legacy audit row is 2026-11-26 05:20:18 [PROD 2026-11-30];
- `admin_audit.legacy_compatibility_writes` is false [PROD 2026-11-30].

## 7. Backups

| Backup | Path | Status |
|---|---|---|
| Pre-deployment database (selective logical) | `/backup/way2allah-predeploy-khotab-family-grx-20261201-202812` | integrity checks passed. Excludes only the data of `download_rejections` (structure kept). **Not restore-tested** [PROD 2026-12-01] |
| Original runtime files (the 34 replaced) | `/backup/way2allah-khotab-family-grx-originals-20261201-203146` | integrity checks passed [PROD 2026-12-01]. **The code-only rollback uses this path** |
| Earlier: selective DB 2026-11-30 19:26; weekly cPanel 2026-11-30 | see the 2026-11-30 baseline §7 | [HIST] |

**Rollback strategy:** code only. The migration, its record, both family tables and any family data created since are kept.

## 8. Post-deployment log observations (from 2026-12-01 22:27:12 Africa/Cairo = 21:27:12 CET)

| Class | Count | Attribution |
|---|---|---|
| Error: `imagecreatefrompng(): gd-png: libpng warning: iCCP: known incorrect sRGB profile` | 6 | **pre-existing**: also logged before the deployment. Follow-up LOCAL-02 |
| Warning: proxied download source problem | 256 | **not attributed** to this release. Emitted by `ProxiedDownloadStreamer`, which the release did not change; that alone does not prove the conditions are unrelated. Follow-up M2 |
| Warning: download refused, global capacity full | 9 | **not attributed**. Emitted by `DownloadRejectionRecorder`, which the release did not change. Follow-up M3 |
| Warning: khotab-series `.grx` export data-quality diagnostics | 1 | the GRX diagnostics channel added by this release (ADR-GRX-04) **records** a data-quality event. The underlying data predates the release. Follow-up M1 |
| GRX encoding errors | 0 in the inspected window | [PROD 2026-12-01] |
