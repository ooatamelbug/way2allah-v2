# Khotab Material Family — final verification report

**Date:** 2026-11-29 · **Candidate:** working tree on `8fc84f8` (feature freeze) · **Previous deployed release:** `8fc84f8ad465b74afe3cdcc2bddd2c48576c029a`
**Scope:** the owner's final-verification instruction (feature freeze; D37–D39; D28 closure; restored matrices; real-engine, real-HTTP and browser verification; GRX combined regression; migration and rollback rehearsal; security review; inventory; production checklist).
**Nothing was staged, committed, pushed, merged, deployed or packaged. Production was not accessed. `olddb` was only read.**

Status keys used for every outstanding item: **BLOCKER** · **PRODUCTION VERIFICATION REQUIRED** · **ACCEPTED LIMITATION** · **DEFERRED OUT OF SCOPE** · **VERIFIED**.

---

## 1. Executive summary

- **Code changes in this phase (bounded corrections only):** D37 (storage-compatible text fields) and D38 (the counter-repair run never re-executes a step whose outcome is unknown). No other runtime change. No schema, index, charset, collation, connection or configuration change.
- **No correctness blocker remains locally.** Every restored and existing concurrency suite passed on MySQL 5.7.44 and on MariaDB 10.11.19 with snapshot isolation OFF and ON (§5); every race was proven by lock waits, InnoDB deadlock records or atomic-claim outcomes.
- **Real HTTP** (Apache prefork + mod_fcgid + php-cgi, and plain CGI): 15 / 15 scenarios on each engine plus the two lock-lifetime scenarios (§6, §7). **Browser:** 113 / 113 checks, including the natural archive.org «التالي» workflow (§8).
- **GRX:** the five runtime files are byte-identical to the approved state; all 86,631 exports (803,024 records) byte-identical to the approved GRX baseline, plus 1,434 real-kernel exports identical (§10).
- **Migration and code rollback rehearsed** in the mandatory order on MariaDB: 9 / 9 steps (§11, §12).
- **Remaining items are production evidence, not local defects** (§19), plus one pre-existing security observation outside this change (admin logout does not invalidate the session, §13).

## 2. D37–D39

### D37 — storage-compatible input validation — VERIFIED

**Investigation (actual columns).** Every stored text field of the three creation entry points and of the mirror insertion paths was probed with a 4-byte character on both real engines. All seven failed with a 500 before D37:

| Field (form → column) | Column | Failure before D37 |
|---|---|---|
| `link` → `nuke_islamic_khotab.link` | `text`, utf8mb3 | **1267** "Illegal mix of collations" in OLD's duplicate lookup |
| `title`, `description`, `MoreInfo` → `notes`, `meta_keywords`, `meta_description` | utf8mb3 | **1366** "Incorrect string value" on insert |
| mirror `comment` → `nuke_islamic_mirror.comment` | `varchar(255)`, utf8mb3 | **1366** |

`archive_gif` / `archive_frame` are download URLs, never stored: no rule added. Fields stored in `utf8mb4` columns (the audit log) need none.

**Implementation.** `App\Domain\Admin\Support\KhotabStorableText` (new): reads the destination column's live charset from `information_schema` (cached per connection, database, table and column); a `utf8mb4` column accepts everything; otherwise characters U+10000 and above, and invalid UTF-8, are refused. Used (a) as a validation rule in `StoreKhotabItemRequest` (six fields) and `StoreKhotabMirrorRequest::fieldRules()['comment']` (so also every creation mirror row and the family path), and (b) before any transaction in the three creation actions, `KhotabCreationMirrors::assertStorable()` (comments) and both mirror insertion actions. Field-specific Arabic messages (e.g. «يحتوي عنوان المادة على أحرف لا يدعمها نظام التخزين الحالي (مثل الرموز التعبيرية). يرجى إزالتها أو استبدالها ثم الحفظ مرة أخرى.»; the material link keeps D36's wording style: «يحتوي رابط المادة … يرجى استخدام رابط مُرمّز بشكل صحيح.»). The D36 mirror-link code is unchanged.

**Verification.** Feature tests `KhotabStorableTextValidationTest` 5 / 5 (every field × every entry point refused on its own key, every value and selection kept, nothing written; corrected resubmission stores Arabic, BMP CJK, ① and percent-encoding byte-identical; single and family mirror comments; every action refuses directly); a mutation (decision forced to "accept") fails all 5. Real engines, suite `d37` 5 / 5 on all three configurations (§5), including **D37e: with the title column switched to utf8mb4 on the disposable copy, the emoji title is stored — no restriction where the column supports it**. Browser: D37 errors with all values preserved, then the corrected resubmission (§8).

### D38 — cache locking and execution safety — VERIFIED (one correction made)

**Actual guarantees of the file store (Laravel 13, read in `vendor/`).**
- `Cache::add()` (the bulk-deletion claim) takes an exclusive `flock` on the key's file, checks expiry and writes inside the lock: **atomic across processes on one host and one local filesystem**. Claim files are never deleted before expiry, so there is no unlink race.
- `Cache::lock()` = `FileLock::acquire()` = `add()`: atomic acquisition. `release()` reads the owner and then deletes — two steps: a lock that **expired** at that exact moment could be deleted after another process acquired it (Laravel's own TOCTOU window). `flock` + `unlink` also allows a double holder only when a lock has already expired.
- Not guaranteed by the file store: several web servers (per host) and NFS/CIFS (`flock` semantics) — production gate.

**Finding and correction (bounded, KhotabRepairSweepRun).** Before D38 a step whose process died after committing authors but before saving the run state answered "busy" until the lock expired and was then **executed again automatically** — a silent replay of an operation with an unknown outcome — and correctness depended on the lock lifetime, which cannot be proven to cover the real envelope (budget + the last author's transaction, retried up to 3 times on deadlock or lock-wait timeout, each statement waiting up to `innodb_lock_wait_timeout`). Now:
1. before executing, a step **claims (run, sequence, attempt)** with `Cache::add` — never released; at most one automatic execution per step even if the lock failed or expired;
2. a claimed step with a free lock and an unadvanced run is **uncertain**: the run stops (`409 uncertain`), the page shows «توقف الإصلاح: انقطعت خطوة سابقة قبل أن يُحفظ ناتجها …» and offers **only** «متابعة الإصلاح بعد الانقطاع» (an explicit POST, `recover`), which repeats the slice under a new attempt;
3. the state is written only by the attempt that still owns the step (a late finisher never overwrites a recovery); a slow step that outlived its lock still saves its known result;
4. `start()` never restarts an uncertain run.
**Repeating a slice is safe:** each author is re-verified under its row locks; counters and `repair_counts` rows are written only where they differ — proven: the recovered run equals the uninterrupted reference including every audit row (feature test; H12; browser). Only the run's change statistics of the lost slice are not recovered (the page says so; the audit log has them). **This is not exactly-once execution**, and no such claim is made.

**Evidence.**

| Requirement | Evidence | Result |
|---|---|---|
| Atomic one-time confirmation claim | H7: two simultaneous confirms + a replay from two tabs of one session → one deletion, two refusals; a stale session written back by a slow request afterwards restored the payload — the replay was refused as **USED** by the claim | VERIFIED |
| Concurrent access, one cache directory | H9 (three tabs, one execution), H9b (two admins' runs: one step at a time application-wide), H1–H8 | VERIFIED |
| Lock ownership; expired-lock release | H14: a step held 330 s (> its 325 s lock); a request meanwhile got **uncertain** (nothing executed, no audit row); the slow step then saved its result — its `release()` did not remove a newer lock (it holds none); Laravel's release window documented above | VERIFIED (+ ACCEPTED LIMITATION: Laravel's microsecond release window, harmless under the claim) |
| Concurrent steps / duplicate continuations | H9, H9b, feature tests | VERIFIED |
| Stale session write-back | H7 (bulk deletion); the repair run keeps only its id in the session | VERIFIED |
| Request exceeding its expected duration | H14 | VERIFIED |
| Process terminated unexpectedly, after DB commit, before state persisted | **H12**: SIGKILL just before the run-state write (`X-Conc-Kill-Cache`) → 500; "busy" for 304 s (the dead lock's lifetime at budget 0), then **uncertain**; recovery explicit; final counters exact; no author has two `repair_counts` rows | VERIFIED |
| Process terminated inside a bulk-deletion transaction | H8b: SIGKILL right after the first material delete → every table identical (rolled back); the consumed claim answers "used"; a fresh review deletes normally | VERIFIED |
| Committed operation whose HTTP response is lost (state persisted) | H11: client gives up mid-step; the retry of the same sequence number gets **replayed** | VERIFIED — distinct from H12 |
| Cache state lost | H13: cache directory cleared mid-run → **410 expired**, nothing runs, only an explicit new start | VERIFIED |
| Never an automatic full restart | H10 (server-side session expired → 410, explained), H13, browser | VERIFIED |
| Lock lifetime vs real envelope | lifetime = budget + 300 s; correctness no longer depends on it (claim); it only decides how long a dead step answers "busy" (≈ 5 min) | VERIFIED / ACCEPTED LIMITATION (the wait) |
| Production cache configuration and topology | — | PRODUCTION VERIFICATION REQUIRED (checklist 1.4–1.7) |

### D39 — category cascade and deletion consequences — VERIFIED locally; PRODUCTION VERIFICATION REQUIRED

- **What removes the rows:** no application code writes `khotab_category_index`. The database does it inside the deleting statement: `fk_khotab_category` (ON DELETE CASCADE) and `trg_khotab_after_delete` (`DELETE FROM khotab_category_index WHERE khotab_id = OLD.id`). Category membership is maintained from `cat` by the insert / update triggers (`sync_khotab_categories`).
- **Suite `d39`, 5 / 5 on all three configurations:** a bulk deletion removes exactly the deleted materials' rows; a bulk deletion failing at its third target (disposable BEFORE DELETE test trigger) restores **every** category row and every other table; with the foreign key dropped the trigger alone removes them; with the trigger dropped the cascade alone does; the single delete through a forced-deadlock retry leaves them exact. Every scenario of every suite now also checks the category index (no orphan row, rows = `cat`).
- **Local fixture vs production:** the local `olddb` update triggers use `OLD.cat <> NEW.cat`; production's are NULL-safe (owner, 2026-11-25) — the harness now installs the NULL-safe form (`fixtures/production-form-triggers.sql`). The delete trigger is confirmed on production; **the FK cascade was never in an owner output** (the design doc's earlier [C] corrected, v11 §1.4).
- **Review-page statement** «وتُزال تصنيفاتها» is accurate if either mechanism exists on production — **release gate: checklist 2.7**.

## 3. D28 closure — VERIFIED

FC9 on the real AUTO_INCREMENT (all three configurations): a stale member row planted on the id the next copy will receive → the multi-author creation refused on `additional_authors`, **nothing changed** (materials, audit, counters, families, the stale row); the immediate resubmission succeeds with new ids; the stale row untouched. Rehearsal step 11: a member deleted by the previous release stays an inert row, skipped, never removed. Same-second id reuse remains the documented **ACCEPTED LIMITATION** (MariaDB ≥ 10.2.4 never reuses AUTO_INCREMENT values; MySQL 5.7 can after a restart).

## 4. Restored concurrency matrices — VERIFIED

Reconstructed from the design records; every scenario's purpose, sequence, synchronization, expectation, invariants and every difference from the original are in **`tests/Concurrency/RESTORED-SCENARIOS.md`**. Code: `scenarios/phase1.py` (12), `phase1b.py` (22), `phase1c.py` (15), `phase3.py` (11), helpers `lib/restored.py`; fixtures `p1`, `p1L` (105,012 materials: group 30 + 5,000, 3,000 in series 40, 100,000 filler) and `p3`. Differences stated there (not hidden): group counters after detach / series edit are OLD's unmaintained rule (as in the original matrix); fixture mirrors for the moves; wrong counters before the repair scenarios so the repair holds its locks; the blocker's weight generated without reading rows. Not re-run: the optional pre-Phase-1 comparison.

Restored suites on every configuration: phase1 12, phase1b 22, phase1c 15, phase3 11 (60 scenarios) on the suite fixtures, and phase1b / phase1c (37) on the large fixture — **all passed**; per-scenario results in §5.

## 5. Complete real-engine regression

Configurations: MySQL 5.7.44; MariaDB 10.11.19 (`innodb_snapshot_isolation` OFF); MariaDB 10.11.19 (ON). Raw results: `tests/Concurrency/results/final/<suite>-<configuration>.jsonl`.

**Every scenario passed on every configuration: 167 per configuration (130 on the suite fixtures + 37 on the large fixture), 501 runs.**

| Configuration | Small / suite fixtures | Large fixture (p1L) |
|---|---|---|
| MySQL 5.7.44 | **130 / 130** | **37 / 37** |
| MariaDB OFF | **130 / 130** | **37 / 37** |
| MariaDB ON | **130 / 130** | **37 / 37** |

**phase1**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| S1 | ✓ | ✓ | ✓ | waits 1 |
| S2 | ✓ | ✓ | ✓ | waits 1 |
| S3 | ✓ | ✓ | ✓ | waits 1 |
| S3b | ✓ | ✓ | ✓ | waits 1 |
| S4 | ✓ | ✓ | ✓ | waits 1 |
| S5 | ✓ | ✓ | ✓ | waits 1 |
| S5b | ✓ | ✓ | ✓ | waits 1 |
| S6 | ✓ | ✓ | ✓ | waits 1 |
| S7 | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 2 |
| S7b | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 2 |
| S8 | ✓ | ✓ | ✓ | waits 1 |
| S9 | ✓ | ✓ | ✓ | waits 1 |

**phase1b**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | MySQL 5.7.44 (large) | MariaDB OFF (large) | MariaDB ON (large) | Evidence (MySQL) |
|---|---|---|---|---|---|---|---|
| G1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| G2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| G3 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| G4 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| G5 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| G6 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| D1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| D2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| D3 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| D4 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| R1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| R2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| R3 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| R4 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| R5 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| R6 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| P1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| P2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| P3 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| P4 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| P5 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| GF1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 2 |

**phase1c**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | MySQL 5.7.44 (large) | MariaDB OFF (large) | MariaDB ON (large) | Evidence (MySQL) |
|---|---|---|---|---|---|---|---|
| U1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| U2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| U3 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| U4 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 2 |
| U5 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| U6 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| U7 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| U8 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| V1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| V2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| W1 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 13 |
| W2 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 13 |
| W3 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, attempts 13 |
| W4 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1 |
| W5 | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 14 |

**phase3**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| FC1 | ✓ | ✓ | ✓ | waits 1 |
| FC2 | ✓ | ✓ | ✓ | waits 1 |
| FC3 | ✓ | ✓ | ✓ | waits 1 |
| FC4 | ✓ | ✓ | ✓ | waits 1 |
| FC4b | ✓ | ✓ | ✓ | waits 1 |
| FC5 | ✓ | ✓ | ✓ | waits 1 |
| FC6 | ✓ | ✓ | ✓ | waits 1 |
| FC7 | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 2 |
| FC7b | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 2 |
| FC8 | ✓ | ✓ | ✓ | waits 1, deadlock recorded, attempts 2 |
| FC9 | ✓ | ✓ | ✓ | — |

**phase4**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| A1 | ✓ | ✓ | ✓ | waits 1 |
| A2 | ✓ | ✓ | ✓ | waits 1 |
| A3 | ✓ | ✓ | ✓ | waits 1 |
| A4 | ✓ | ✓ | ✓ | waits 1 |
| A5 | ✓ | ✓ | ✓ | waits 1 |
| B1c | ✓ | ✓ | ✓ | — |
| B2c | ✓ | ✓ | ✓ | — |
| B1 | ✓ | ✓ | ✓ | waits 1 |
| B1b | ✓ | ✓ | ✓ | waits 1 |
| B2 | ✓ | ✓ | ✓ | waits 1 |
| B2b | ✓ | ✓ | ✓ | waits 1 |
| B3 | ✓ | ✓ | ✓ | waits 1 |
| B4 | ✓ | ✓ | ✓ | waits 1 |

**corrections**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| D31 | ✓ | ✓ | ✓ | — |
| D32a | ✓ | ✓ | ✓ | waits 1 |
| D32b | ✓ | ✓ | ✓ | waits 1 |
| D32c | ✓ | ✓ | ✓ | waits 1 |
| D32d | ✓ | ✓ | ✓ | waits 1 |

**phase5**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| F1 | ✓ | ✓ | ✓ | waits 1 |
| F2 | ✓ | ✓ | ✓ | waits 1 |
| F2b | ✓ | ✓ | ✓ | waits 1 |
| F3 | ✓ | ✓ | ✓ | waits 1 |
| F3b | ✓ | ✓ | ✓ | waits 1 |
| F4 | ✓ | ✓ | ✓ | waits 1 |
| F4b | ✓ | ✓ | ✓ | waits 1 |
| F5 | ✓ | ✓ | ✓ | waits 1 |
| F5b | ✓ | ✓ | ✓ | waits 1 |
| F6 | ✓ | ✓ | ✓ | waits 1 |
| F6b | ✓ | ✓ | ✓ | waits 1 |
| F7 | ✓ | ✓ | ✓ | waits 1 |
| F7b | ✓ | ✓ | ✓ | waits 1 |
| F8 | ✓ | ✓ | ✓ | waits 1 |
| F8b | ✓ | ✓ | ✓ | waits 1 |
| F9 | ✓ | ✓ | ✓ | waits 1 |
| F10 | ✓ | ✓ | ✓ | — |

**phase6a**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| D36a | ✓ | ✓ | ✓ | — |
| D36b | ✓ | ✓ | ✓ | — |
| D36c | ✓ | ✓ | ✓ | — |
| D36d | ✓ | ✓ | ✓ | — |

**phase6b**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| X1 | ✓ | ✓ | ✓ | waits 1 |
| X2 | ✓ | ✓ | ✓ | waits 1 |
| X2b | ✓ | ✓ | ✓ | waits 1 |
| X3 | ✓ | ✓ | ✓ | waits 1 |
| X3b | ✓ | ✓ | ✓ | waits 1 |
| X4 | ✓ | ✓ | ✓ | waits 1 |
| X4b | ✓ | ✓ | ✓ | waits 1 |
| X5 | ✓ | ✓ | ✓ | waits 1 |
| X5b | ✓ | ✓ | ✓ | waits 1 |
| X6 | ✓ | ✓ | ✓ | waits 1 |
| X7 | ✓ | ✓ | ✓ | waits 1 |
| X7b | ✓ | ✓ | ✓ | waits 1 |
| X8 | ✓ | ✓ | ✓ | — |
| X8b | ✓ | ✓ | ✓ | waits 1 |
| X9 | ✓ | ✓ | ✓ | waits 1 |
| X9b | ✓ | ✓ | ✓ | waits 1 |
| X10 | ✓ | ✓ | ✓ | waits 1 |
| X11 | ✓ | ✓ | ✓ | — |

**phase6c**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| C1 | ✓ | ✓ | ✓ | — |
| C2 | ✓ | ✓ | ✓ | — |
| C3 | ✓ | ✓ | ✓ | waits 1 |

**d37**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| D37a | ✓ | ✓ | ✓ | — |
| D37b | ✓ | ✓ | ✓ | — |
| D37c | ✓ | ✓ | ✓ | — |
| D37d | ✓ | ✓ | ✓ | — |
| D37e | ✓ | ✓ | ✓ | — |

**d39**

| Scenario | MySQL 5.7.44 | MariaDB OFF | MariaDB ON | Evidence (MySQL) |
|---|---|---|---|---|
| D39a | ✓ | ✓ | ✓ | — |
| D39b | ✓ | ✓ | ✓ | — |
| D39c | ✓ | ✓ | ✓ | — |
| D39d | ✓ | ✓ | ✓ | — |
| D39e | ✓ | ✓ | ✓ | — |


Invariants after every scenario: material, mirror counters and orphans (only the D18 ones a scenario states), per-author duplicates, author / series / group counters (group counters except where OLD never maintains them), category index, family membership integrity (no empty family, no dangling member, no identity mismatch), preserved invalid memberships (FC9, rehearsal), audit pairs and bulk audit, containers (restored suites). Atomic rollback and absence of partial writes: B1b, B3, F-suite, X-suite, D39b, H8b, FC9. Race evidence: `waited ≥ 1` required in every concurrent scenario; forced deadlocks require InnoDB's deadlock record to change.

## 6. Real HTTP concurrency — VERIFIED

**Server:** the production-like lab (`w2a-lab-fcgi:local`, `tools/download-lab/`): Apache 2.4 prefork, `mod_fcgid` + `php-cgi` 8.3 under the account user (port 18091), and plain CGI, one `php-cgi` per request (18092); 40 workers. The candidate is served from a scratch copy whose only difference is the front controller (`http/front.php`: identical request handling, plus a fail-closed check of the disposable database's marker and test hooks active only in the lab container). Sessions, CSRF, middleware, authentication, authorization and the file cache are the real ones; independent sessions are real logins; tabs share a cookie jar.

| # | Scenario | MariaDB fcgid | MySQL fcgid | MariaDB CGI |
|---|---|---|---|---|
| H1 | duplicate ordinary mirror submissions (two tabs) | ✓ | ✓ | ✓ |
| H2 | concurrent multi-author creations with the same mirror (two admins) | ✓ | ✓ | |
| H3 | overlapping family mirror insertions | ✓ | ✓ | ✓ |
| H4 | family mirror insertion vs deletion of a target | ✓ | ✓ | |
| H5 | family mirror insertion vs author reassignment | ✓ | ✓ | |
| H6 | overlapping bulk deletions (two admins) | ✓ | ✓ | ✓ |
| H7 | one confirmation used twice at once, replayed, stale session write-back | ✓ | ✓ | ✓ |
| H8 | confirmation made stale by another admin's edit | ✓ | ✓ | |
| H8b | process killed inside the bulk deletion | ✓ | ✓ | ✓ |
| H9 | three simultaneous continuations (tabs) | ✓ | ✓ | ✓ |
| H9b | two admins' runs at once | ✓ | ✓ | |
| H10 | server-side session expired mid-run | ✓ | ✓ | |
| H10b | logout + new login (same browser) — see §13 | ✓ | ✓ | |
| H11 | lost response after the state was saved | ✓ | ✓ | ✓ |
| H12 | killed after DB commit, before state saved | ✓ (busy 304 s → uncertain → recovery) | | |
| H13 | cache state lost | ✓ | ✓ | |
| H14 | step outlives its lock (330 s) | ✓ | | |

Every concurrent scenario required a real LOCK WAIT (or the claim's outcome). **Production difference:** production runs PHP as CGI/FastCGI under Apache (handler **[P]**, checklist 1.1); the lab reproduces both handlers but not the host's limits (`FcgidIOTimeout`, proxy timeouts, `max_execution_time` semantics): a cut step is safe (D38) but would stop the run — **PRODUCTION VERIFICATION REQUIRED** (1.2, 1.8).

## 7. Cache-lock and interruption safety — see §2 (D38)

## 8. Browser verification — VERIFIED (113 / 113)

Headless Chrome over the DevTools protocol; RTL checked; desktop 1280 px and narrow 390 px (no horizontal overflow). Screenshots and `browser-results.json`: `docs/reports/khotab-material-family-final-browser/`.

| Suite | Server | Checks |
|---|---|---|
| `natural/` (`browser/final.mjs`) | the fcgid lab, MariaDB | **39 / 39**: «التالي» on the author, group and series entry points against the real archive.org item `Media-way2Allah_4643` (sizes 51.6 / 53.4 / 75.4 MB, 18–21 frames, the still frame downloaded and stored), multi-author with a mirror, the D34 message, D37 errors with every value kept and the corrected resubmission, a duplicate conflict named on its row and resolved by removing the sheikh, single-author with and without mirrors; family discovery from every member, default current-member selection, «تحديد الكل», a subset, an independent mirror deletion, discovery after the original primary's deletion; bulk deletion with accurate consequences and final message; counter repair: one click, progress, a network interruption retried, **an uncertain step stopping the page with only the explicit recovery, then completion**, cache loss → expired and no restart |
| `phase4-creation/` | dev server, MariaDB | 16 / 16 (mirror rows, limits, submit protection, conflicts on the right row, preserved rows, no section without `khotab.addmirror`) |
| `phase5-family/` | dev server (demo restriction) | 19 / 19 (panel, permission-disabled members, hidden members, conflicts, video-only admin) |
| `bulk-deletion/` | dev server (demo restriction) | 21 / 21 (separate controls, no default selection, checkbox and count, cancel, stale and duplicate submission, narrow, video-only admin) |
| `counter-repair/` | dev server, budget 1 s, 313 authors | 18 / 18 (one click, reload, three simultaneous requests, offline, logout, expiry message, narrow) |

Two script expectations were stale and updated (not the application): `phase4.mjs` still expected the pre-D34 success text and the pre-harness fixture link `p4/taken.mp4`. `phase6b/6c.mjs` default their database checks to `my57`; the re-run sets `W2A_CONC_ENGINE`. Chrome profiles now always go to a temporary directory (one had been written under `docs/` and was deleted).

## 9. Large-data counter repair

**Dataset (faithful reconstruction of the Phase 1C real-data run, §20.2):** a read-only, data-only dump of the local `olddb` rows of `nuke_islamic_authors` (**736**), `nuke_islamic_series` (**14,552**), `nuke_islamic_groups` (**328**) and `nuke_islamic_khotab` (**292,592**) loaded into the disposable database — before the repair 167 author counters and 45 group counters were wrong. No index added, no timeout raised, the algorithm and the 25 s default budget unchanged. Harness: `tests/Concurrency/largerepair/run.py`; results `results/final/largerepair-<engine>.json`.

| Measure | MySQL 5.7.44 | MariaDB 10.11.19 |
|---|---|---|
| Reference: the approved D22 action in one uninterrupted call | 436.6 s, 744 transactions, 48 MB, `failed = []` | 466.6 s, 744 transactions, 48 MB, `failed = []` |
| **New UX through the real HTTP lab** (one explicit start, sequential steps, 25 s budget) | 14 executed requests, **424 s** | 14 executed requests, **412 s** |
| Longest request (HTTP) | **59.3 s** (25 s budget + one large author) | 42.6 s |
| Worker slices (same budget): count / longest / peak memory | 16 / 52.5 s / 48 MB | 17 / **65.7 s** / 48 MB |
| Lock hold | one author's transaction at a time (Phase 1C: ≈ 70 ms typical; the longest author's is the long slice) | same |
| Unrelated operation during a step (another admin's mirror insert) | 174 ms | 92 ms |
| Progress accuracy (processed + remaining = total on every executed step; reconciliation pending → done) | consistent | consistent |
| Failed-author reporting | none failed (failure reporting covered by the feature tests) | none failed |
| Final group reconciliation | done | done |
| **Final state vs the approved algorithm** (author counters, series counts and groups, group counts, every material's series / group / channel) | **identical** (HTTP run and worker slices) | **identical** (both) |
| Interruption: a lost response (client gave up mid-step) | the retried step answered *busy* until the running step finished, then *replayed* — not executed twice | *replayed* |
| Interruption: page closed 20 s mid-run, then continued | nothing ran meanwhile (no audit row); continued from the saved state | same |

**Execution envelope:** a single step can take **≈ 66 s** on the real data (budget + one large author). The step lock (325 s) covers it; a web / proxy timeout below that would cut such steps — safe under D38 (the run stops as *uncertain*), but the run could not progress past a large author: **production timeouts ≥ 90 s are a release gate** (checklist 1.8).

## 10. GRX combined regression — VERIFIED

- **Checksums:** `CategoryDownItemsController.php` `7524f09c…`, `KhotabGrxExport.php` `70a64a32…`, `KhotabGrxText.php` `18e07723…`, `KhotabGrxLink.php` `0773e83e…`, `KhotabGrxDiagnostics.php` `7acfeffa…` — all equal to the approved values (full values §16); shared helper `ArchiveOrgLink.php` `bbbe1ee8…` unchanged; no GRX dependency (`ContentListingService`, content models, routes, bootstrap, config, `composer.lock`) differs from `8fc84f8`.
- **Corpus (`tools/grx-corpus/`, persisted):** every visible export of the read-only local `olddb` built twice by the candidate and by the **approved GRX baseline** (= `git archive 8fc84f8` + the five approved files): **14,115 whole-series + 72,516 category exports, 803,024 records** (the recorded figure) — **0 body differences, 0 header differences, 0 non-200, 0 structural failures** (Windows-1256, control bytes, record count = visible rows, names present and Windows-unique, paths ≤ 259), **0 non-deterministic**; manifest SHA-256 `27b1375a7d3d156c13db37f11fbfed8bcb3de7d4f0c9901f4c7f367e856e4a83` for both.
- **Real HTTP kernel:** 1,434 exports (every 20th whole, every 100th category, the incident series) through routing, controller, listing query and headers: identical between the trees and identical to the builder output (so the builder's prefetched row order is the listing's own, as EXPLAIN shows); `/khotab-series-12242.grx` and `/khotab-series-12242-38.grx` → 200, 14 records.
- **Test suites:** `KhotabGrxExportTest`, `CategoryDownItemsControllerTest` and `tests/Unit/Support/ArchiveOrgLinkTest` in the full suite (§14) — covering the Windows-1256 cases, the incident series, whole / category exports, Content-Disposition, sanitization, collisions, storage-node normalization, percent-encoding preservation, malformed-link fallback and diagnostics deduplication.
- No stored link or title was modified; the deferred malformed-link cleanup was not reopened. Unexpected differences: none.

## 11. Migration rehearsal — VERIFIED (MariaDB 10.11.19)

`tests/Concurrency/rehearsal/rehearse.py maria <8fc84f8 tree>`; evidence `results/final/rehearsal-maria.jsonl`. The previous release ran from `git archive 8fc84f8` with its own `vendor/` and no `.env` (database settings only from the rehearsal), both trees through the real HTTP lab.

| Step | Result |
|---|---|
| 1. previous release's database (p1L, 105,012 materials, 241 legacy tables, no family table) | ✓ |
| 2. backup and verify (dump restored into a scratch database on the disposable server; every table's checksum equal) | ✓ |
| 3. previous runtime: public pages, GRX, admin edit / update / mirror / delete / multi-author creation | ✓ |
| 4–5. the approved migration file installed into the previous tree and applied with its artisan (`migrate --database=main --path=…`, 57 ms) | ✓ |
| 6. exactly two new tables (InnoDB, utf8mb4_unicode_ci), five indexes (two PRIMARY, `idx_kmf_primary`, `uq_kmfm_khotab`, `uq_kmfm_family_position`), no foreign key; every legacy table definition and checksum unchanged by the migration; both tables empty (no backfill); migration recorded | ✓ |
| 7. mixed window: previous runtime with the tables present — every workflow works, no family row written | ✓ |
| 8. candidate activated (a fresh copy: views compile anew; no route / config cache exists in the package) | ✓ |
| 9. smoke: historical material edited / mirrored / deleted; multi-author creation with a mirror → a valid family (identity = id + time on every member); panel on every member; family mirror on all; bulk review cancelled; single member delete; public pages; all invariants (D18 orphans of the deleted member only) | ✓ |

**Mixed-version window:** the previous runtime never reads or writes the family tables; with the tables present it is fully functional (7, 10). A window in which **both** runtimes serve requests (a non-atomic file copy) can at worst leave a stale membership when the old code deletes a family member — handled by the identity rules (inert, skipped, D13/D28). The real risk of a non-atomic copy is a half-updated application (new routes or views with old classes): **release step — switch the code atomically or in maintenance mode, after the migration** (PRODUCTION VERIFICATION REQUIRED for the method; also re-cache routes / config only if production caches them — checklist).

## 12. Code rollback rehearsal — VERIFIED

| Step | Result |
|---|---|
| 10. previous runtime with **populated** family tables: edit and mirror pages of a member, a mirror added, a member reassigned (author changed), a member deleted; public pages and GRX | ✓ all 200 / 302 |
| family tables during the previous runtime | **byte-identical** (it never writes them) |
| migration record | kept; the previous release's `migrate` never touches the family tables (its `--pretend` lists only its own unrelated pending download-telemetry migrations, never applied to the disposable database) |
| 11. back to the candidate: the reassigned member still a verified member (identity unchanged); the member deleted by the previous release is an **inert row**, not shown, never removed; the family kept by it; further deletion works | ✓ |

No destructive schema rollback was executed. `down()` still refuses populated tables (Phase 2, §21.4); any destructive rollback remains a separate owner decision with a verified backup and a maintenance window.

## 13. Security and correctness review

| Area | Review | Status |
|---|---|---|
| Authorization, every new endpoint | routes behind `admin.role` + `khotab.delitem` (review / show / confirm), `khotab.editauthor` (repair start / show / step / recover), `khotab.addmirror` (family insertion); actions re-authorize per record on the **locked** rows (D32, `canDelete`, family targets); feature tests cover each | VERIFIED |
| CSRF | every state-changing route is POST / PUT / DELETE under `VerifyCsrfToken` (only the legacy `backup.php` is exempt, unchanged); the JSON step sends `X-CSRF-TOKEN`; a wrong token → 419 (H10) | VERIFIED |
| IDOR / forged ids | bulk deletion trusts only the server-side session payload (random 40-char nonce, bound to admin and route material, fingerprinted targets); family targets revalidated against verified members of the locked family; the repair run is bound to its admin (another admin → 403/410, H10b) | VERIFIED |
| Family-member disclosure | members the admin cannot view are never listed; the whole-family refusal names no member | VERIFIED |
| Mass assignment | writes use explicit column lists (query builder); no request array is mass-filled | VERIFIED |
| Input validation | D36 / D37; sizes, counts, ids validated | VERIFIED |
| SQL binding | every value bound; the only interpolated identifiers (D31's charset / collation) come from `information_schema` and are validated against `^[A-Za-z0-9_]+$`, failing closed | VERIFIED |
| Duplicate comparison | in the database under the column's own collation (D31) | VERIFIED |
| Transactions, lock order, retries, snapshots | canonical order L0–L5, locks before the first plain read, three attempts (D17), restarts on a changed target set; snapshot isolation ON passes | VERIFIED |
| Confirmation replay; cache lock ownership / expiry; uncertain outcomes | §2 D38 | VERIFIED |
| Audit atomicity | audit rows in the same transaction (rolled back with it: B1b, X-suite, H8b) | VERIFIED |
| Destructive side effects | deletion removes only the selected materials and their DB-maintained rows (D18; D39) | VERIFIED |
| Query counts | per-operation statement counts measured in Phases 4–6 unchanged by D37 (one cached `information_schema` read per field per process) | VERIFIED |
| Historical data | rehearsal (historical materials managed); invalid memberships ignored and preserved | VERIFIED |
| **Admin logout keeps the session** (`AdminAuthController::logout` logs the guard out and regenerates only the CSRF token) — session data, including a repair run id or a pending bulk confirmation, survives a logout and a new login by the **same** admin in the same browser (both are bound to the admin id: another admin cannot use them). Pre-existing, outside this change; not modified | — | **DEFERRED OUT OF SCOPE** (owner decision whether to invalidate the session on logout) |
| Lab-only code | `http/front.php` and the harness are never part of the application; the deployment package must exclude `tests/` and `tools/` | PRODUCTION VERIFICATION REQUIRED (packaging) |

### Decision traceability D1–D39

| D | Where implemented | Verified by |
|---|---|---|
| D1, D2, D13 | `KhotabMaterialFamilies::leave()`, bulk deletion | FC1, FC2, X9, rehearsal 11, feature tests |
| D3 | panel actual counts (aggregated query) | Phase 5 tests, browser |
| D4, D5, D12 | creation mirror section | Phase 4 tests, browser phase4 |
| D6 | unchanged behaviour | Phase 4 tests |
| D7, D14 | `KhotabFamilyAccess`, panel | Phase 5 tests, browser phase5 (video-only admin) |
| D8 | hidden members targetable, marked | Phase 5 / 6B browser |
| D9, D10, D21 | shared writer, locks, refusal | S1, S2, S5, A1–A5 |
| D11 | panel on mirror + edit pages | browser |
| D15, D16 | bulk deletion review / confirmation | 6B tests, X-suite, H6–H8b, browser |
| D17 | `KhotabLockProtocol::ATTEMPTS` | S7, S7b, GF1, W5, FC7–FC8, B3, X10 |
| D18 | deletion side effects unchanged | S5b, V2, orphan allowances, D39 |
| D19, D20, D23 | lock-order changes, protocol completion, series edit | restored 1 / 1B / 1C matrices |
| D22 | per-author sweep | W1–W5, C1–C3, §9 |
| D24 | NULL/missing authors unchanged | tests; checklist 2.6 |
| D25 | mirror move refusal | V1, V2 |
| D26 | code-only rollback, guarded `down()` | §12, §21.4 |
| D27 | Admin-domain APIs | code review |
| D28 | identity guard | FC9, rehearsal 11 |
| D29 | discovery after the primary's deletion | browser natural, feature tests |
| D30 | writer extraction (Phase 4A) | parity capture |
| D31 | DB-decided duplicates | corrections suite |
| D32 | locked-container authorization | corrections suite |
| D33 | mirror audit `source` | tests |
| D34 | creation messages | tests, browser |
| D35 | persistent harness | `tests/Concurrency/` |
| D36 | mirror link storability | phase6a suite, tests |
| D37 | text-field storability | d37 suite, tests, browser |
| D38 | repair-run claim / uncertain / recovery | H7–H14, tests, browser |
| D39 | category consequences | d39 suite, checklist 2.7 |

## 14. Full regression

| Suite | Tests | Passed | Skipped | Failed |
|---|---|---|---|---|
| **Full Pest suite** (`php artisan test`) | **4,660** | **4,607** | **52** | **1** — the known installer test (§15) |
| `tests/Feature/Admin` (Khotab, mirrors, Material Family, D37, D38, bulk deletion, repair run) | 1,763 | 1,750 | 13 | 0 |
| `tests/Feature/Content` (incl. GRX: `KhotabGrxExportTest`, `CategoryDownItemsControllerTest`) | 1,817 | 1,816 | 1 | 0 |
| `tests/Feature/Anasheed` | 39 | 39 | 0 | 0 |
| `tests/Unit` (incl. `ArchiveOrgLinkTest`) | 89 | 89 | 0 | 0 |
| `tests/Architecture` | 7 | 7 | 0 | 0 |
| PHPStan | — | **0 errors** | — | — |
| Pint (`--test`, whole project) | — | passed (after formatting three harness files) | — | — |
| Persistent concurrency suites | 501 runs | 501 | 0 | 0 (§5) |
| Real HTTP | 15 + 15 + 7 + 2 | all | 0 | 0 (§6) |
| Browser | 113 checks | 113 | 0 | 0 (§8) |

**Skipped (52), all environmental and pre-existing:** no `ext-gd` in this runtime (image-processing paths); file-permission tests that cannot fail as this user; optional external databases not configured (`W2A_MARIADB_TEST_*`, `W2A_MYSQL_BYTE_TEST_*`); the real Variety tables absent; read-only media mounts; opt-in benchmarks (`W2A_SHADOW_BENCH`); the Gen 2 tree not beside the project. **The full suite is not green: one known environmental failure remains.**

## 15. Known installer failure — ACCEPTED LIMITATION (environmental, unrelated)

`tests/Feature/DeploymentInstallerControllerTest.php`, test «a rerun cannot change existing Laravel grants or super-admin memberships through legacy data»: **identical failure on the candidate and on the unchanged previous release** (`git archive 8fc84f8` with its own vendor, run independently). Cause: the test runs `RoleSeeder`, which assigns super-admin to the legacy vBulletin ids `[1, 16715]` through the `vbulletin` connection; this machine's `.env` points that connection at a real local vBulletin database where user 16715 exists, so a `VbUser 16715` membership appears where the test expects none. `database/seeders`, the test and `app/Domain/Identity` are unchanged since `8fc84f8`. The test was not modified, skipped or weakened.

## 16. Changed-files inventory (against `8fc84f8`)

Counts: 58 runtime files (app, config, factories), 1 migration, 12 routes / views, 22 test files, 154 harness files (`tests/Concurrency/` + `tools/grx-corpus/`), 102 browser assets, 7 documents, 3 other (`tools/grx-corpus/`).

### runtime

| Path | Status | Reason | Phase | Deployment dependency | SHA-256 |
|---|---|---|---|---|---|
| `app/Domain/Admin/Actions/Khotab/DeleteKhotabGroupAction.php` | modified | lock protocol (discover / lock / re-read), same writes | 1B | — | `556d5819d1bc6ede4d983d246e9d7327c4458bf0f3b34d3786f9b60030798424` |
| `app/Domain/Admin/Actions/Khotab/DeleteKhotabItemAction.php` | modified | lock protocol; family membership removal; shared deletion (KhotabItemDeletion) | 1, 3, 6B | requires the family migration first | `c048dcfa2d00f0fa919bfbc80eda5d94340f31236c337e3a1dd40fb48569047f` |
| `app/Domain/Admin/Actions/Khotab/DetachKhotabSeriesAction.php` | modified | lock protocol | 1B | — | `9e50ff5ab61316a6bcd9eba6ca18002d3a535c41c083f53186b7ee37cc2a455d` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabAuthorItemAction.php` | modified | author locks first; family; mirrors at creation; D32 locked-section authorization; D36/D37 guards | 1, 3, 4B, D32, D36, D37 | requires the family migration first | `564447207d8f1a8fe764ae843279a9bc066ac7cee85c83294c78a1d26a42cacc` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabItemAction.php` | modified | group flow: same as the author flow | 1, 3, 4B, D32, D36, D37 | requires the family migration first | `d61c1d6a6dac5027eb119964a6ff1141b9cf74def32b25bbd7521b1410f117f5` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabSeriesItemAction.php` | modified | series flow: same as the author flow | 1, 3, 4B, D32, D36, D37 | requires the family migration first | `ccef60c1c28bda38e8a9dabd24d2177fcf3571c1a64299c836d2e767836dbf92` |
| `app/Domain/Admin/Actions/Khotab/KhotabAdditionalAuthorCopies.php` | modified | author locks, family opening / completion, D28 conflict check | 1, 3 | requires the family migration first | `d262105c9eeb3874ca461c1d033f849fc55f726674bc475725f5f39bc95d465e` |
| `app/Domain/Admin/Actions/Khotab/KhotabItemCreation.php` | modified | creation result: copies, mirrors (D34 messages) | 4B, D34 | — | `6649c5bde41dfdc2cca940c91de3fbf6e0c896ff84ca0e22b0956cd82de18c13` |
| `app/Domain/Admin/Actions/Khotab/MoveKhotabItemAction.php` | modified | lock protocol | 1 | — | `6106b86d5dd265b03b4342931bbe1d8f4ffb72573a4d2f7e62ee28b6b6fd8252` |
| `app/Domain/Admin/Actions/Khotab/ReArrangeKhotabItemsAction.php` | modified | lock protocol | 1B | — | `9d29862942e1378d914c6647cab245ebfe0cb96772bbd03fd724e0ed2d232da7` |
| `app/Domain/Admin/Actions/Khotab/ReArrangeKhotabSeriesItemsAction.php` | modified | lock protocol | 1B | — | `457fea9be64c7e612893133b31d74e157d5ae6c330732032972c13f6022290ee` |
| `app/Domain/Admin/Actions/Khotab/RepairAllKhotabAuthorCountersAction.php` | modified | D22 per-author sweep with budget, phase 2 group reconciliation | 1C | — | `03a784c96f26648dc9c90f6dac3429a6feb83f14a8e5a9a99c3c717d8294968b` |
| `app/Domain/Admin/Actions/Khotab/RepairKhotabAuthorCountersAction.php` | modified | lock protocol; reusable per-author repair | 1B | — | `0bd95e6233ae727f143df124314fb4456239d590ecbfe50e9cab9595c25d13eb` |
| `app/Domain/Admin/Actions/Khotab/UpdateKhotabItemAction.php` | modified | lock protocol | 1 | — | `c34d379d1ec49fffe9d61afc036227a28ed495ff493e226616019e9d48fbde3b` |
| `app/Domain/Admin/Actions/Khotab/UpdateKhotabSeriesAction.php` | modified | D23 series edit in the lock protocol | 1C | — | `9936b2d421744ef49bdd7d425d75b0e76c406722b3330cc659875596afb5549e` |
| `app/Domain/Admin/Actions/Mirrors/InsertKhotabMirrorAction.php` | modified | single mirror through the shared writer (D9, D21); D36/D37 guards | 1, 4A, D36, D37 | — | `92b690ef0bcab9718b6d86efe1d6a22be0ce96620075e0526f039f60114b827b` |
| `app/Domain/Admin/Actions/Mirrors/MoveKhotabMirrorAction.php` | modified | lock order; D25 missing destination refused | 1, 1C | — | `e0cb52cc4c9971a8a97cba82b5ac8722bdc2782b2d725b636fabf0719ac1c2eb` |
| `app/Domain/Admin/Http/Controllers/KhotabAuthorAdminController.php` | modified | creation messages (D34); family panel data | 4B, D34 | — | `c81768f762b52038eebc5cff4f8e24c16af5d46375da6fbcb9627b9f5c2f67df` |
| `app/Domain/Admin/Http/Controllers/KhotabGroupAdminController.php` | modified | creation messages (D34) | 4B, D34 | — | `347556ccb06bc03c537eafc5f48326c7842c924f158464e5433bc7249874ca76` |
| `app/Domain/Admin/Http/Controllers/KhotabItemAdminController.php` | modified | family panel on edit; bulk-deletion review / confirm endpoints | 5, 6B | requires the family migration first | `99dbd1ee8dc0c0acd9485ade4b4a70a7a85a86bb90a1b572203077b97e4a8d7e` |
| `app/Domain/Admin/Http/Controllers/KhotabMainAdminController.php` | modified | counter-repair run endpoints (start / show / step / D38 recover) | 6C, D38 | — | `dddfcc78b02c8da8f97616d99972fd34a0dca98795e5df4f554b649730057b38` |
| `app/Domain/Admin/Http/Controllers/KhotabMirrorController.php` | modified | family panel and family insertion on the mirror page | 5 | requires the family migration first | `0973350eb1ce16cb6912b94e162af9911681f033caf6625f14042991d6a21909` |
| `app/Domain/Admin/Http/Controllers/KhotabSeriesAdminController.php` | modified | creation messages (D34) | 4B, D34 | — | `9a33d000e34499ae9cb8a1822cfccb61356500adfc63dd2a55418d43665baf72` |
| `app/Domain/Admin/Http/Requests/Khotab/StoreKhotabItemRequest.php` | modified | mirror rows at creation; D37 field rules | 4B, D37 | — | `5725f6e5e925bc4a9e1b4cb251871f3a25cddb777f3b7b8d0a2d8ba3ba6ba930` |
| `app/Domain/Admin/Http/Requests/Mirrors/StoreKhotabMirrorRequest.php` | modified | family form; D36 link / D37 comment rules | 5, D36, D37 | — | `5cf7a39375fee0064e27ada61f31578b4ea92c15335c372d4a5f33b664fa4127` |
| `app/Domain/Content/Http/Controllers/CategoryDownItemsController.php` | modified | GRX export (approved GRX work; unchanged since approval) | GRX | the four Grx files | `7524f09c6414286f2f7f6797c9e4e4af90efaaeddef9df50196bccb53ee162c3` |
| `config/admin_khotab.php` | modified | repair budget, family limits | 1C, 3 | — | `0214316f859569d81c69bd6761ba4c7f0468733f5f4d57137a9b14a7b22b3e30` |
| `app/Domain/Admin/Actions/Khotab/DeleteKhotabFamilyItemsAction.php` | new | explicit family bulk deletion (one transaction, locked revalidation, bulk audit) | 6B | requires the family migration first | `7f2fbceb9fdc5aa63d3b0f9d297fc4a8341b9f3776db6803b5cf1099efbaa00d` |
| `app/Domain/Admin/Actions/Khotab/KhotabBulkDeleteConfirmation.php` | new | D16 one-time server-side confirmation (session payload + atomic cache claim) | 6B | cache store (file) | `ba589c6a60fb98dd65f6b283d5268455970a0f1c2390dcf86d1f96dc4ddac376` |
| `app/Domain/Admin/Actions/Khotab/KhotabBulkDeletionStale.php` | new | stale-review exception and message | 6B | — | `fde987367af3be4a77d9f801472b2f9e9c5cfd953ac5bb59fc4cccf889039600` |
| `app/Domain/Admin/Actions/Khotab/KhotabCreationMirrors.php` | new | mirrors at creation: authorization, D36/D37 storability, duplicates, insert | 4B, D36, D37 | — | `eb98cf887c7d3eccdb912349baef6dba5f1485cc30d895bf6a03cd27be216e81` |
| `app/Domain/Admin/Actions/Khotab/KhotabFamilyDeletionReview.php` | new | bulk-deletion review payload and fingerprints | 6B | requires the family migration first | `c1f9f4b54d66b29d259a25c6a5fc077b1c07fa754a1b46a7f4d317c5f3943cf5` |
| `app/Domain/Admin/Actions/Khotab/KhotabFamilyMemberView.php` | new | family panel member view model | 5, 6B | — | `fc81bbb51b21075aef953bcd934fe7401d72aff5d6c90048e0304f025dca529d` |
| `app/Domain/Admin/Actions/Khotab/KhotabFamilyPanel.php` | new | family discovery and panel (verified members only) | 5 | requires the family migration first | `901d06d27c18d0694bda86d46ae4c0a441688a2fd5cbd06fa6ddac9d32ca3242` |
| `app/Domain/Admin/Actions/Khotab/KhotabFamilyView.php` | new | family panel view model | 5 | — | `33c5f62b767d19064a6adeb9fd20adf0b747d97a0d59c07df3bff6286864f7f2` |
| `app/Domain/Admin/Actions/Khotab/KhotabItemDeletion.php` | new | the single delete's statements, shared by single and bulk deletion | 6B | requires the family migration first | `b72ca3d1671db24d0a2d368620d315eba878fec24a5678665e4044779bdcfeeb` |
| `app/Domain/Admin/Actions/Khotab/KhotabMaterialFamilies.php` | new | family service: open / complete / leave / verified members | 3 | requires the family migration first | `939d96f717008f42bf36a48f279ee00fa319d48678319ba032e1bfb2a6919bda` |
| `app/Domain/Admin/Actions/Khotab/KhotabReArrangeTargets.php` | new | re-arrange target discovery for the lock protocol | 1B | — | `44faf6137b1e8280209a26cbeb0c8fada79ff43e47a81f036fa27a371361af84` |
| `app/Domain/Admin/Actions/Khotab/KhotabRepairSweepRun.php` | new | counter-repair run: sequential steps, one at a time, D38 claim / uncertain / recovery | 6C, D38 | cache store (file) | `e0805f66fa748e797817daecabdd76b6ac339c9316671b8a9c1400e04f61a60b` |
| `app/Domain/Admin/Actions/Mirrors/InsertKhotabFamilyMirrorAction.php` | new | post-creation family mirror insertion; D36/D37 guards | 5, D36, D37 | requires the family migration first | `b1ea4533c024bdd60b9dce20064ea60ca6f5308cd2ac4dded461a587fc4b0adb` |
| `app/Domain/Admin/Actions/Mirrors/KhotabMirrorTargetMissing.php` | new | D21/D25 refusal exception | 1B | — | `28ae1952a39213a818b4e578891d922580c1759392324ed7ae36126cc62442e5` |
| `app/Domain/Admin/Actions/Mirrors/KhotabMirrorWriter.php` | new | shared mirror writer: D31 duplicates, D33 source, D36 link storability | 4A, D31, D33, D36 | — | `f47d8d9785bd5f98db0547e703753f55fb8c63e1376d63ee239385362875b904` |
| `app/Domain/Admin/Http/Requests/Khotab/DestroyKhotabFamilyItemsRequest.php` | new | bulk confirmation input | 6B | — | `03271c794fd568b8ead73c92cd3a4bacb85a99c335c3314de394916e9f98cbc8` |
| `app/Domain/Admin/Http/Requests/Khotab/ReviewKhotabFamilyDeletionRequest.php` | new | bulk review input | 6B | — | `afbc03fd97c0a9b99dd2ad4f07d1b6db7d5c57c5f274d25cc310ef43641e34aa` |
| `app/Domain/Admin/Http/Requests/Mirrors/StorableMirrorLink.php` | new | D36 rule | D36 | — | `691ce2f014db438a729d2940ab51cc4f3fe8f935b91a321108bea2adc0e97d0d` |
| `app/Domain/Admin/Models/KhotabMaterialFamily.php` | new | family model | 2 | requires the family migration first | `e7c72b02afcf2d918d003fdcb166b898a667bce54d863363df845971780eda62` |
| `app/Domain/Admin/Models/KhotabMaterialFamilyMember.php` | new | family member model | 2 | requires the family migration first | `5cec8b5abe38164cd0a4cfa687cac9aa88f40e903c88edc03e19d6a84b5546f8` |
| `app/Domain/Admin/Support/ArabicCount.php` | new | Arabic number agreement in messages | 4B, D34 | — | `de606e6154fa0e2ee3fc837aee17d8492e2f7222febd389ccf491faf5d9a788e` |
| `app/Domain/Admin/Support/KhotabFamilyAccess.php` | new | view / target / delete rights per member (D7, D14) | 5, 6B | — | `915a47d1975fae707545a5787a4b2dc289a5bbe3141a4b9b8d6fd2e627610885` |
| `app/Domain/Admin/Support/KhotabLockProtocol.php` | new | canonical lock order L0–L5, deadlock retries (D17) | 1, 1B, 3 | — | `79e46a4d6f53eaeee9e0b1f89d8f6b7562d0744557dc325c8c54e97471a90101` |
| `app/Domain/Admin/Support/KhotabStorableText.php` | new | D37 storage-compatible text fields (live column charset) | D37 | — | `392f3235e98e6c0ce395476f3e91fbae27bf02ae33905d147d714b217c78723b` |
| `app/Domain/Admin/Support/KhotabTargetsChanged.php` | new | target-set restart signal | 1B | — | `2a907cd6ad2e57eff460ce1e1858bd0933d6074b18686a8eab2be39cff640f0e` |
| `app/Domain/Content/Support/Grx/KhotabGrxDiagnostics.php` | new | GRX diagnostics | GRX | — | `7acfeffa7da8003bf31ccab0655a374d6c236cce118dc78be10d8bb6e1df7c54` |
| `app/Domain/Content/Support/Grx/KhotabGrxExport.php` | new | GRX builder | GRX | — | `70a64a326026f7d3a52ab0fcad27f85c04eeb8e9df5bddfda9e383e4ff2211d0` |
| `app/Domain/Content/Support/Grx/KhotabGrxLink.php` | new | GRX URL line | GRX | — | `0773e83e40bc66829c33b9874323077318f6289ffe3ca1fa4fe356d07907064d` |
| `app/Domain/Content/Support/Grx/KhotabGrxText.php` | new | GRX text representation | GRX | — | `18e07723c73d8262a23281e7c9ca4a55d61f03d22b60bdefa42a8d68081187b3` |
| `database/factories/KhotabMaterialFamilyFactory.php` | new | test factory (not loaded at runtime) | 2 | none (tests) | `3875d27648039f4ba0bc39f39513d21af8b42776f86ecc1d4cea8094868e3551` |
| `database/factories/KhotabMaterialFamilyMemberFactory.php` | new | test factory (not loaded at runtime) | 2 | none (tests) | `b28d6589d775d06c20832fefdd7898e42078f7d1d686111fc68ea7947f2951b1` |

### migration

| Path | Status | Reason | Phase | Deployment dependency | SHA-256 |
|---|---|---|---|---|---|
| `database/migrations/2026_11_28_100000_create_khotab_material_family_tables.php` | new | the two family tables (approved migration) | 2 | run before the code | `0dd3fa07a71cc48c7d6c398b05c2f622bb61b1c5958328e268807434a8838c8a` |

### routes_views

| Path | Status | Reason | Phase | Deployment dependency | SHA-256 |
|---|---|---|---|---|---|
| `resources/views/admin/khotab/authors/item-create.blade.php` | modified | mirror section at creation | 4B | — | `81d2dd5dc1ca261a2f8b6bdedfe793cccac88a53497b66cb13864ec2580f9055` |
| `resources/views/admin/khotab/groups/item-create.blade.php` | modified | mirror section at creation | 4B | — | `1c5c5104eb24c0f8680ec11dc8ce821cb0396b4b108e75c99710db69085aacf9` |
| `resources/views/admin/khotab/items/delete.blade.php` | modified | separate bulk-deletion section | 6B | — | `b309dbabf436f5ee9778c5c8b4ca65a77475b7f39a391ee446195348f7ddb230` |
| `resources/views/admin/khotab/items/edit.blade.php` | modified | family panel on the edit page | 5 | — | `64ce29342a679bb113797bd6b3705ed8e8d11ff58ea9532d36645bc55f103dce` |
| `resources/views/admin/khotab/series/item-create.blade.php` | modified | mirror section at creation | 4B | — | `a3a43cb6870ca9d19caa0ccc9707e75119f76acc9226b0e1eaae22671e694096` |
| `resources/views/admin/mirrors/khotab/show.blade.php` | modified | family panel / selection on the mirror page | 5 | — | `6e4eb56f4bbe859fba28f5e7cf7e935390412bbd09fff69e21b97c2f5ef700cb` |
| `routes/admin.php` | modified | bulk-deletion and repair-run routes (behind the existing permissions) | 6B, 6C | controllers above | `b07430172cc1eb6b26053eb96206d9bc0b9b6b8f7749f74e4ccc6a497464b864` |
| `resources/views/admin/khotab/_creation-mirror-row.blade.php` | new | creation mirror row | 4B | — | `26b546884a2fa11836ed69254e2773ab7fcf69e3fce212769364ca8bfc8b866d` |
| `resources/views/admin/khotab/_creation-mirrors.blade.php` | new | creation mirror section | 4B | — | `8cb7feb1977615355061858c142d7966fe316f0ef8a6a9550eeb7be3a8a9e327` |
| `resources/views/admin/khotab/_family-panel.blade.php` | new | family panel | 5, 6B | — | `d2e0db230f761b6a221706e7680c384371515d56ffc370a861be391a03ee787e` |
| `resources/views/admin/khotab/items/delete-family-review.blade.php` | new | bulk-deletion review page | 6B | — | `54980e148db2cf31a30ebb411360a6a6c9f1bf283d416d822acb89daf5283208` |
| `resources/views/admin/khotab/main/repair-counts.blade.php` | new | repair progress page; D38 recovery control | 6C, D38 | — | `773935123e43e8a554703b0991700246fc8d184b4049ec39d088172c6cc0ddf5` |

### tests (22 files)

- `tests/Feature/Admin/KhotabMainPanelParityTest.php` (modified)
- `tests/Feature/Admin/KhotabMultiAuthorCreationTest.php` (modified)
- `tests/Feature/Content/CategoryDownItemsControllerTest.php` (modified)
- `tests/Support/ContextualAdminHarness.php` (modified)
- `tests/Support/Fixtures/MainSchema.php` (modified)
- `tests/Support/MirrorAdminHarness.php` (modified)
- `tests/Support/ReportingHarness.php` (modified)
- `tests/Feature/Admin/KhotabCreationMirrorsTest.php` (new)
- `tests/Feature/Admin/KhotabFamilyBulkDeletionTest.php` (new)
- `tests/Feature/Admin/KhotabLockProtocolPhase1Test.php` (new)
- `tests/Feature/Admin/KhotabLockProtocolPhase1bTest.php` (new)
- `tests/Feature/Admin/KhotabLockProtocolPhase1cTest.php` (new)
- `tests/Feature/Admin/KhotabMaterialFamilyCorrectionsTest.php` (new)
- `tests/Feature/Admin/KhotabMaterialFamilyLifecycleTest.php` (new)
- `tests/Feature/Admin/KhotabMaterialFamilyModelTest.php` (new)
- `tests/Feature/Admin/KhotabMaterialFamilyPanelTest.php` (new)
- `tests/Feature/Admin/KhotabMaterialFamilySchemaTest.php` (new)
- `tests/Feature/Admin/KhotabMirrorLinkValidationTest.php` (new)
- `tests/Feature/Admin/KhotabRepairSweepRunTest.php` (new)
- `tests/Feature/Admin/KhotabStorableTextValidationTest.php` (new)
- `tests/Feature/Content/KhotabGrxExportTest.php` (new)
- `tests/Support/RepairSweepDriver.php` (new)

### harness (154 files)

- `tests/Concurrency/.gitignore` (new)
- `tests/Concurrency/README.md` (new)
- `tests/Concurrency/RESTORATION.md` (new)
- `tests/Concurrency/RESTORED-SCENARIOS.md` (new)
- `tests/Concurrency/bin/dump-structure.sh` (new)
- `tests/Concurrency/bin/env-down.sh` (new)
- `tests/Concurrency/bin/env-up.sh` (new)
- `tests/Concurrency/bin/snapshot-isolation.sh` (new)
- `tests/Concurrency/browser/README.md` (new)
- `tests/Concurrency/browser/final.mjs` (new)
- `tests/Concurrency/browser/phase4.mjs` (new)
- `tests/Concurrency/browser/phase5.mjs` (new)
- `tests/Concurrency/browser/phase6b.mjs` (new)
- `tests/Concurrency/browser/phase6c.mjs` (new)
- `tests/Concurrency/browser/router.php` (new)
- `tests/Concurrency/browser/seed.php` (new)
- `tests/Concurrency/browser/serve.sh` (new)
- `tests/Concurrency/fixtures/legacy-structure.sql` (new)
- `tests/Concurrency/fixtures/production-form-triggers.sql` (new)
- `tests/Concurrency/http/client.py` (new)
- `tests/Concurrency/http/down.sh` (new)
- `tests/Concurrency/http/front.php` (new)
- `tests/Concurrency/http/scenarios.py` (new)
- `tests/Concurrency/http/up.sh` (new)
- `tests/Concurrency/largerepair/run.py` (new)
- `tests/Concurrency/lib/boot.php` (new)
- `tests/Concurrency/lib/conc.py` (new)
- `tests/Concurrency/lib/env.php` (new)
- `tests/Concurrency/lib/mig.php` (new)
- `tests/Concurrency/lib/restored.py` (new)
- `tests/Concurrency/lib/sql.php` (new)
- `tests/Concurrency/lib/worker.php` (new)
- `tests/Concurrency/perf.py` (new)
- `tests/Concurrency/rehearsal/rehearse.py` (new)
- `tests/Concurrency/results/final/corrections-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/corrections-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/corrections-my57.jsonl` (new)
- `tests/Concurrency/results/final/d37-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/d37-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/d37-my57.jsonl` (new)
- `tests/Concurrency/results/final/d39-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/d39-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/d39-my57.jsonl` (new)
- `tests/Concurrency/results/final/grx-corpus-builder-compare.json` (new)
- `tests/Concurrency/results/final/grx-corpus-http-compare.json` (new)
- `tests/Concurrency/results/final/grx-corpus-http-vs-builder.json` (new)
- `tests/Concurrency/results/final/http-cgi-maria.jsonl` (new)
- `tests/Concurrency/results/final/http-fcgid-maria-lock-lifetime.jsonl` (new)
- `tests/Concurrency/results/final/http-fcgid-maria.jsonl` (new)
- `tests/Concurrency/results/final/http-fcgid-my57.jsonl` (new)
- `tests/Concurrency/results/final/largerepair-maria.json` (new)
- `tests/Concurrency/results/final/largerepair-my57.json` (new)
- `tests/Concurrency/results/final/matrix.md` (new)
- `tests/Concurrency/results/final/phase1-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/phase1-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/phase1-my57.jsonl` (new)
- `tests/Concurrency/results/final/phase1b-large-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/phase1b-large-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/phase1b-large-my57.jsonl` (new)
- `tests/Concurrency/results/final/phase1b-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/phase1b-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/phase1b-my57.jsonl` (new)
- `tests/Concurrency/results/final/phase1c-large-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/phase1c-large-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/phase1c-large-my57.jsonl` (new)
- `tests/Concurrency/results/final/phase1c-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/phase1c-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/phase1c-my57.jsonl` (new)
- `tests/Concurrency/results/final/phase3-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/phase3-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/phase3-my57.jsonl` (new)
- `tests/Concurrency/results/final/phase4-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/phase4-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/phase4-my57.jsonl` (new)
- `tests/Concurrency/results/final/phase5-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/phase5-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/phase5-my57.jsonl` (new)
- `tests/Concurrency/results/final/phase6a-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/phase6a-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/phase6a-my57.jsonl` (new)
- `tests/Concurrency/results/final/phase6b-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/phase6b-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/phase6b-my57.jsonl` (new)
- `tests/Concurrency/results/final/phase6c-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/final/phase6c-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/final/phase6c-my57.jsonl` (new)
- `tests/Concurrency/results/final/rehearsal-maria.jsonl` (new)
- `tests/Concurrency/results/phase4/a-maria-on.jsonl` (new)
- `tests/Concurrency/results/phase4/a-maria.jsonl` (new)
- `tests/Concurrency/results/phase4/a-my57.jsonl` (new)
- `tests/Concurrency/results/phase4/ab-maria-off.jsonl` (new)
- `tests/Concurrency/results/phase4/ab-maria-on.jsonl` (new)
- `tests/Concurrency/results/phase4/ab-my57.jsonl` (new)
- `tests/Concurrency/results/phase4/browser-run.txt` (new)
- `tests/Concurrency/results/phase4/perf-maria.json` (new)
- `tests/Concurrency/results/phase4/perf-my57.json` (new)
- `tests/Concurrency/results/phase5/corrections-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/phase5/corrections-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/phase5/corrections-my57.jsonl` (new)
- `tests/Concurrency/results/phase5/env-up-maria.txt` (new)
- `tests/Concurrency/results/phase5/perf-phase5-maria.json` (new)
- `tests/Concurrency/results/phase5/perf-phase5-my57.json` (new)
- `tests/Concurrency/results/phase5/phase4-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/phase5/phase4-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/phase5/phase4-my57.jsonl` (new)
- `tests/Concurrency/results/phase5/phase5-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/phase5/phase5-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/phase5/phase5-my57.jsonl` (new)
- `tests/Concurrency/results/phase6/final/corrections-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/phase6/final/corrections-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/phase6/final/corrections-my57.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase4-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase4-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase4-my57.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase5-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase5-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase5-my57.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase6a-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase6a-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase6a-my57.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase6b-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase6b-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase6b-my57.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase6c-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase6c-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/phase6/final/phase6c-my57.jsonl` (new)
- `tests/Concurrency/results/phase6/perf-phase6b-maria.json` (new)
- `tests/Concurrency/results/phase6/perf-phase6b-my57.json` (new)
- `tests/Concurrency/results/phase6/perf-phase6c-default-budget.txt` (new)
- `tests/Concurrency/results/phase6/phase6a-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/phase6/phase6a-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/phase6/phase6a-maria.jsonl` (new)
- `tests/Concurrency/results/phase6/phase6a-my57.jsonl` (new)
- `tests/Concurrency/results/phase6/phase6b-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/phase6/phase6b-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/phase6/phase6b-my57.jsonl` (new)
- `tests/Concurrency/results/phase6/phase6c-maria-snapshot-off.jsonl` (new)
- `tests/Concurrency/results/phase6/phase6c-maria-snapshot-on.jsonl` (new)
- `tests/Concurrency/results/phase6/phase6c-my57.jsonl` (new)
- `tests/Concurrency/results/phase6/single-delete-parity-after.json` (new)
- `tests/Concurrency/results/phase6/single-delete-parity-before.json` (new)
- `tests/Concurrency/run.py` (new)
- `tests/Concurrency/scenarios/corrections.py` (new)
- `tests/Concurrency/scenarios/d37.py` (new)
- `tests/Concurrency/scenarios/d39.py` (new)
- `tests/Concurrency/scenarios/phase1.py` (new)
- `tests/Concurrency/scenarios/phase1b.py` (new)
- `tests/Concurrency/scenarios/phase1c.py` (new)
- `tests/Concurrency/scenarios/phase3.py` (new)
- `tests/Concurrency/scenarios/phase4.py` (new)
- `tests/Concurrency/scenarios/phase5.py` (new)
- `tests/Concurrency/scenarios/phase6a.py` (new)
- `tests/Concurrency/scenarios/phase6b.py` (new)
- `tests/Concurrency/scenarios/phase6c.py` (new)

### browser_assets (102 files)

- `docs/reports/khotab-material-family-final-browser/bulk-deletion/browser-results.json` (new)
- `docs/reports/khotab-material-family-final-browser/counter-repair/browser-results.json` (new)
- `docs/reports/khotab-material-family-final-browser/counter-repair/measurements.json` (new)
- `docs/reports/khotab-material-family-final-browser/natural/browser-results.json` (new)
- `docs/reports/khotab-material-family-final-browser/phase4-creation/browser-results.json` (new)
- `docs/reports/khotab-material-family-final-browser/phase5-family/browser-results.json` (new)
- `docs/reports/khotab-material-family-phase4-browser/browser-results.json` (new)
- `docs/reports/khotab-material-family-phase5-browser/browser-results.json` (new)
- `docs/reports/khotab-material-family-phase6-browser/bulk-deletion/browser-results.json` (new)
- `docs/reports/khotab-material-family-phase6-browser/counter-repair/browser-results.json` (new)
- `docs/reports/khotab-material-family-phase6-browser/counter-repair/measurements.json` (new)
- plus 91 PNG screenshots

### docs (7 files)

- `docs/reports/grx-adr-02-character-normalization-review.md` (new)
- `docs/reports/grx-download-link-data-quality.md` (new)
- `docs/reports/grx-export-encoding-investigation.md` (new)
- `docs/reports/grx-export-solution-design.md` (new)
- `docs/reports/khotab-material-family-design.md` (new)
- `docs/reports/khotab-material-family-final-verification.md` (new)
- `docs/reports/khotab-material-family-production-readonly-checks.md` (new)

### other (3 files)

- `tools/grx-corpus/README.md` (new)
- `tools/grx-corpus/compare.py` (new)
- `tools/grx-corpus/corpus.php` (new)


**Must not enter a deployment package:** `tests/` (including `tests/Concurrency/var/`, git-ignored, which holds generated disposable-database passwords, the lab's `.env` copy and scratch SQLite copies — removed at teardown), `tools/`, `docs/`, `database/factories/` (test-only), any `.env*`, `storage/` contents, browser profiles (none remain in the tree). Verified: no credential, profile, disposable configuration or generated data is tracked or untracked outside `tests/Concurrency/var/` (git-ignored).

## 17. Persistent evidence

| What | Where |
|---|---|
| Restored scenario definitions | `tests/Concurrency/RESTORED-SCENARIOS.md`, `scenarios/phase1*.py`, `phase3.py` |
| All suites, harness, fixtures | `tests/Concurrency/` (README) |
| Raw results (final) | `tests/Concurrency/results/final/` |
| HTTP lab and scenarios | `tests/Concurrency/http/` |
| Migration / rollback rehearsal | `tests/Concurrency/rehearsal/`, `results/final/rehearsal-maria.jsonl` |
| Large-data repair | `tests/Concurrency/largerepair/`, `results/final/largerepair-maria.json` |
| GRX corpus | `tools/grx-corpus/`, `results/final/grx-corpus-*.json` |
| Browser scripts, screenshots, results | `tests/Concurrency/browser/`, `docs/reports/khotab-material-family-final-browser/` |
| Production read-only checks | `docs/reports/khotab-material-family-production-readonly-checks.md` |
| Design record | `docs/reports/khotab-material-family-design.md` v11, §0.2 and §27 |

## 18. Production read-only verification

The exact commands and SQL are in **`khotab-material-family-production-readonly-checks.md`**: application and infrastructure (PHP version and handler, limits, Laravel version, resolved cache / session stores and paths, ownership, shared storage, number of web servers, timeouts, disk, backup), database (version, isolation, snapshot isolation, lock settings, engines, indexes incl. `group_id` / `ser_id`, EXPLAIN plans, D36/D37 column charsets, NULL / missing authors, category FK and triggers with definers, family table name conflicts, migration status, privileges), external writers (confirmed / unknown, with an evidence query), audit consumers, and a release-gate table separating local from production evidence.

## 19. Remaining risks and release gates

| Item | Class |
|---|---|
| Verified backup before the migration (checklist 1.10) | PRODUCTION VERIFICATION REQUIRED |
| Category cascade / delete trigger present (2.7) — the review-page statement depends on it | PRODUCTION VERIFICATION REQUIRED (release gate) |
| Cache store, path, ownership, local filesystem, single web server (1.4–1.7) — D38's claims are per host | PRODUCTION VERIFICATION REQUIRED (release gate) |
| PHP handler and limits, web / proxy timeouts, `innodb_lock_wait_timeout` (1.1, 1.2, 1.8, 2.1) | PRODUCTION VERIFICATION REQUIRED |
| Isolation, snapshot isolation, engines, indexes and plans, column charsets, privileges, name conflicts (2.1–2.5, 2.9, 2.10) | PRODUCTION VERIFICATION REQUIRED |
| External writers (OLD AdminCP, Gen 2, scripts, direct SQL) outside the lock protocol (§3 of the checklist) | PRODUCTION VERIFICATION REQUIRED; ACCEPTED LIMITATION by design |
| Audit consumers of the new keys / actions (§4 of the checklist) | PRODUCTION VERIFICATION REQUIRED |
| Atomic code switch after the migration; route / config cache rebuilt only if used | PRODUCTION VERIFICATION REQUIRED (release procedure) |
| Repair duration on production data (index-dependent; ~5–8 min locally) | ACCEPTED LIMITATION (approved, §20.8) |
| A dead repair step answers "busy" for its lock lifetime (≈ 5 min), then stops as uncertain | ACCEPTED LIMITATION (D38) |
| Laravel file-lock release window; `flock` per host | ACCEPTED LIMITATION (harmless under the claim; topology gate above) |
| Same-second id reuse (D28) | ACCEPTED LIMITATION |
| Admin logout does not invalidate the session | DEFERRED OUT OF SCOPE |
| Installer test failure (environmental) | ACCEPTED LIMITATION |
| GetRight compatibility; malformed historical links; OLD AdminCP parity audit | DEFERRED OUT OF SCOPE (earlier owner decisions) |
| Local defects | none — **no BLOCKER** |

## 20. Untouched

- `olddb`: only read (structure, the corpus, the repair dump); 292,592 materials, max id 298,784 at the end, as before. Content checksum `BIT_XOR(CRC32(CONCAT_WS(',', id, time, author)))` = **1132539436**, 426,052 mirrors — identical to every earlier phase.
- GRX runtime files: identical to the approved checksums (§10). Anasheed: no file changed. Production: not accessed.
- No historical material or mirror modified, no family backfilled, no orphan membership cleaned up; no schema / index / charset / collation change outside the disposable databases.
- `database/database.sqlite` untouched (copies only). Disposable environments, the lab, scratch trees with `.env` copies and browser profiles removed at the end.

## Readiness conclusions

| Question | Conclusion |
|---|---|
| Local implementation completeness | **Complete.** All approved features and D1–D39 implemented; only D37 and the D38 correction were added in the freeze. |
| Local verification completeness | **Complete.** Every required suite, the restored matrices, real HTTP, browser, large data, GRX, migration and rollback rehearsal, security review — all passed locally. |
| Readiness for owner-side production pre-checks | **Ready.** The read-only checklist is prepared. |
| Readiness for release-package preparation | **Not yet** — it depends on the production evidence of §19 (backup, category mechanism, cache topology, privileges, name conflicts) and the owner's decision to proceed. |
| Readiness for production deployment | **Not approved.** Local success is not deployment approval; the release gates and the owner's review come first. |

## Addendum (2026-12-01): production deployment

The candidate verified in this report was packaged on 2026-11-30 (kit `release-2026-11-30-khotab-family-grx`, 69 files byte-identical to §16) and **deployed to production by the owner on 2026-12-01**. The readiness conclusions above are kept as written on 2026-11-29.

- **Production deployment status:**
  - deployed;
  - non-destructive smoke tests passed;
  - production write tests deferred (owner decision: no artificial production data).
- **What stays local-only:** the write paths verified in this report (family creation, mirrors, deletion, repair sweep) remain verified **locally** only, until their first legitimate production use is checked.
- **Records:**
  - `docs/production/releases/2026-11-30-khotab-family-grx.md` (deployment facts, deviations, monitoring);
  - `docs/production/known-issues.md` (PW1–PW8, LOCAL-01/02, M1–M3).

