# Known issues, accepted limitations and deferred investigations

Evidence tags: see [`README.md`](README.md). Each entry has an origin and a status. Nothing here is fixed by the Khotab Material Family + GRX release (deployed 2026-12-01) unless it says so.

Updated 2026-12-01 after the deployment: P1–P7 reviewed (P1 and P3 resolved; P2 still pending), and the PW, LOCAL and M sections added.

## Open: production confirmations

| # | Item | Status | Needed for |
|---|---|---|---|
| P1 | Single web server (no load balancing or replication of the account) | **RESOLVED**: the owner explicitly confirmed a single Laravel web server [OWNER 2026-12-01] | D38: confirmation claim and repair step lock are per host |
| P2 | Effective end-to-end HTTP timeout ≥ 90 s | **[PENDING]**. DNS for the main domain and `www` resolves to the server's public IP, and Apache `Timeout` is 300 s [PROD 2026-12-01]. An end-to-end timeout of ≥ 90 s has **not** been independently demonstrated | Counter-repair steps take up to about 66 s on real data [LOCAL]. Matters before the first real repair run (PW6) |
| P3 | Route cache present or not (`bootstrap/cache/routes-v7.php`) | **RESOLVED**: no route cache, verified explicitly before deployment [PROD 2026-12-01] | Cache commands at deployment |
| P4 | Remote transport of the weekly cPanel backup | [PENDING] | Disaster recovery |
| P5 | Restore test of any backup | not performed, including for the 2026-12-01 backups (`/backup/way2allah-predeploy-khotab-family-grx-20261201-202812`, which also excludes `download_rejections` data) | Recovery confidence |
| P6 | HTTP-based legacy cron routes | not fully verified [PENDING] | External-writer assessment. **Do not modify the cron entries** |
| P7 | `opcache.file_cache` / `validate_timestamps` for the CGI handler | not recorded [PENDING] | Stale code after deployment (smoke tests detect it) |

## Deferred production write tests (Khotab Material Family + GRX, deployed 2026-12-01)

The owner declined creating artificial test materials on production. Each item below is covered **only by local evidence** (`docs/reports/khotab-material-family-final-verification.md`) and must not be described as production-tested. Check each one read-only at its first legitimate production use.

| # | Not production-tested | How to confirm at first real use |
|---|---|---|
| PW1 | Material family creation and persistence | kit §12 SQL: `identity_ok = 1` on every member |
| PW2 | Mirror creation at creation time and distribution to members | each member has its own `nuke_islamic_mirror` row |
| PW3 | Family member selection and persistence (family mirror insertion) | the selected members only |
| PW4 | Family panel rendering for a newly persisted family | the panel on every member's edit and mirror page |
| PW5 | Selective or full family deletion | review page counts equal the actual deletions; audit `bulk_id` |
| PW6 | Actual counter-repair sweep execution | run completes or reports failed authors. Needs P2 demonstrated first (P1 resolved) |
| PW7 | Complete GetRight client compatibility | also deferred item D1 |
| PW8 | Full audio, group and series creation workflows (only author 188 video was exercised, without submitting) | the first real creation in each context |

## Local follow-ups (deferred improvements, not deployment blockers)

| # | Item | Scope agreed by the owner | Status |
|---|---|---|---|
| LOCAL-01 | **Mirror creation UX:** the creation form lets the admin add several *empty* mirror groups | Disable «+ إضافة وصلة بديلة» while any existing group lacks its **required** fields (optional fields never required). Re-enable when such a group is completed or removed. Keep the maximum of 10 and the server-side validation. Verify the current backend behaviour for completely empty groups (dropped by `StoreKhotabItemRequest::prepareForValidation`) and for partially completed ones | OPEN: investigate and design; not implemented |
| LOCAL-02 | **ThumbnailService PNG error:** `imagecreatefrompng(): gd-png: libpng warning: iCCP: known incorrect sRGB profile` at `app/Domain/Content/Services/ThumbnailService.php:193`; 6 occurrences after deployment, also present before it | Determine the user-visible impact: whether the thumbnail request fails or the image degrades. Find a safe fix for this specific libpng iCCP case. **Do not** suppress image-processing warnings in general | OPEN: pre-existing, not caused by the release |

## Monitoring follow-ups (recorded 2026-12-01; not attributed to the release without evidence)

| # | Observation (log from 2026-12-01 22:27:12 Africa/Cairo) | Note | Status |
|---|---|---|---|
| M1 | 1 × `khotab-series .grx export: data-quality diagnostics` | Emitted by `KhotabGrxDiagnostics`, new in this release: the intended ADR-GRX-04 diagnostic for historical data in a series, which no longer fails the export. Record the series id and the event classes from the log context | OPEN: record and classify |
| M2 | 256 × `Proxied download source problem` | `ProxiedDownloadStreamer` is unchanged by the release. Investigate the source hosts and event types | OPEN: investigate |
| M3 | 9 × `Download refused: global capacity full` | `DownloadRejectionRecorder` is unchanged by the release. Compare with the pre-deployment rate and the capacity settings | OPEN: investigate |

## Known application issues (pre-existing, not changed by the release)

| # | Issue | Origin | Status |
|---|---|---|---|
| A1 | **Creation title longer than 250 characters gives HTTP 500.** The three Khotab creation forms do not limit `title` (`StoreKhotabItemRequest`); the column is `varchar(250)`, and production's strict `sql_mode` raises 1406 *Data too long*. The edit form already has `max:250`. | Since before `8fc84f8` (the baseline rule is `['nullable', 'string']`). Reproduced on the MariaDB 10.11.19 lab under production's exact `sql_mode` [LOCAL 2026-11-30] | **Owner decision.** Not fixed in the frozen release. A one-line `max:250` rule is the obvious fix for a later release |
| A2 | Installer test `DeploymentInstallerControllerTest` («a rerun cannot change existing Laravel grants…») fails locally | Environmental: the local `.env` points `vbulletin` at a real database containing user 16715. Identical on `8fc84f8` [LOCAL] | ACCEPTED LIMITATION. The full suite is **not** green: 4,660 tests, 4,607 passed, 52 skipped, 1 failed |
| A3 | Admin logout does not invalidate the server session | Earlier review | DEFERRED, out of scope |

## Accepted limitations by design (Khotab Material Family)

| # | Limitation |
|---|---|
| L1 | Writers outside Laravel (direct SQL, any revived legacy tool) bypass the lock protocol. The OLD admin has been closed for about 3–4 days [OWNER]; the latest legacy audit row is 2026-11-26 05:20:18 [PROD] |
| L2 | Same-second id reuse (D28): a membership is valid only while `id + time` match; anything else is inert |
| L3 | A dead repair step answers *busy* for its lock lifetime (about 5 min), then stops as *uncertain* and needs explicit recovery (D38) |
| L4 | Repair duration on production data is index-dependent (about 7 min locally on 292k materials) |
| L5 | Laravel file-lock release window; `flock` is per host (see P1) |
| L6 | Selective backup excludes `download_rejections` data |

## Deferred investigations (earlier owner decisions)

| # | Item |
|---|---|
| D1 | GetRight client compatibility of the GRX exports (format kept; the client itself was not tested) |
| D2 | Malformed historical download links (cleanup not reopened) |
| D3 | OLD AdminCP complete parity audit |
| D4 | Fatawa deletion (feasibility reported 2026-11-30; a separate later release) |

## Historical observations

| # | Observation |
|---|---|
| H1 | The previous deployment's staging directory could not be archived by the weekly backup (permissions) [PROD 2026-11-30] |
| H2 | Some legacy cron entries reference PHP files that no longer exist [PROD 2026-11-30] |
