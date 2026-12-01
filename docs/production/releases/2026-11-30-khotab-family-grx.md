# Release record — Khotab Material Family + GRX export fixes

| | |
|---|---|
| Status | **DEPLOYED 2026-12-01** by the owner, manually. Agreed deployment gates and **non-destructive production smoke tests passed**. **Production write tests deferred**: the owner declined artificial test materials. The release is **not** fully production-functionally verified (§6) |
| Post-deployment baseline | [`../baseline/2026-12-01-post-deployment-baseline.md`](../baseline/2026-12-01-post-deployment-baseline.md) |
| Pre-deployment baseline | [`../baseline/2026-11-30-production-baseline.md`](../baseline/2026-11-30-production-baseline.md) (commit `8fc84f8ad465b74afe3cdcc2bddd2c48576c029a`) |
| Kit | `/mnt/Projects/Php/pure/way2allah-migration/release-2026-11-30-khotab-family-grx/` |
| Procedure | the kit's `deployment-manifest.md` (gates G1–G14, backup, migration, maintenance-window switch, caches, smoke tests, rollback) |
| Runtime zip | `khotab-family-grx-2026-11-30.zip`, SHA-256 `82fbf06ce0d821870832b67085da51c63064321988575c1e27f50732a6cf37f2`, 69 files |
| Migration | `database/migrations/2026_11_28_100000_create_khotab_material_family_tables.php`, SHA-256 `0dd3fa07a71cc48c7d6c398b05c2f622bb61b1c5958328e268807434a8838c8a`. Verified equal in the working tree, the zip and the final verification inventory |
| Verification evidence | `docs/reports/khotab-material-family-final-verification.md`; `docs/reports/khotab-material-family-production-readonly-checks.md`; GRX: `docs/reports/grx-export-solution-design.md` |

## 1. Expected changes

| Area | Expected change |
|---|---|
| Files under `/home/w2acp/laravel-app` | 69: 35 new (34 runtime + 1 migration), 34 replaced, 0 deleted. Listed with before and after checksums in the kit's `deployment-manifest.md` §3 |
| New directory | `app/Domain/Content/Support/Grx` |
| `public_html`, `.env`, server config, Composer / `vendor/` | **no change** |
| Database | +2 tables, InnoDB, utf8mb4_unicode_ci, empty: `khotab_material_families` (PRIMARY, `idx_kmf_primary`) and `khotab_material_family_members` (PRIMARY, `uq_kmfm_khotab`, `uq_kmfm_family_position`). No foreign key. No legacy table altered. +1 `migrations` row (13 in total) |
| Routes (new) | `admincp/khotab/main/{media}/repair-counts` GET; `…/repair-counts/step` POST; `admincp/khotab/items/{item}/delete/review` POST + GET; `…/delete/family` DELETE. The existing `repair-counts` POST now starts a resumable run instead of a one-shot repair |
| Configuration | `config/admin_khotab.php` (re-cache) |
| Behaviour | Families for multi-author creations; mirrors at creation; family panel and family mirror insertion; family bulk deletion with review and one-time confirmation; resumable counter repair (D38); refusal of characters the utf8mb3 columns cannot store (D37); GRX exports no longer fail on unencodable titles (213 → 0 locally), with RFC 6266 file names |
| Not changed | historical data; indexes; triggers; cron |

## 2. Compatibility review (2026-11-30)

| Topic | Conclusion | Evidence |
|---|---|---|
| D37 field mapping | `MoreInfo` → `nuke_islamic_khotab.notes` (creation: `KhotabStorableText::MATERIAL`; the action writes `'notes' => $data['MoreInfo']`). The other five fields map to the same-named columns, and the mirror comment to `nuke_islamic_mirror.comment` | code; [LOCAL] lab resolution |
| D37 charset decision | Follows the **live** column (`information_schema.CHARACTER_SET_NAME`). All seven production columns are utf8mb3, so Arabic text is accepted and characters outside the BMP are refused with a field message. The lab resolved the seven columns with identical type, charset and collation to production. `max:255` on `MoreInfo` and the mirror comment matches varchar(255), counted in characters | [PROD] + [LOCAL] |
| SQL mode | The application session mode is identical in production and in the MariaDB lab, where every real-engine suite ran. All other session settings that matter also match. **No coverage gap; no extra run needed** | [PROD] + [LOCAL] |
| PHP | Production 8.3.36; all local verification ran on PHP 8.3; payload lints clean with `php8.3 -l` | [LOCAL] |
| Handler | Production uses CGI, while the lab used fcgid. File cache, `flock`, sessions and transactions behave the same. CGI starts a process per request: there is no persistent OPcache, and bootstrap costs a little more per request | assessment |
| Timeouts | Apache 300 s and PHP 3060 s exceed the ≥ 90 s needed. Proxy/CDN: **[PENDING]** | [PROD] |
| `ignore_user_abort` Off | A client that disconnects mid-step is the "lost response" case verified in D38 (the step is replayed, never executed twice). A killed process mid-transaction is rolled back by InnoDB | [LOCAL] |
| D38 cache | File driver, on a local ext4 filesystem, writable by `w2acp`. Single host: **[PENDING]** | [PROD] |
| D39 | Cascades, triggers, procedures and definers present; no orphans | [PROD] |
| Indexes and plans | The required indexes exist; no index change | [PROD] |
| External writers | OLD admin closed [OWNER]; latest legacy audit row 2026-11-26 | [PROD] / [OWNER] |

## 3. Deployment (2026-12-01, performed by the owner)

Server time zone: CET. Laravel time zone: `Africa/Cairo` (UTC+02:00). The times below are CET.

| Time (CET) | Event |
|---|---|
| about 20:49:13 | **Migration executed** (before maintenance, as planned in kit §8; the old code kept serving) |
| 21:15:34 | Maintenance mode enabled |
| 21:17:52 | Runtime installation started |
| 21:17:54 | Runtime installation completed (about 2 s) |
| 21:24:15 | Cache rebuild completed |
| 21:26:09 | Internal verification completed |
| 21:27:12 | Maintenance mode disabled |
| 21:27:13 | Public website verification completed |
| | **Maintenance window: 11 min 38 s**, which includes manual execution and verification intervals. Runtime file installation itself took about 2 s |

| Result | Value [PROD 2026-12-01] |
|---|---|
| Package | `khotab-family-grx-2026-11-30`: 69 runtime files (34 modified, 35 new incl. 1 migration) |
| Release checksum verification | **69 / 69 passed**. This covers the 69 release files only, not the rest of the application tree (§8, item 5) |
| PHP syntax verification | **58 / 58 passed** (the 57 non-Blade PHP files of `install-order.txt` plus the migration) |
| Migrations | **13 / 13 Ran**; the new migration in **batch 8** |
| Caches | configuration cache rebuilt; route cache cleared; compiled views cleared; **application cache not cleared** |
| Services / configuration | no Apache or PHP restart; no `.env` change |
| In-flight downloads | Existing downloads were allowed to continue. Before installation, 261 download requests still held download-slot file descriptors. The final drain snapshot showed 0 other or unconfirmed PHP requests and 0 active database transactions. **No download process was terminated.** This does **not** prove that every one of those downloads completed successfully |

## 4. Backups

| Backup | Path | Status [PROD 2026-12-01] |
|---|---|---|
| Pre-deployment database (selective logical) | `/backup/way2allah-predeploy-khotab-family-grx-20261201-202812` | integrity checks passed. Only the data of `download_rejections` excluded (structure kept). **No isolated restore test** |
| Original runtime files | `/backup/way2allah-khotab-family-grx-originals-20261201-203146` | integrity checks passed |
| Earlier references | `/backup/way2allah-predeploy-khotab-family-grx-20261130-192616`; weekly cPanel `/backup/weekly/2026-11-30/accounts/w2acp.tar.gz` | [HIST]; superseded for this deployment by the 2026-12-01 backups |

**Rollback (unchanged strategy):** code only, following kit §13. Set `BK` to the originals backup path above, **not** the `/home/w2acp/deploy-backups/…` default printed in the kit. Keep:
- the migration and its record;
- both family tables;
- any family data created since.

Never run `migrate:rollback`.

## 5. Expected vs actual

| Expected | Actual [PROD 2026-12-01] |
|---|---|
| 69 files verified by `release-files.sha256` | 69 / 69 ✓ |
| PHP lint of the deployed PHP files | 58 / 58 ✓ |
| Migration `2026_11_28_100000…` Ran; 13 migrations, 0 pending | 13 / 13 Ran, batch 8 ✓ |
| 2 tables, empty, no backfill, no legacy schema change | both created; empty at internal verification and at the post-deployment check; no backfill; no legacy table schema change ✓. Index and engine detail not reported separately (rehearsed locally) |
| 271 tables in total | not re-counted (derived) |
| Configuration re-cached; routes per G7; views cleared; application cache kept | ✓ |
| Migration **before** the maintenance window (kit §8) | ✓ executed at about 20:49:13 CET, before maintenance was enabled at 21:15:34 CET |
| Maintenance window under about a minute | **11 min 38 s**, including manual execution and verification intervals; runtime file installation itself took about 2 s. No failure was reported |
| `khotab-series-12242-38.grx` → 200 (was 500) | 200 ✓; also `khotab-series-12242.grx` 200 ✓ |
| Health: home 200, no new log errors from the release | home 200 ✓. Logs: §7 |
| Smoke tests (kit §12), read-only | passed (§6) |
| Optional production writes A (family) / B (repair run) | **not performed**: the owner declined |

## 6. Production verification

**Passed (non-destructive) [PROD 2026-12-01]:**
- **Public pages:** homepage 200; the previously affected series category page 200.
- **GRX:** `/khotab-series-12242-38.grx` and `/khotab-series-12242.grx` both return 200.
  - Headers: expected attachment and content-type; Arabic file name encoded correctly.
  - Body: 3,594 bytes each; Windows-1256 decoding succeeds; CRLF line endings.
  - Identical SHA-256 `d10b23d92fab9408a9a90a11684948dc29dea43e5d390c58808d3335f835ebe3`.
  - These match the local result (3,594 bytes) [LOCAL].
- **AdminCP (authenticated browser):**
  - material 26245 edit page and its deletion confirmation page render;
  - author 188 video creation form renders, and archive.org metadata extraction succeeds;
  - the new optional mirror section renders, and two mirror groups were added dynamically;
  - additional-author search returns results;
  - the new Repair Counts page renders, with a 25 s sweep budget.

**Not production-tested** (the owner declined creating artificial production materials). These are covered **only** by local evidence (`docs/reports/khotab-material-family-final-verification.md`) and must not be described as production-verified:
- actual family creation and persistence;
- actual mirror creation and distribution to members;
- family member selection and persistence;
- the family panel for a newly persisted family;
- selective or full family deletion;
- an actual repair sweep execution;
- complete GetRight client compatibility;
- the full audio, group and series creation workflows.

The first legitimate production use of each should be checked read-only. For the family identity check, use the SQL in kit §12.

## 7. Post-deployment monitoring

The Laravel log was scanned from **2026-12-01 22:27:12 Africa/Cairo** (= 21:27:12 CET, the end of maintenance) [PROD 2026-12-01].

| Level | Count | Message | Attribution |
|---|---|---|---|
| error | 6 | `imagecreatefrompng(): gd-png: libpng warning: iCCP: known incorrect sRGB profile` (`app/Domain/Content/Services/ThumbnailService.php:193`) | **pre-existing**: also logged before deployment; the file is not part of the release. LOCAL-02 |
| warning | 256 | `Proxied download source problem` (`ProxiedDownloadStreamer`) | not attributed; the source file is unchanged by the release. M2 |
| warning | 9 | `Download refused: global capacity full` (`DownloadRejectionRecorder`) | not attributed; the source file is unchanged by the release. M3 |
| warning | 1 | `khotab-series .grx export: data-quality diagnostics` (`KhotabGrxDiagnostics`, **new in this release**) | the intended ADR-GRX-04 diagnostic: it records a historical data-quality event in some series instead of failing the export. Which series and event class is not yet recorded. M1 |
| — | 0 | GRX encoding errors (`iconv to windows-1256 failed`) | none in the inspected window |

Snapshot [PROD 2026-12-01]:
- 36 logical CPUs; 96 GiB available RAM;
- load average 6.46, 6.09, 6.21;
- 18 database connections, 1 running thread;
- 0 current InnoDB row lock waits.

## 8. Deviations, clarifications and open points

1. **Originals backup location** differs from the kit default: it is `/backup/way2allah-khotab-family-grx-originals-20261201-203146` instead of `/home/w2acp/deploy-backups/…`. Rollback must use the actual path (§4).
2. **The maintenance window** was 11 min 38 s against the planned "under a minute". It included manual execution and verification intervals. Runtime file installation itself took about 2 s. No failure was reported.
3. **Migration:** executed at about 20:49:13 CET on 2026-12-01, **before** maintenance mode was enabled (21:15:34 CET), as planned.
4. **Gate G14:**
   - **Single Laravel web server:** confirmed explicitly by the owner [OWNER 2026-12-01].
   - **Front end:** DNS for the main domain and `www` resolves to the server's public IP, and Apache `Timeout` is 300 s [PROD 2026-12-01].
   - **End-to-end timeout:** an effective HTTP timeout of ≥ 90 s has **not** been independently demonstrated. It stays **[PENDING]** (`known-issues.md` P2) and matters before the first real counter-repair run.
5. **Checksum scope:**
   - The 69 / 69 release checksum verification proves only that the 69 release files are the shipped versions.
   - The full 359-file local snapshot comparison was **not available** for the closure review (the scratch snapshot no longer exists). No production full-tree comparison was made.
   - Neither check proves that all other runtime files are unchanged; a future baseline collection (`baseline-tooling-design.md`) would cover that.
6. **Route cache:** its absence was **explicitly verified before deployment** [PROD 2026-12-01]. `route:clear` was the corresponding kit G7 action.
7. **Kit manifest erratum:** the shipped kit's `deployment-manifest.md` §1 names the source branch as `enhance-performance`. The `laravel-project` repository is actually on **`main`** (HEAD `8fc84f8`); `enhance-performance` is the branch of the separate Gen 2 (`7amlat`) repository. The kit stays as shipped, and the file contents and checksums are unaffected.
8. **Commit:** not made yet. Production runs `8fc84f8` + 69 uncommitted files. Once the owner commits from the same tree, `git show HEAD:<file> | sha256sum` must equal `release-files.sha256`.

## 9. Follow-ups created by this deployment

See `../known-issues.md`:
- LOCAL-01: mirror-group UX;
- LOCAL-02: ThumbnailService PNG error;
- M1–M3: monitoring items;
- PW1–PW8: deferred production write tests.

None is a deployment blocker.
