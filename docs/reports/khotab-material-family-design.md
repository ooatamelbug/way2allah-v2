# Khotab — Material Family: Multi-Author Creation with Mirrors, Multi-Material Mirror Addition, Explicit Multi-Material Deletion — Technical Design

**Version 11 — 2026-11-29** · **Baseline:** `main` at `8fc84f8` (Multi-Author creation deployed 2026-11-26) · **Status:** decisions D1–D39 approved (D28 closed); **feature freeze — final verification complete (§27)**; **Phases 1–5 and the D31–D35 corrections accepted by the owner; Phase 6A (D36, safe mirror link validation), Phase 6B (explicit family bulk deletion) and Phase 6C (all-authors counter-repair run) implemented locally and verified (§26)**; final verification (restoration of the lost concurrency matrices, release checks) not started. No new migration since Phase 2; no legacy schema, data or production change. Nothing staged, committed or deployed. The completed GRX work (uncommitted, local) is untouched and outside this design.
**History:** v1 (2026-11-28): first design. v2 (2026-11-28): owner decisions D1–D12 applied; explicit multi-material deletion added; a global lock protocol; side-effect analysis; adversarial review; updated phases, tests and rollback. v3 (2026-11-28): D13–D19 approved; `material_time` stability reviewed (§3.3); the concurrency test list extended; legacy writers made a release item; Phase 1 implementation record (§18). v4 (2026-11-28): D20 and D21 approved; Phase 1B implementation record (§19). v5 (2026-11-28): D22–D25 approved; Phase 1C implementation record (§20). v6 (2026-11-28): Phase 1C accepted; the counter-repair UX made a mandatory pre-release task (§16.2, §20.12); Phase 2 implementation record (§21). v7 (2026-11-28): Phase 2 accepted; D26–D30 approved; Phase 3 implementation record (§22). v8 (2026-11-29): Phase 3 accepted; two release-checklist items (§16.2); Phase 4A and 4B implementation record (§23). v9 (2026-11-29): Phase 4 accepted with corrective decisions D31–D35 (§0.2); corrective implementation record (§24); Phase 5 implementation record (§25); release items added (§16.2). v10 (2026-11-29): Phase 5 accepted (§25.16); D36 approved; Phase 6A, 6B and 6C implementation record (§26); release items updated (§16.2). v11 (2026-11-29): Phase 6 accepted; feature freeze; D37–D39 approved and implemented / verified; D28 closed; the production foreign-key evidence corrected (§1.4); final verification record (§27) and report (`khotab-material-family-final-verification.md`).
**Legend:** **[C]** confirmed in code, the local schema or recorded production evidence · **[P]** production, to verify before release · **[D]** open decision (§16).

---

## 0. Scope and owner decisions

### 0.1 Features (approved)

1. **Multi-Author creation with mirrors.** An optional, repeatable mirror section on the author, group and series creation forms. Every submitted mirror is written to the primary and to each additional author's material. Items, mirrors, family and audit are atomic on `main`.
2. **Material Family.** A persistent relationship between materials created together by Multi-Author creation, held in dedicated tables and readable from every member. Each member stays independent.
3. **Multi-material mirror addition.** The mirror page shows the family. The admin explicitly selects additional targets: the default is the current material only, with a select-all option. The operation is all-or-nothing.
4. **Explicit multi-material deletion.** Deleting the current material only stays the default and stays unchanged. Deleting selected members, or the whole family, needs an explicit selection plus a second confirmation. All-or-nothing.

### 0.2 Approved decisions (2026-11-28)

| # | Decision |
|---|---|
| D1 | A deleted material loses its membership. Other members are **never** deleted automatically. |
| D2 | A family with one remaining member is kept. An **empty** family (no member rows) is removed. |
| D3 | Mirror counts shown are **actual** counts, from one aggregated query, not the stored `mirror` counter. |
| D4 | The creation-form mirror section is hidden from admins without `khotab.addmirror`. Authorization is enforced server-side. |
| D5 | At most **10 mirrors per creation submission** (not a lifetime limit). |
| D6 | Mirrors identical to the main download link: existing behaviour (no new rule). |
| D7 | Materials the admin **cannot view** are hidden. Materials the admin can view but **not act on** are shown disabled. |
| D8 | Hidden materials may be targets when authorized. They are clearly marked, and their hidden status is preserved. |
| D9 | The existing single-mirror concurrency gap is **fixed** with the common lock protocol (§8). |
| D10 | The existing pair of audit rows is written for **every** inserted mirror. |
| D11 | The family panel appears on the **mirror page** and on the **material edit page**. |
| D12 | Every mirror has its own audio/video choice, with the existing validation. |
| D13 | **No automatic cleanup** of orphaned family memberships. Invalid memberships are ignored safely during reads and operations. |
| D14 | «Can view» = the existing audio/video section access permissions, including any material-level or author-level restriction the authorizer applies. |
| D15 | Selected-member bulk deletion deletes the current material **only if explicitly selected**. |
| D16 | A confirmation checkbox plus typing the exact number of materials. The confirmation is single-use, expires after 10 minutes, and is bound to the admin, the session, the operation and the reviewed targets. |
| D17 | At most **three transaction attempts** on a deadlock. The complete transaction is retried, without duplicating audit rows or side effects. |
| D18 | Material deletion keeps its existing behaviour: no added deletion of mirrors, comments, files or remote resources. Existing orphan-data concerns are documented separately as deferred work (§16.3). |
| D19 | The lock-order changes to existing actions are approved, subject to functional parity, regression tests and concurrency verification (done for Phase 1, §18). |
| D20 | **Complete the locking protocol** for group deletion, series detachment, both re-arrange actions and author-counter repair. Consistent order; existing business rules, permissions, messages, counters and audit kept; no stale target selection, phantoms handled, no unnecessary table-wide locks; no schema or index change; an operation that cannot follow the protocol is reported, not re-designed (§19). |
| D21 | **No new orphan mirrors.** The target material is locked and revalidated inside the transaction; a missing material rejects the insertion with a localized admin error and writes nothing. A reassigned material uses its current author for duplicate detection and authorization. Future bulk insertion fails atomically on a missing target. Cleaning existing orphans, and deleting mirrors with a material, remain **not** approved (D18 unchanged). |
| D22 | **All-authors counter repair per author.** `RepairAllKhotabAuthorCountersAction` reuses the verified per-author repair, one transaction per author. Counter rules, permissions and meaningful audit kept; successful / failed / unprocessed authors reported accurately; safe retries and idempotency; complete success never reported while an author failed or was not processed; the change from global to per-author atomicity documented; a blocker in the execution environment is reported rather than solved with new infrastructure (§20). |
| D23 | **Series edit in the protocol.** `UpdateKhotabSeriesAction` locks the affected materials, the series and the relevant groups consistently, keeping the container-membership invariant, with existing business rules, permissions, counters and audit, and no unnecessary broad locking (§20). |
| D24 | **Missing / NULL authors: existing behaviour preserved.** No data correction, no automatic assignment, no new restriction, no deletion; duplicate-detection and concurrency limitations documented; production verification kept as a release item (§19.9 item 3, §20.8). |
| D25 | **No mirror moved onto a missing material.** The destination is revalidated under its lock; a missing destination is refused with a localized message, the mirror keeps its original material, no counter changes, no success audit row. Anasheed is explicitly deferred (§20). |
| D26 | **Migration rollback safety.** Code-only rollback is the default production rollback and keeps the family tables and their data. Removing the schema requires explicit owner authorization and a maintenance window with every relevant writer stopped; removing populated tables additionally requires separate approval and a verified backup. No `LOCK TABLES` in the normal application workflow. |
| D27 | **Domain boundaries.** No Material Family relationship on `KhotabItem`; family functionality stays in the Admin domain; operational decisions use the verified membership APIs (`forMaterial()`, `verifiedMembers()`), never the raw relations. |
| D28 | **Material identity.** The `khotab_id` + `material_time` mechanism is kept and its limitations documented; no legacy schema change, no UUIDs, no change to legacy id generation, no automatic removal of invalid historical memberships. A new material receiving an id already referenced by an invalid membership fails safely and atomically — the old membership is never deleted and the new material never attached — until a resolution is approved. **Closed (owner, 2026-11-29):** the fail-safe behaviour is accepted — reject, roll back everything, keep the stale membership, never attach a new material to an old family, never delete or repair automatically, explicit retry allowed; the `material_id + material_time` limitation (same-second id reuse) stays documented; no further identity infrastructure (§27.5). |
| D29 | **Primary material deletion.** The family stays functional after its original primary is deleted: `primary_khotab_id` is kept as creation history, no member is promoted, the family is discovered from any valid surviving member, a reused primary id is never proof of identity, singleton families are kept, and the family is removed when its last membership is legitimately removed, subject to D13. |
| D30 | **Shared Mirror Writer scheduling.** The extraction happens immediately before the first mirror-integration phase that needs it, with its own behaviour-parity verification. It is not part of Phase 3. |
| D31 | **Database-consistent duplicate detection.** Within-submission mirror duplicates are decided by the database under the mirror `link` column's own charset and collation — the same comparison as with existing mirrors; no PHP approximation, no URL canonicalization, no new rule, no schema / index / collation change; D6 kept; conflicts reported on their rows (§24.1). |
| D32 | **Authorization under concurrent changes.** Group and series creation re-authorize every creation permission on the LOCKED container's section inside the transaction; stale container data and submitted section ids are never trusted; canonical lock order kept (§24.2). |
| D33 | **Mirror audit source.** `source: single` (ordinary single insert), `creation` (material creation), `family_bulk` (explicit post-creation family insertion), on both audit rows of every mirror; an approved behaviour change (§24.3). |
| D34 | **Creation success messages.** Unchanged without mirrors; with mirrors, a localized summary of the committed result — materials, mirrors per material, total — with Arabic number agreement; never before the commit (§24.4). |
| D35 | **Persistent concurrency harness** in `tests/Concurrency/`: fail-closed disposable environments, no credentials, no writes to `olddb`, cleanup of harness resources only; lost Phase 1C / Phase 3 scenarios listed for restoration before release (§24.5). |
| D36 | **Safe mirror link validation.** A mirror link the `link` column cannot store (characters outside the Basic Multilingual Plane — the `utf8`/`utf8mb3` column vs the `utf8mb4` connection — and invalid UTF-8) is refused with «تحتوي الوصلة على أحرف لا يدعمها نظام التخزين الحالي. يرجى استخدام رابط مُرمّز بشكل صحيح.» on all three insertion paths, instead of a 500; never converted, truncated or percent-encoded; no schema, charset, collation or connection change; D31 kept (§26.1). |
| D37 | **Storage-compatible input validation** (owner, 2026-11-29, feature freeze). The D36 protection extended to every stored text field of the creation and mirror insertion workflows where a storage incompatibility is confirmed: the material link, title, description, `MoreInfo` (`notes`), meta keywords and meta description, and the mirror comment (all `utf8`/`utf8mb3` columns; each was a 500 on both engines). Decided from the live column charset; field-specific Arabic messages; values preserved; nothing truncated, normalized, encoded or removed; no schema or connection change (§27.2). |
| D38 | **Cache locking and execution safety** (owner, 2026-11-29). Existing file-cache infrastructure only. Verified with real processes and real HTTP; at most one automatic execution per repair step (atomic claim), an interrupted step whose outcome is unknown stops the run as *uncertain* and needs an explicit recovery; never an automatic restart; no exactly-once claim (§27.3). |
| D39 | **Category cascade and deletion consequences** (owner, 2026-11-29). The review page's category statement verified locally (FK cascade and delete trigger, each sufficient alone; rollback restores the rows); production evidence is a release gate (§27.4). |

### 0.3 Invariants (non-negotiable)

- **I-1** No automatic synchronisation or cascade between members, of any kind.
- **I-2** Editing or deleting a material, or a mirror, changes no other member and no other member's mirrors. The only exception is the empty-family cleanup of D2, which touches family rows, never materials or mirrors.
- **I-3** Every bulk operation acts only on targets the admin explicitly selected and confirmed, revalidated inside the transaction. The scope is never silently expanded or reduced.
- **I-4** All database effects of one operation commit or roll back together.
- **I-5** Historical data is out of scope: no backfill, no audit reconstruction, no matching by title or URL, and the migration changes no existing material or mirror. A material without a family behaves exactly as today.

---

## 1. Confirmed current state

### 1.1 Mirrors **[C]**

- **Table.** `nuke_islamic_mirror` (InnoDB, `utf8_unicode_ci`): `khid int NULL` → `nuke_islamic_khotab.id` (`bigint unsigned`), `idx_mirror_khid(khid)`, no foreign key, `link TEXT` with no index. Defaults: `down = 2`, `trial = 0`, `backup = 0`, `hidden = 0`. 426,052 rows locally.
- **Model.** `KhotabItem::mirrors()` = `hasMany(Mirror::class, 'khid')` (`app/Domain/Content/Models/KhotabItem.php:147-150`).
- **Insert: `InsertKhotabMirrorAction`**:
  - `authorize('khotab.addmirror', $item)` (`:38`), then a `main` transaction without retry (`:40`);
  - the duplicate guard is the **first statement**: a non-locking consistent read, no lock (`:43`, `:100-114`). Scope: any mirror of any material whose `author` = `(int) $item->author`;
  - writes `khid, link, comment, linksize, vedio, backupme, time` (`:47-56`);
  - `mirror + 1` and `lastmirror = time` (`:58`, `MirrorParentCounter.php:33-42`);
  - two audit rows, mirror/item (`:64-75`).
  - **Race:** two concurrent identical submissions can both pass the guard (D9).
- **Validation (`StoreKhotabMirrorRequest`):** `link` required, max 2048; `comment` max 255; `linksize_mb` 0–1048576; `vedio` `in:0,1`; `backupme` boolean.
- **Routes** (`routes/admin.php:221-238`), all behind `admin.khotab-media`:
  - show (`addmirror|editmirror|delmirror`);
  - store (`addmirror`);
  - edit/update, pick/move (`editmirror`);
  - delete (`delmirror`).
- **Page.** `KhotabMirrorController::show()` lists mirrors by `id` (`:76`), with `can*` flags via `AdminRecordAuthorizer` (`:65-88`). Add form: `show.blade.php:85-98`, whose `vedio` radio defaults to the item's section.
- **Update and delete lock the mirror row** (`UpdateKhotabMirrorAction.php:60`, `DeleteKhotabMirrorAction.php:41`). Move locks the mirror (`MoveKhotabMirrorAction.php:60`) and then updates two parent counters.

### 1.2 Multi-Author creation **[C]**

- **Flows.** Author: `InsertKhotabAuthorItemAction.php:70-144`. Group: `InsertKhotabItemAction.php:91-167`. Series: `InsertKhotabSeriesItemAction.php:85-174`.
- **Shared protocol** (`KhotabAdditionalAuthorCopies.php:25-30`, `:76-84`, `:106-115`): `main` transaction with retry ×3, never nested → lock group/series → lock authors ascending (one locking read) → duplicate check as the first consistent read → writes.
- **Statement order in the series flow:**
  1. lock series (`:87`);
  2. authors (`:91`);
  3. author counter (`:122`);
  4. insert (`:146`);
  5. series count (`:149`);
  6. **group count after the authors** (`:152`);
  7. locations author → series → group (`:157-159`).
- **Group flow:** lock group (`:93`), authors (`:97`), counter, insert, group count (`:149`), locations author → group.
- **No mirror input exists:** neither the forms nor `StoreKhotabItemRequest::rules()` (`:25-48`) have one. Copies get `mirror = 0`, asserted by `tests/Feature/Admin/KhotabMultiAuthorCreationTest.php:160-168`.

### 1.3 Material delete, edit and move **[C]**

- **Delete: `DeleteKhotabItemAction`** (`:35-81`), one transaction, **no retry**:
  1. lock the item;
  2. delete the row;
  3. **group** `count-1`, then **series** `count-1`;
  4. author `vedio|audio - 1` (no floor);
  5. location recounts series → group → author;
  6. audit `del_item`.

  **Not touched (OLD rule, reproduced):** mirrors (left as orphans), comments, uploaded files, archive images, `nuke_islamic_advanced` rows, and the author `pdf`/`docx` counters. There are no filesystem operations.

  Two-step UI: `GET /admin/khotab/items/{item}/delete` (confirmation page, `KhotabItemAdminController::confirmDestroy`) → `DELETE /admin/khotab/items/{item}` (`routes/admin.php:589-590`), then a redirect to the series, group or author page.
- **Move: `MoveKhotabItemAction`** (`:45-100`):
  1. lock the item;
  2. non-locking existence checks;
  3. counts: old group, new group, **old series, new series** — groups before series;
  4. the item update;
  5. when the author changes: locations new/old author, then **new author +1, old author −1**, in data order and not ascending;
  6. locations group/series.
- **Edit: `UpdateKhotabItemAction`.** Locks the item (`:60`). It never changes `author`. On a location change it recounts the author, series and group location rows **without locking their owner rows** (`:99-101`).
- **Item-level images and files are per item id:** `media/khotab_gifs/{id/1000}/{id}.gif`, `media/khotab_frames/…/{id}.jpg` (`KhotabArchiveImages.php:11-12`), and banner/pdf/docx via `MediaPathResolver::path(folder, id, ext)` (`KhotabItemFiles.php:56-65`). Multi-author copies receive **physical copies** (`copyFromItem()`, `@copy`, `KhotabArchiveImages.php:50-67`). No file is shared between members.

### 1.4 Database facts

- **Audit is on `main`.** `AdminAuditEntry::$connection = 'main'` (`AdminAuditEntry.php:35`); the migration `CONNECTION = 'main'`; `record()` is a plain insert in the caller's transaction. Only the optional, default-off `nuke_islamic_logs` write uses a savepoint. **Audit is therefore atomic with every mutation.** v1's premise of a separate connection was wrong.
- **Production database:** MariaDB **10.11.19**, `REPEATABLE-READ` (global, session and the Laravel `main` connection). InnoDB on the Khotab tables, six triggers. Recorded at the 2026-11-26 deployment (`khotab-multi-author-material-investigation.md` line 651) **[C]**.
- **Production category cleanup:** the owner's production check of 2026-11-25 (`khotab-multi-author-material-investigation.md` §B1) confirmed exactly six triggers, including `trg_khotab_after_delete` (`DELETE FROM khotab_category_index WHERE khotab_id = OLD.id`), with NULL-safe update triggers **[C]**. `fk_khotab_category … ON DELETE CASCADE` exists locally but appears only in the *expected* list of that check, never in the owner's output — **[P]** (corrected in v11; earlier versions marked it [C]). Either mechanism removes a deleted material's category rows (verified, §27.4). This project adds no new foreign keys on `main`.
- **Local server:** MySQL 5.7.44 (the disposable concurrency runs used a MariaDB 10.11.19 container, report line 789).
- **Retry on concurrency errors:** Laravel's `ConcurrencyErrorDetector` covers deadlock, lock-wait timeout and **"Record has changed since last read in table"** (MariaDB's snapshot-isolation error) **[C]** (`vendor/laravel/framework/src/Illuminate/Database/ConcurrencyErrorDetector.php:20-36`). It only acts where `transaction($cb, $attempts > 1)` is used.
- **Indexes:**
  - `idx_khotab_author_listing(author, vedio, ser_id, group_id)`;
  - the duplicate query runs `ref` on it, then on `idx_mirror_khid` (EXPLAIN);
  - the largest author has 33,093 materials locally.
- **Content caches:** `ContentListingService` and `ContentSidebarWidget` use `Cache::remember` **[C]**. After any delete, public listings can be stale until their TTL. This already happens today and is unchanged.

---

## 2. Architecture

| Component | Kind | Purpose |
|---|---|---|
| `KhotabLockProtocol` | new support class | Takes every lock in the canonical order (§8). One place, testable. |
| `KhotabMirrorWriter` | new, extracted from `InsertKhotabMirrorAction` | The duplicate check (multi-target, all conflicts collected) and the mirror insert (columns, counter, two audit rows). |
| `KhotabMaterialFamilies` | new | Create, read (with viewability), leave and empty-cleanup. |
| `KhotabItemDeletion` | new, extracted from `DeleteKhotabItemAction` | The per-item delete body (statements unchanged), run inside a caller's transaction. |
| `InsertKhotabFamilyMirrorAction` | new | Multi-target mirror addition. |
| `DeleteKhotabFamilyItemsAction` | new | Explicit multi-material deletion. |
| Existing actions | modified (no change in results) | Creation flows (mirrors + family), `InsertKhotabMirrorAction` (D9 locking), `DeleteKhotabItemAction` (membership cleanup + lock order), `MoveKhotabItemAction`, `UpdateKhotabItemAction`, `MoveKhotabMirrorAction` (lock order, §8.3). |

---

## 3. Material Family — schema and integrity

### 3.1 Tables (new, on `main`; legacy tables unchanged)

```
khotab_material_families
  id                    bigint unsigned  PK auto-increment
  primary_khotab_id     bigint unsigned  NOT NULL   -- informational: the material created first
  created_by_admin_id   int unsigned     NOT NULL   -- nuke_authors.id (as admin_audit_log.actor_admin_id)
  created_at            int unsigned     NOT NULL
  KEY idx_kmf_primary (primary_khotab_id)

khotab_material_family_members
  id                    bigint unsigned  PK auto-increment
  family_id             bigint unsigned  NOT NULL
  khotab_id             bigint unsigned  NOT NULL
  position              tinyint unsigned NOT NULL   -- 0 = primary, 1..n = copies, ascending author id (creation order)
  material_time         int unsigned     NOT NULL   -- nuke_islamic_khotab.time at creation (identity guard, §3.3)
  author_id_at_creation int unsigned     NOT NULL   -- history only; display always uses the current author
  created_at            int unsigned     NOT NULL
  UNIQUE KEY uq_kmfm_khotab (khotab_id)             -- unique membership
  UNIQUE KEY uq_kmfm_family_position (family_id, position)
```

- InnoDB, `utf8mb4_unicode_ci`, as `admin_audit_log`.
- **No foreign keys** (project rule). Integrity comes from §3.2–3.4.
- `uq_kmfm_family_position` also serves `WHERE family_id = ?` (leftmost prefix).

### 3.2 Integrity rules

| Requirement | Mechanism |
|---|---|
| Unique membership | `UNIQUE(khotab_id)`. Families are only created at a material's creation, so a material can never join a second family. |
| No incomplete family | Family and members are inserted in the **same transaction** as the materials, only when there is ≥ 1 copy (≥ 2 members). Any failure rolls all of it back. Test invariant: every family has `position 0..n` contiguous at creation. |
| Externally deleted materials | Readers inner-join members to `nuke_islamic_khotab` **and** require `k.time = m.material_time`. A missing or replaced material is not a member for display, targets or bulk deletion. |
| No cross-family operation | Every target is proven to be a member of the **route material's** family inside the transaction, under the family-row lock (§8.1 rule 6). Ids from the form are only a request. |
| Membership changes are serialized | Every writer of a family's members takes that family's row lock (`khotab_material_families.id`, PK point lock) first: creation holds it implicitly by inserting the new row, while delete and cleanup lock it. So while an operation holds the family-row lock, the member set cannot change. |
| Empty family removal (D2) | After membership removal, inside the same transaction and under the family-row lock: if no member row remains, delete the family row. |
| One remaining member (D2) | The family is kept. The panel shows the single member and offers no bulk target. |

### 3.3 Why `material_time` (adversarial finding)

`AUTO_INCREMENT` ids are never reused on MariaDB ≥ 10.2.4, whose counter is persistent. But MySQL 5.7, the local server, can reuse the highest ids after a restart. A member row left behind by a deletion **outside Laravel**, through OLD or direct SQL **[P: whether any external writer remains]**, could then point at an unrelated new material with the same id.

- **The guard:** `material_time` (the `time` value written at creation, the same for primary and copies) must equal `nuke_islamic_khotab.time`. That makes such a row inert.
- **Cost:** one integer column, no index.

**Stability review (v3) [C].** `nuke_islamic_khotab.time` is written only at insert:
- Laravel sets it only in the creation actions (`InsertKhotabAuthorItemAction.php:112`, `InsertKhotabItemAction.php:134`, `InsertKhotabSeriesItemAction.php:134`).
- No Laravel action changes it afterwards: edit (`UpdateKhotabItemAction` column list), move (`MoveKhotabItemAction.php:81`: author, ser_id, group_id only), delete, detach, re-arrange, files, cover, mirror operations, or counter repairs.
- In the local OLD (`old-project/modules/Khotab`) and Gen 2 (`7amlat/admincp/khotab`, `admincp/backup`, `khotab/`) sources, no `UPDATE … nuke_islamic_khotab … time =` exists.

**Limitations: not a definitive identity guarantee.**
- (a) Direct SQL or an unknown external writer could change `time` **[P]**.
- (b) It has a resolution of one second. The primary and its copies share the same value, and two materials created in the same second could collide if an id were also reused.
- (c) Production legacy code was not inspected (no production access).

It is therefore a **defence-in-depth check combined with the id**, used only to *ignore* a membership (D13), never to grant one. A membership that fails it is treated as invalid and skipped. Nothing is repaired or deleted.

### 3.4 Lifecycle

| Event | Family effect |
|---|---|
| Multi-author creation | Insert the family + members (positions; `material_time` = the item `time`). |
| Single-author creation | None. |
| Laravel single delete | Remove that material's member row; if the family is empty, remove it (D1, D2). |
| Laravel bulk delete | Remove the member rows of the deleted targets **only**; if the family is empty, remove it. |
| External delete | None. The row becomes inert (§3.3). Whether a later Laravel cleanup may purge such stale rows is **[D13]**. |
| Author reassignment (`MoveKhotabItemAction`) | None. The member stays, and the display uses the current author. |
| Edit material; edit, move or delete mirror | None. |

### 3.5 Reading a family (all indexed, ≤ 11 members)

1. `SELECT family_id FROM khotab_material_family_members WHERE khotab_id = ?` (unique key). No row means no family; stop here. This is the historical-material path.
2. Members with their materials: join on `k.id = m.khotab_id AND k.time = m.material_time`, `ORDER BY m.position`, selecting `k.id, title, author, vedio, hidden, ser_id, group_id`.
3. Current authors: `nuke_islamic_authors WHERE id IN (…)`.
4. Actual mirror counts (D3): `SELECT khid, COUNT(*) FROM nuke_islamic_mirror WHERE khid IN (…) GROUP BY khid` (`idx_mirror_khid`).
5. Per member: **viewable** (D7, [D14]) and **actionable**, through `AdminRecordAuthorizer::allows($admin, ability, $member)`, which applies the section scope.

---

## 4. Feature 1 — creation with mirrors

### 4.1 Form

- **Placement:** one shared partial, `admin/khotab/_creation-mirrors.blade.php`, in `authors|groups|series/item-create.blade.php`.
- **Visibility (D4):** rendered only when `allows($admin, 'khotab.addmirror', new KhotabMediaTarget($vedio))` passes.
- **Rows:** each row has `comment`, `link`, `linksize_mb`, `vedio` (radio, defaulting to the section; D12) and `backupme`.
- **Controls:** «إضافة وصلة بديلة» and «حذف». The add control is disabled at 10 rows (D5). Rows keep their order.
- **Without JavaScript:** one empty row is rendered, and empty rows are ignored.
- **After a failure:** `old('mirrors')` restores every row, and errors are shown per row.

### 4.2 Validation

The rules are shared with `StoreKhotabMirrorRequest` (one source):

- `mirrors` array, **max 10**;
- `mirrors.*.link` required when the row has any value, string, max 2048;
- `comment` max 255;
- `linksize_mb` numeric 0–1048576;
- `vedio` `in:0,1` (required with link);
- `backupme` boolean.

A row with a comment or size but no link is an error, never silently dropped. Links are stored as submitted (no trim), as on the mirror page.

**Server-side:** if `mirrors` is non-empty, `authorize('khotab.addmirror', KhotabMediaTarget($vedio))`, or a 403 with nothing written (D4).

### 4.3 Transaction (all three flows)

Inside `KhotabAdditionalAuthorCopies::transaction()` (retry ×3, never nested), following §8:

1. **Lock phase:** series (series flow) → group (group flow, or the series' group in the series flow, **new**, §8.3) → authors ascending (primary + additional).
2. **Check phase** (first consistent read):
   - the item duplicate check (unchanged);
   - `KhotabMirrorWriter::assertFree(pairs(authors), links)`, collecting all conflicts (§7).
3. **Write phase:**
   - the primary and copies (unchanged statements);
   - with copies: family + members;
   - per member (position order), per mirror (submitted order): `KhotabMirrorWriter::insert()`, i.e. the mirror row, `mirror + 1`, `lastmirror`, two audit rows (D10), metadata + `family_id`, `source: creation`.
4. **After commit:** archive images (unchanged).

Single-author creation with mirrors follows the same steps without the family. Without mirrors, the statements are identical to today's except the new group lock in the series flow (§8.3).

### 4.4 Values per mirror row

| Column | Value |
|---|---|
| `khid` | the member's id |
| `link`, `comment`, `vedio`, `backupme` | as submitted (`backupme` → 0/1) |
| `linksize` | `MirrorParentCounter::megabytesToBytes()` |
| `time` | one timestamp per submission |
| all others (`down = 2`, `trial = 0`, `backup`, `hidden`, …) | table default, exactly as today (backup enrolment unchanged) |

Ids ascend in submitted order within each member, which is the display order (`orderBy('id')`).

---

## 5. Feature 3 — multi-material mirror addition

### 5.1 UI (mirror page)

The family panel (§11) appears above the add form. Under the form's fields: «أضف هذه الوصلة أيضًا إلى:» with one checkbox per other **viewable** member.
- **Defaults:** none checked; the current material is always a target.
- **Members not actionable** (no `khotab.addmirror` in their section) are shown disabled with «لا تملك صلاحية» (D7).
- **Hidden members:** marked «مخفية» and selectable (D8).
- **Select all:** «تحديد الكل» selects only the enabled checkboxes.
- **Errors:** after a conflict, the form keeps its fields and selection, and each conflicting target is marked.

A material without a family, or a family with one member, renders today's page unchanged.

### 5.2 Server validation and transaction

`targets.*` are integers, distinct, at most 10. Inside `main->transaction(…, 3)`:

1. **Lock phase (§8):**
   - the route material + targets, ascending, `FOR UPDATE`;
   - the route material's member row (point lock on `uq_kmfm_khotab`), then the family row (PK point lock);
   - the current authors of all targets, ascending.
   - **No range lock on `family_id`** (§8.1 rule 6).
2. **Revalidation**, all with locked data:
   - every target exists, passes `material_time`, and is a member of the route material's family, else **422** «إحدى المواد المختارة لم تعد ضمن المواد المرتبطة», nothing written;
   - `authorize('khotab.addmirror', $target)` for every target, else **403**, nothing written. Authorization is also checked before the transaction for a fast failure. The in-transaction check is authoritative, because the section can change through an edit.
3. **Check phase:** `assertFree(pairs(target, current author), [link])`.
4. **Write phase:** per target, ascending: `KhotabMirrorWriter::insert()`, with metadata `family_id` and `batch_targets`.
5. **Commit.** Any failure rolls everything back.

### 5.3 Single-mirror path (D9)

`InsertKhotabMirrorAction` keeps its result, message and statements, and gains the protocol:
1. lock the item `FOR UPDATE` and re-read its current author;
2. lock that author `FOR UPDATE`;
3. then the duplicate check (now a fresh read view after the locks);
4. retry ×3.

This closes the race: two identical submissions serialize on the author row, and the second sees the first. It is the only behavioural change to this action, and it is approved.

---

## 6. Feature 4 — explicit multi-material deletion

### 6.1 Scopes

| Scope | Targets | Default |
|---|---|---|
| S1 — current material only | the route material | **yes**: today's page and request, unchanged |
| S2 — selected members | the members the admin ticks (none ticked by default); whether the current material is implicitly included is **[D15]** | no |
| S3 — whole family | every existing member (§3.2 identity guard) | no |

S2 and S3 are offered only when the family has ≥ 2 existing, viewable members.

### 6.2 Flow (three requests; scope never expanded)

1. **`GET …/items/{item}/delete`** (existing confirmation page):
   - the existing «حذف هذه المادة» form and `DELETE` request are unchanged (S1);
   - with a family, a separate «حذف مواد مرتبطة» section below it: S2 checkboxes (none ticked; disabled when not deletable; hidden when not viewable) or S3, then «مراجعة الحذف».
2. **`POST …/items/{item}/delete/review`** (new): the server resolves the selection.
   - **S3:** if any existing member is not viewable or not deletable → **refusal**, «لا يمكن حذف كل المواد المرتبطة: لا تملك صلاحية حذف بعضها». No subset is offered silently.
   - **S2:** every ticked id must be a deletable member.
   - Then it renders the **review page**:
     - a table of every target (id, title, current sheikh, section, hidden, series/group, actual mirror count);
     - the **number** of materials;
     - the **exact consequences** under the existing rules (§6.5);
     - the red warning «سيتم حذف هذه المواد نهائيًا ولا يمكن التراجع».
   - It stores a **one-time confirmation** in the session: a random nonce, the scope, the sorted target ids, a fingerprint per target (`id`, `author`, `vedio`, `hidden`, `ser_id`, `group_id`, title digest), the family id, the admin id, and an expiry (e.g. 10 minutes) **[D16]**.
3. **`DELETE …/items/{item}/delete/family`** (new) with the nonce, plus an explicit acknowledgement checkbox and the typed number of materials **[D16]**:
   - the nonce is consumed **atomically**: pulled from the session before execution, so a double submit fails;
   - the action reloads the confirmed set from the session. The form carries no ids, so they cannot be tampered with.

### 6.3 Server validation and transaction (`DeleteKhotabFamilyItemsAction`)

**Before the transaction:**
- the nonce is valid, unexpired, owned by this admin and bound to this route material;
- `authorize('khotab.delitem', $target)` for every target (fast failure).

**Inside `main->transaction(…, 3)`:**
1. **Lock phase (§8):**
   - the targets ascending `FOR UPDATE`;
   - the targets' member rows (point locks on `uq_kmfm_khotab`), then the family row (PK point lock);
   - the series of all targets ascending, then the groups ascending, then the authors ascending.
   - The full member set is read afterwards, in the check phase: a consistent read after all locks, made exact by the family-row lock (§8.1 rule 6).
2. **Revalidation** against the confirmation. If anything differs → **409** «تغيّرت المواد منذ المراجعة — راجع الحذف مرة أخرى», nothing written:
   - every target still exists, passes `material_time`, and is a member of the same family;
   - its fingerprint is unchanged: no move, edit, section or hidden change since review;
   - authorization holds again on the locked rows (403 otherwise);
   - **for S3:** the current set of existing members equals the confirmed set. A member deleted meanwhile is a mismatch, never a silent reduction.
3. **Write phase:**
   - for each target, ascending: `KhotabItemDeletion::deleteLocked($row)`, the existing statements (row delete; series, then group `count-1`; author `-1`; location recounts; audit `del_item`), with metadata + `family_id`, `bulk_id`, `scope`;
   - then membership removal for the deleted ids only;
   - then empty-family cleanup;
   - then **one** audit row `bulk_del_item` / `khotab` / `family` / `{family id}` with `bulk_id`, `scope`, `confirmed_ids`, `deleted_ids`, the per-target authors and the route material.
4. **Commit.** Any exception rolls back every material, counter, membership and audit row.

**Redirect:**
- if the route material was deleted, to its former series, group or author page (the existing rule);
- otherwise, back to the route material's page;
- the flash lists the deleted ids.

### 6.4 Single delete (S1) after this change

`DeleteKhotabItemAction` keeps its page, request, messages and results. Internally:
- it uses `KhotabItemDeletion` (statements unchanged except the series/group order, §8.3);
- it locks the family and member rows when the material has a family;
- it removes its own membership, then empty-family cleanup (D1, D2), and adds `family_id` to the `del_item` metadata.

A material without a family runs exactly today's statements, with the series and group updates reordered. Whether to add retry ×3 to the single delete is **[D17]**.

### 6.5 Database and filesystem side effects

| Effect of deleting one material (existing rules, reused unchanged) | Transactional? |
|---|---|
| `nuke_islamic_khotab` row deleted | yes |
| `khotab_category_index` rows removed (production FK CASCADE + trigger) | yes |
| group and series `count - 1`; author `vedio|audio - 1`; location recounts | yes |
| audit `del_item` (and `bulk_del_item`) on `main` | yes |
| family membership removal / empty-family cleanup (new) | yes |
| **Not changed** (existing rules): the material's mirrors (orphans, `khid` kept), comments, `nuke_islamic_advanced` rows, author `pdf`/`docx` counters | — |
| **Filesystem:** none. Images and banner/pdf/docx files stay on disk, as OLD and Laravel do today. Paths are per material id, and copies are physical files, so no file is shared between members. | n/a |
| **Remote media:** none. Links and mirrors point to archive.org and other hosts, which are often **shared** by members. Nothing remote is ever deleted, so a shared URL used by surviving members is unaffected. | n/a |
| **Content caches:** stale until TTL (as today) | n/a |
| **External backup client:** unchanged. It may hold data about deleted ids, as today **[P]**. | n/a |

**Conclusion:** the bulk delete has **no non-transactional side effect**, so a rollback restores everything. Rule for future work: any later file or remote deletion must run **after commit**, be idempotent and report failures. It may never run inside the transaction or be assumed to roll back.

**Warning text on the review page (accurate, per the existing rules):**
- «سيُحذف: المادة نفسها، وتُحدَّث عدادات السلسلة والمجموعة والداعية، وتُحذف تصنيفاتها.»
- «لا يُحذف (حسب القواعد الحالية): الوصلات البديلة (تبقى غير مرتبطة بمادة)، والتعليقات، والملفات والصور المحفوظة على الخادم.»

Whether bulk deletion should also delete the targets' mirrors is a **new rule**, not part of this design **[D18]**.

---

## 7. Duplicate detection and author reassignment

- **The rule (existing, unchanged):** a mirror link is refused for a target when any mirror of any material whose **current** `author` equals the target's current author already has it. A conflict between two targets in the same submission with the same current author is also refused, because adding them one after another through the page refuses the second today.
- **Same author on two members after reassignment:** if `MoveKhotabItemAction` gives two members the same author, they share one duplicate scope.
  - A link existing on either member blocks adding it to the other. That is existing behaviour; the single page refuses it today.
  - Selecting both for a new link is refused, by the sequential rule above.
  - **No new restriction and no exception** is introduced. The conflict message names it explicitly: «المادتان #X و#Y للداعية نفسه — قاعدة التكرار الحالية تمنع تكرار الوصلة لدى الداعية».
- **Reporting:** one `ValidationException` listing every conflict («الوصلة …» / «الداعية …» / «المادة #… (الوصلة #…)»). The whole operation is rejected; the form data and selection are kept so the admin can adjust.
- **Query:** one per distinct author, `SELECT m.id, m.khid, m.link FROM nuke_islamic_mirror m JOIN nuke_islamic_khotab k ON m.khid = k.id WHERE k.author = ? AND m.link IN (…)`. This is the same index path as today, using the column collation for equality.
- **Not added (D6):** no comparison with the main `link`, and no cross-author comparison.

---

## 8. Concurrency — the common lock protocol

### 8.1 Rules

1. **Canonical acquisition order** (every operation takes the subset it needs, in this order; ids ascending within each step):
   - L0 existing mirror rows (operations on an existing mirror);
   - L1 existing material rows (`nuke_islamic_khotab`);
   - L2 series;
   - L3 groups;
   - L4 authors;
   - L5 member rows (point, by `khotab_id`), then the family row (PK point);
   - L6 dependent count rows (`*_location`), only after their owner row is locked or updated.
2. **Read view:** under REPEATABLE READ, InnoDB creates the snapshot at the **first non-locking read**. Every operation therefore runs **lock phase → check phase → write phase**. No consistent read happens before the last lock; membership and revalidation reads are locking reads. Duplicate checks thus see everything committed before the locks were granted. This is the protocol already proven for creation.
3. **Never nested** in an outer `main` transaction. Retry ×3 on the errors Laravel detects (deadlock, lock wait, "Record has changed since last read").
4. **MariaDB snapshot isolation.** If `innodb_snapshot_isolation = ON` **[P: verify the value on 10.11.19]**, a locking read of a row changed after the snapshot fails with "Record has changed…". Rule 2 means no snapshot exists before the locks, and Laravel retries the error, so the protocol is correct with either setting.
6. **Point locks only on the family tables.**
   - Member rows are locked by `khotab_id` (unique equality → record lock, no gap). The family row is locked by its PK.
   - A locking read `WHERE family_id = ?` is **forbidden**. Under REPEATABLE READ it takes next-key locks up to the following key. For the newest family that gap extends to the supremum, which blocks a concurrent creation's insert of a new family **while that creation holds the author locks** the bulk operation needs next. That is a deadlock (adversarial finding A16).
   - The complete member set is read as a consistent read **after** all locks. It is exact because membership of a family changes only under its family-row lock, which the operation holds.
7. **Implementation:** `KhotabLockProtocol` exposes ordered lock methods and asserts the order at runtime in non-production environments, so a future change cannot silently invert it.

### 8.2 Per operation

| Operation | Locks (order) | Check phase | Writes |
|---|---|---|---|
| Multi-author creation (+ mirrors) | L2 series → L3 group → L4 authors | item duplicates; mirror duplicates | new items, family + members, mirrors, counters, L6 |
| Single-mirror add (D9) | L1 item → L4 author | mirror duplicates | mirror, item counter |
| Multi-material mirror add | L1 items → L5 family + members → L4 authors | membership, authorization, duplicates | mirrors, item counters |
| Mirror edit | L0 mirror | (none, existing) | mirror |
| Mirror delete | L0 mirror → L1 parent item | — | mirror delete, parent `mirror - 1` |
| Mirror move | L0 mirror → L1 old and new parent, **ascending** | — | `khid`, both counters |
| Material edit | L1 item → (location change) L2/L3/L4 owners → L6 | — | item, L6 |
| Material move / author reassignment | L1 item → L2 old+new series asc → L3 old+new groups asc → L4 old+new authors asc → L6 | existence checks | counts, item, authors, L6 |
| Single delete | L1 item → L2 → L3 → L4 → L5 (if family) | — | delete, counts, L6, membership |
| Multi-material delete | L1 targets asc → L5 family + members → L2 asc → L3 asc → L4 asc | membership, fingerprint, authorization | deletes, counts, L6, membership, cleanup, audit |
| Family cleanup | inside the operations above, under the L5 family-row lock | count of remaining members (consistent read after the locks) | member and family deletes |

**L5 placement for the two family operations.** The multi-material operations take L5 before L2–L4, so membership is proven before counters are locked. A creation never holds L5 while waiting on L2–L4, because it inserts a **new** family. The single delete takes L5 last, and holds no L5 when it waits on L2–L4. The multi-material delete holds L5 while waiting on L2–L4.

A cycle would need another transaction holding L2–L4 that then waits on the same family's L5 or the same L1 rows. That can only be a single delete of a member, which locks that member's L1 first, so it serializes on L1 before taking anything else. **No cycle exists.** This is a design argument, verified by the runs in §14.3.

### 8.3 Changes required in existing actions (statement order only; results identical)

| Action | Today | Required | Why |
|---|---|---|---|
| `InsertKhotabSeriesItemAction` | series → authors → … → group `count+1` (`:152`) | lock the series' group (L3) right after the series, before the authors | Avoids series → author → group crossing group → author orders. |
| `DeleteKhotabItemAction` | group `count-1`, then series | series, then group | L2 before L3 |
| `MoveKhotabItemAction` | groups before series; new author before old (`:77`, `:89-91`) | series (old/new asc) → groups (asc) → authors (asc), counts applied in that order | Two opposite moves (A→B and B→A) can deadlock today. |
| `UpdateKhotabItemAction` | location recount without owner locks (`:99-101`) | lock the owners L2 → L3 → L4 first (only on a location change) | L6 only after its owners |
| `MoveKhotabMirrorAction` | target, then old parent counter | both parents ascending | L1 ascending |
| `InsertKhotabMirrorAction` | no locks | L1 → L4 (D9) | closes the race |

These are pre-existing deadlock risks. Bulk operations make them more likely, so the protocol fixes them. **Owner acceptance of these internal reorderings in existing actions is [D19].** Their results and messages are unchanged and are proven by the existing tests plus the concurrency runs.

---

## 9. Authorization and security

- **Abilities:**
  - creation: `khotab.additem` for every destination (existing), plus `khotab.addmirror` when mirrors are submitted (D4);
  - mirror targets: `khotab.addmirror` per target;
  - delete targets: `khotab.delitem` per target.
  - Every check goes through `AdminRecordAuthorizer`, which applies the section (media) scope. The route middleware `admin.khotab-media` sees only the route record, so the per-target checks are mandatory.
- **Viewability (D7):** a member is *viewable* if the admin may open its management page. The proposed definition is passing the Khotab section scope for that member's `vedio`, the check that guards the item admin pages **[D14]**.
  - Non-viewable members are omitted from every list and never accepted as targets.
  - For S3, their existence makes the operation refuse with a generic message, without revealing their details.
- **Tampering and staleness:**
  - targets are proven by locking database reads inside the transaction, never trusted from the form;
  - for deletion, the ids are not in the final request at all (one-time server-side confirmation);
  - CSRF (existing middleware);
  - integer ids;
  - bound queries.
- **Limits:** `targets` ≤ 10 (family size ≤ 11); `mirrors` ≤ 10. This bounds the locks and the transaction length.
- **Output:** Blade escaping for titles and names. Audit metadata holds only ids, links and digests (`assertStructuredMetadata()` rejects HTML).

---

## 10. Audit (all on `main`, atomic with the mutation)

| Operation | Rows |
|---|---|
| Creation | existing `add_item` per material + `family_id`; one `add_family` (`family`, id) with `members` and `primary` |
| Mirror inserted (any path) | the existing pair `add_mirror` mirror/item (D10), metadata + `family_id` (if any) + `source` (`creation`, `single`, `family`) + `batch_targets` (family path) |
| Single delete | existing `del_item` + `family_id` (if any) |
| Bulk delete | `del_item` per target + `family_id`, `bulk_id`, `scope`; one `bulk_del_item` (`family`, id) with `bulk_id`, `scope`, `confirmed_ids`, `deleted_ids`, authors, `route_item` |
| Family removed (empty) | `del_family` (`family`, id), with the triggering `bulk_id` or item id |

The existing action vocabulary is unchanged. The new actions (`add_family`, `bulk_del_item`, `del_family`) are additive. The legacy `nuke_islamic_logs` write stays in its savepoint (default off).

---

## 11. UI and UX

| Screen | Change |
|---|---|
| Creation forms (author, group, series) | Mirror rows section (D4, D5, D12). Help text «تُضاف الوصلات البديلة للمادة ولكل داعية مشارك». |
| Mirror page | Family panel and target selection (§5.1). |
| Material edit page (D11) | The same family panel (read-only), with links. |
| Delete confirmation page | The existing S1 form unchanged; below it, the optional «حذف مواد مرتبطة» section (§6.2). |
| Review page (new) | Target table, count, consequences, warning, acknowledgement and typed count [D16]. |

**Family panel** («مواد مرتبطة — أُنشئت معًا»):
- one row per viewable member: id, title, current sheikh, section, «مخفية» badge, actual mirror count, «الوصلات البديلة» / «تعديل» / «صفحة المادة»;
- the current material is marked;
- disabled actions show the reason;
- RTL, and usable at phone width (table → stacked rows).

---

## 12. Backward compatibility and performance

- **Materials without a family**, which includes every historical material, keep their pages and results. The only additions are one indexed lookup per page view, and the internal lock reorderings (§8.3), whose results are identical.
- **No change to:** public pages, downloads, GRX, Anasheed, Telawah, the backup API, or historical data.
- **Older code** ignores the new tables (§15).
- **Cost per operation:**
  - family reads: ≤ 5 small indexed queries;
  - duplicate checks: one query per distinct author;
  - worst case for the largest transaction (11 members × 10 mirrors): 110 mirror inserts + 220 audit rows + 110 counter updates under the author locks. To be measured on MariaDB (§14.3).
- **Bulk delete:** at most 11 deletes, with their counters and location recounts. The location recount is a `count()` per owner and location, as today.

---

## 13. Adversarial review (findings and resolutions)

| # | Attack or failure | Resolution |
|---|---|---|
| A1 | Tampered target ids (another family, a foreign section) | Locking membership proof against the **route** material's family, plus per-target authorization, in the transaction. Delete ids never come from the final request. |
| A2 | Stale review: a member moved, edited, hidden or deleted between review and confirmation | Per-target fingerprints and an S3 set-equality check, under locks → 409, re-review. Never a silent subset. |
| A3 | Double submit or replay of the confirmation | One-time nonce, pulled before execution, bound to admin, route and expiry. |
| A4 | S3 with members the admin cannot delete or see | Refuse the whole operation (owner rule); details of non-viewable members are not revealed. |
| A5 | Membership pointing at a reused id | The `material_time` guard (§3.3). |
| A6 | Concurrent bulk delete and a mirror add or move on the same family | L1 ascending first in all of them → serialized. Revalidation after the locks. |
| A7 | Deadlocks with existing writers | Canonical order (§8), existing actions aligned (§8.3), retry ×3, MariaDB runs. |
| A8 | Stale duplicate check under REPEATABLE READ | Lock phase before the first consistent read (rule 8.1-2). |
| A9 | A partial bulk delete after an error | One transaction. No non-transactional side effects exist (§6.5). |
| A10 | The admin believes associated data is deleted | An accurate list of what is and isn't deleted on the review page (§6.5). |
| A11 | Accidental bulk deletion | Separate section, nothing preselected, review page, acknowledgement and typed count, the default button still S1. |
| A12 | A family with only non-viewable other members | No panel and no bulk scope (fewer than 2 viewable members). |
| A13 | A long transaction holding the author locks (creation with many mirrors) | Limits (D5, family ≤ 11); measured. |
| A14 | Rollback to the old code after families exist | Old code ignores the tables. Deletions made by old code leave inert rows (§3.3), handled when new code returns. |
| A15 | An empty family left behind by a race | Cleanup under the L5 family-row lock. Two concurrent deletes of the last members serialize on the family row, and the second counts zero and removes the family. |
| A16 | Gap-lock deadlock: a locking read of members by `family_id` blocks a concurrent creation's new-family insert while that creation holds the author locks (found in this review) | Point locks only, and the full set read as a consistent read under the family-row lock (§8.1 rule 6). Verified by C14. |

---

## 14. Tests and verification

### 14.1 Automated (Pest, SQLite `main` fixture)

**Creation:**
- each flow × {0, 1, 10, 11 (refused)} mirrors × {0, 1, 2} additional authors;
- columns, defaults, linksize, `vedio`/`backupme`, order, `mirror`/`lastmirror`;
- the audit pairs, the family, positions and `material_time`;
- D4: the section is hidden, and a POST with mirrors but without permission → 403 with no write;
- refusals leave every table unchanged (`macState()`): a mirror duplicate on any author, a within-submission duplicate, invalid rows, an item+mirror conflict reported together.

**Family:**
- `UNIQUE(khotab_id)`; no family for single-author creation;
- an injected failure after the members are inserted leaves no family;
- an externally deleted member is ignored;
- a reused id with a different `time` is ignored;
- the current author is displayed after a move;
- one member left keeps the family; an empty family is removed;
- D3: the actual counts match `COUNT(*)` even when the counter has drifted.

**Mirror page:**
- default current-only; subset; select-all (enabled only);
- a non-member, foreign or stale target → 422; a section without permission → 403; a duplicate on any target → all rolled back, conflicts listed, input kept;
- the same-author pair after a move is refused, with the explicit message;
- hidden targets (D8);
- the single path is byte-identical in results and messages; the D9 locks are present.

**Bulk delete:**
- S1 is unchanged (the existing tests pass unchanged);
- S2 with none ticked is refused; S2 with a subset;
- S3: complete; with one undeletable member → refused; with one non-viewable member → refused without details;
- a stale fingerprint (move, edit, hide) and S3 set drift → 409;
- a replayed or expired nonce, another admin's nonce, another route → refused;
- counters, location counts, category index (fixture FK), membership and cleanup;
- unselected members, their mirrors, images and counters are unchanged;
- the audit rows, `bulk_id` and the completeness of `bulk_del_item`;
- injected failure on the last target → full rollback.

**Independence:** editing or deleting a material or a mirror never changes another member's rows (full-table snapshots).

**Lock protocol:**
- unit tests of `KhotabLockProtocol` ordering;
- a query-log test per action asserting the order of lock calls and that no non-locking read precedes the last lock.

SQLite ignores `FOR UPDATE`, so ordering is asserted through the protocol helper; the real locks are verified in §14.3.

**Other:** schema drift (migration vs `MainSchema` fixture); full regression (`tests/Feature/Admin`, `tests/Feature/Content`, Anasheed), PHPStan, Pint.

### 14.2 Browser (headless Chrome, local application)

- creation forms: add and remove rows, the 10-row limit, the restored rows after an error, no section without permission;
- each member's mirror page after a multi-author creation;
- family panel on the mirror and edit pages, at phone width, in RTL;
- target selection, select-all, disabled and hidden markers;
- the delete page: S1 unchanged (screenshot comparison with today), S2/S3 → the review page content → the confirmation;
- a stale-review message after a parallel move;
- a historical material's pages are identical to today.

### 14.3 Concurrency (real concurrent HTTP requests, disposable databases)

**Environment:**
- the `mariadb:10.11` image at the production version **10.11.19**, plus the local MySQL 5.7 container;
- tmpfs data, a structure-only copy, the production triggers and `fk_khotab_category`;
- a restricted user, random credentials in 0600 files;
- dropped afterwards.

This is the method of `khotab-multi-author-material-investigation.md` line 789, extended to parallel **HTTP** requests: two PHP application servers on the same disposable database, with authenticated admin sessions in parallel `curl`. A blocker transaction holds the contended rows, and `INNODB_TRX` confirms LOCK WAIT.

| # | Race | Expected |
|---|---|---|
| C1 | two creations, an overlapping author and the same mirror link | one succeeds, the other is refused |
| C2 | two identical single-mirror adds (D9) | exactly one mirror |
| C3 | a family mirror add + a single add of the same link for the same author | exactly one |
| C4 | a family mirror add + a move of a target (author change) | serialized; the duplicate check uses the post-move author |
| C5 | a bulk delete + a mirror add on a member | serialized; the add fails cleanly if the target was deleted |
| C6 | a bulk delete + a move of a member after review | 409 (fingerprint) |
| C7 | two bulk deletes of overlapping family subsets | one succeeds, the other 409 |
| C8 | a single delete + a bulk delete (S3) of the same family | serialized; the S3 set drift → 409 |
| C9 | opposite author moves A→B / B→A (§8.3) | no unretried deadlock |
| C10 | a series creation + a delete in another series of the same group | no deadlock (L2 → L3 → L4) |
| C11 | concurrent deletes of the last two members | the family is removed exactly once |
| C12 | `innodb_snapshot_isolation` OFF and ON | correct results; retries only |
| C13 | timing: a creation with 11 members × 10 mirrors under load | lock-wait times recorded |
| C14 | a bulk delete (or family mirror add) on the **newest** family + a multi-author creation sharing an author | no deadlock (A16) |

**Owner-required concurrency cases (v3) and where they are proven:**

| Case | Scenario | Phase |
|---|---|---|
| Bulk mirror insertion vs single-material deletion | C5 | 6 (bulk mirror) |
| Bulk mirror insertion vs bulk material deletion | C5 + C7 variant | 7 |
| Concurrent identical single-mirror submissions | C2 = Phase 1 S1/S2 | **1 — done (§18.6)** |
| Concurrent single-mirror and bulk-mirror submissions | C3 | 6 |
| Opposite author moves | C9 = Phase 1 S3/S3b | **1 — done** |
| Concurrent author reassignment and mirror insertion | C4 = Phase 1 S4 | **1 — done** |
| Concurrent family membership changes | C8, C11, C14 | 4/7 |
| Deadlock retries and audit consistency | Phase 1 S7/S7b (forced deadlocks) | **1 — done**, repeated for every later phase |

---

## 15. Deployment and rollback

- **Migration.** `create_khotab_material_family_tables` on `main`: creation of two empty tables only (online; no lock on legacy tables; no data change). It returns early under `runningUnitTests()`, as the audit migration does.
- **Order:**
  1. database backup (existing procedure);
  2. migrate;
  3. deploy the code;
  4. smoke test on a test sheikh pair: a creation with one mirror → panel → a family mirror add → an S2 review, cancelled → an S1 delete through the admin.
- **Pre-checks [P]:**
  - `@@innodb_snapshot_isolation`;
  - `CREATE` privilege for the application user (likely, since the audit table was created this way);
  - no tables with these names exist;
  - whether any external writer (OLD or Gen2 admin) still modifies Khotab data in production.
- **Default rollback = code only.** Redeploy the previous release and **keep the tables and their data**.
  - Backward compatibility to verify before release: the previous release must boot and run its full Khotab admin and public test suites with the new tables present. It never reads them.
  - Mirrors and materials written meanwhile are ordinary legacy rows.
  - Deletions made by the old code leave inert member rows (§3.3), which the new code tolerates when it returns.
- **No routine schema rollback.** `down()` **refuses to drop a non-empty table**: it throws, naming the row counts. Dropping populated family tables requires **separate explicit owner approval** and a deliberate manual step (an export of both tables first). An empty-table drop is allowed for a failed fresh deployment.
- **No historical data** is touched by the migration or the release.

---

## 16. Open decisions and blockers

### 16.1 Decisions

All of D1–D19 are approved (§0.2). New questions found in Phase 1 are listed in §18.9. None was decided by assumption.

### 16.2 Blockers and verifications before release

- `@@innodb_snapshot_isolation` on production **[P]**. The design is correct either way; this only affects test case C12.
- Whether external writers still modify Khotab production data **[P]**. This affects A5/A14, which are already mitigated.
- **Legacy writers are outside the lock protocol (release item).** OLD AdminCP, Gen 2 admincp or any other external writer that modifies `nuke_islamic_khotab`, `nuke_islamic_mirror`, authors, series or groups does not follow §8. Their writes can still interleave with Laravel's: duplicates, counter drift, or deadlocks with Laravel transactions (Laravel retries its own side; the legacy side does not). Before release: verify on production, read-only, whether any such writer is still reachable and used. The protocol makes **no** claim about them, and the legacy applications are not modified.
- A disposable MariaDB 10.11.19 environment for §14.3. It is available locally, per the previous runs.
- **Counter-repair UX — mandatory pre-release task (owner, 2026-11-28; §20.12) — implemented in Phase 6C (§26.3); production timing still [P].** ~~ The all-authors repair must run as automatic sequential requests after one explicit admin action, with accurate progress, before production release. Not implemented during Phase 2.~~
- **Counter-repair performance** — deferred until the production indexes and query plans are verified **[P]**. No server-timeout, index or production-configuration change.
- **Migration before runtime deployment — mandatory release requirement (owner, 2026-11-29).** From Phase 3 on, every material delete reads the family tables. Order: backup → `migrate` (the family migration) → deploy the code. Code deployed without the tables fails every delete. A code-only rollback to an earlier release stays safe with the tables present (§21.4).
- **Audit-log consumer compatibility — release checklist item (owner, 2026-11-29).** `add_item` and `add_mirror` rows gain `family_id` and `source`, and two new actions (`add_family`, `del_family`) exist. Before release, verify **[P]** that every consumer of `admin_audit_log` tolerates the added keys and actions: Laravel views and exports, and any external report or script.

- **Natural archive.org creation workflow — mandatory pre-release browser check (owner, 2026-11-29).** The «التالي» lookup against the real archive.org was not exercised in Phases 4 and 5 (it reaches out to an external service); verify it in a browser before release.
- **Restore and re-run the lost concurrency matrices before release (D35).** The Phase 1 / 1B / 1C scenarios (49, small and large fixtures) and the Phase 3 family scenarios (FC1–FC9) are listed in `tests/Concurrency/RESTORATION.md`; reconstruct them there and run every suite on MySQL 5.7 and MariaDB 10.11.19 (snapshot isolation OFF and ON).
- ~~**Links with 4-byte characters (pre-existing, found in Phase 5 testing).**~~ **Resolved for mirror links by D36 (§26.1).** The same pre-existing limitation remains, unchanged, for the *main material link* at creation and for free-text fields such as the mirror comment (outside D36's scope) — see §26.11.
- **Shared cache store across web nodes (release item, Phase 6).** The one-time bulk-deletion confirmation claim and the counter-repair step lock use the configured cache store (`file` by default — locks per host). On a multi-node deployment, verify a shared store **[P]** (already a project hand-off item). The bulk deletion stays safe without it (every target is revalidated under its lock); the repair run's state would then be per host.

### 16.3 Deferred work (documented, not in scope; D18)

- **Orphan data left by material deletion** (existing OLD rule, reproduced):
  - mirrors with a dangling `khid`;
  - comments;
  - `nuke_islamic_advanced` rows;
  - archive images and banner/pdf/docx files on disk;
  - author `pdf`/`docx` counters not decremented.
- ~~A mirror added to a material deleted meanwhile is inserted as an orphan~~ — **resolved by D21 (Phase 1B, §19)** for the Khotab mirror insert. The same risk remains in `MoveKhotabMirrorAction` (missing target) and `InsertAnasheedMirrorAction` (§19.9).
- **Container operations outside §8.** Group delete, series detach, the two re-arrange actions and the per-author counter repair were **brought into the protocol by D20 (§19)**. Still outside:
  - the all-authors sweep (an architectural conflict);
  - `UpdateKhotabSeriesAction` (not in the D20 list).

  See §19.9.

---

## 17. Implementation phases (each stops for owner review)

> **Numbering as executed (owner, 2026-11-28).** Item 1 was delivered as Phases 1, 1B and 1C (§18–§20). The owner then authorized **the schema (item 3 below) as Phase 2** (§21) and **family creation plus the single-delete cleanup (item 4) as Phase 3** (§22). The shared extractions (item 2) are scheduled by **D30**: the mirror writer immediately before the first mirror-integration phase that needs it, with its own parity verification.

1. **Lock protocol foundation.** `KhotabLockProtocol`; align the existing actions (§8.3, after D19); D9 single-mirror locking; tests; concurrency runs C2, C9, C10.
2. **Shared extractions.** `KhotabMirrorWriter`, `KhotabItemDeletion`. No result change; the existing suites run unchanged.
3. **Schema.** Migration (guarded `down()`), models, `MainSchema` fixtures, drift test. Local only.
4. **Family at creation**, plus membership cleanup in the single delete (D1, D2).
5. **Mirrors at creation** (D4, D5, D12).
6. **Family panel** (mirror and edit pages, D3, D7, D8, D11) and **multi-material mirror addition**.
7. **Explicit multi-material deletion** (review, confirmation, action, audit).
8. **Verification.** Full regression, browser (§14.2), all concurrency runs C1–C14 on MariaDB 10.11.19 and MySQL 5.7, and a report with checksums.
9. **Release preparation**, only on the owner's instruction: pre-checks, the backward-compatibility run of the previous release with the tables present, and the deployment and rollback steps (§15).

---

## 18. Phase 1 implementation record — locking and concurrency foundation (2026-11-28)

Authorized by the owner on 2026-11-28 for Phase 1 only. The work is local. There is no schema, migration, family table, form or bulk feature, and no data or production change. Nothing was staged or committed. GRX is untouched (§18.10).

### 18.1 Changed files

**Runtime:**

| File | Change | SHA-256 |
|---|---|---|
| `app/Domain/Admin/Support/KhotabLockProtocol.php` | **new**: the canonical lock order, ascending ids, one locking read per level. An out-of-order call throws `LogicException`. `ATTEMPTS = 3`. | `85f2f73e02ce603645af08ae0ae2b608be6b449dd2cb8cfd04ae9c71c2414dc9` |
| `app/Domain/Admin/Actions/Mirrors/InsertKhotabMirrorAction.php` | **D9**: material (L1, re-reading the current author), then author (L4), then the duplicate guard; retry ×3 | `4138c94e1b90586ceaf46be7eb4477fddde9de2361d472f13610267d6313a669` |
| `app/Domain/Admin/Actions/Khotab/DeleteKhotabItemAction.php` | material → series → group → author locked before the writes; retry ×3 (D17) | `9083b46512d201856028dc232d82008664aa78b8da25ffc4a1346d50192a47ac` |
| `app/Domain/Admin/Actions/Khotab/MoveKhotabItemAction.php` | material → old+new series → old+new groups → old+new authors locked before the writes. OLD's existence checks now read the locked rows (same conditions, messages and order). Retry ×3. | `6106b86d5dd265b03b4342931bbe1d8f4ffb72573a4d2f7e62ee28b6b6fd8252` |
| `app/Domain/Admin/Actions/Khotab/UpdateKhotabItemAction.php` | material lock; on a location change, series → group → author locked before the location recount; retry ×3 | `c34d379d1ec49fffe9d61afc036227a28ed495ff493e226616019e9d48fbde3b` |
| `app/Domain/Admin/Actions/Mirrors/MoveKhotabMirrorAction.php` | mirror → both parents ascending before the counters; the old-parent existence comes from the locked rows; retry ×3 | `3ac845416850a521eb7ee519fb3da153ef047b2e1ac323cd235dfc22cdd3c61f` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabSeriesItemAction.php` | series → **its group** (new lock, before the authors) → authors, all through the protocol | `6ac26877402b4edcad0448fa4d40982546d670a1d04c5d2b78d48db52e595ef3` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabItemAction.php` | group → authors through the protocol (same order as before) | `2ae2203f9191532b350e73f6b856bd1742e65bb818e7b4c203b060ef6fee8bda` |
| `app/Domain/Admin/Actions/Khotab/KhotabAdditionalAuthorCopies.php` | `lockAuthors()` takes the authors through the caller's protocol sequence (the same single ascending locking read) | `75b467aee1b9503cc22e3d3ae9c02f9541158624b46888e2b01c5c067716a8c8` |

**Tests:**

| File | Change | SHA-256 |
|---|---|---|
| `tests/Feature/Admin/KhotabLockProtocolPhase1Test.php` | **new**, 18 tests: protocol order and ids; statement order of every changed action; D9 current-author semantics; parity of the move refusals and of the deleted-material case | `db632b9010b676a3de9f83649bf7fd661a3224df824138b22751a2d655f05c05` |
| `tests/Support/MirrorAdminHarness.php` | adds the `nuke_islamic_authors` fixture table, which the mirror insert now locks (production always has it) | `21e9f9b256d881ea7c319b1d13ac7a6d68653213ccbe75b04c853abcb869ca60` |

**Unchanged** (they already conform, or are outside the Phase 1 list):
- `UpdateKhotabMirrorAction` (L0 only);
- `DeleteKhotabMirrorAction` (L0 → its parent's counter);
- `InsertKhotabAuthorItemAction` (authors only);
- every other action.

### 18.2 Final lock acquisition order

`L0 mirrors → L1 materials → L2 series → L3 groups → L4 authors`. Ids are ascending within a level, each level is taken at most once, and location-count rows are written only after their owners are locked. L5 (family) is reserved for Phase 4 and beyond.

| Operation | Locks taken (Phase 1 code) |
|---|---|
| Creation by author | L4 (primary + additional) |
| Creation by group | L3 group → L4 |
| Creation by series | L2 series → L3 its group (**new**) → L4 |
| Single mirror insert | L1 material → L4 current author (**new**, D9) |
| Mirror edit / delete | L0 (unchanged); the delete then updates its parent's counter (L1) |
| Mirror move | L0 → L1 both parents ascending (**was** target first, then the old parent) |
| Material edit | L1; with a location change: L2 → L3 → L4 before the recount (**new**) |
| Material move / author reassignment | L1 → L2 old+new → L3 old+new → L4 old+new (**was** groups → series by data order, then new author → old author) |
| Single delete | L1 → L2 → L3 → L4 (**was** implicit: group → series → author) |
| Multi-material operations, family cleanup | Phases 4–7 (§8.2) |

### 18.3 Transactions and isolation

- **Isolation.** REPEATABLE READ on both engines (MySQL 5.7.44; MariaDB 10.11.19, the production version), the server default; no code sets an isolation level. Every changed action takes **all** its locks through locking reads before its first plain read. The read view therefore starts after the locks, and checks (the mirror duplicate guard, the location counts, the creation duplicate checks) see everything committed before the locks were granted.
  - Proven by S1/S2/S4: the waiting transaction's check saw the first one's committed row.
  - Authorization reads happen before the transaction (autocommit), as before.
- **MariaDB `innodb_snapshot_isolation`.** The variable exists on 10.11.19 and defaults to OFF. Every scenario was also run with it **ON**: all pass and no "Record has changed" error occurred, as expected, since there is no snapshot before the locks. Laravel's retry also covers that error. The production value is still **[P]**.
- **Boundaries.**
  - One `main` transaction per operation, unchanged.
  - Retry ×3 (D17) on deadlock, lock wait or snapshot conflict, through Laravel's `transaction($cb, 3)`, for the six changed transactions. Creation keeps its existing ×3.
  - Each closure only touches `main`; the audit is also on `main`. A retry therefore re-runs the complete transaction after a full rollback, so no audit row or side effect is duplicated. Proven by S7/S7b: exactly one mirror, one audit pair, one `del_item`.
- **Nesting.** Laravel does not retry inside an outer transaction. Nothing nests these actions; only creation refuses nesting explicitly, as before.

### 18.4 Behaviour parity

- **Statements and results.**
  - Every write statement, column, counter, message, audit row and refusal is unchanged.
  - Only lock statements were added, and a few plain `exists()` reads became locking reads of the same rows: the move checks and the mirror-move parent check.
  - Write statement order is unchanged. The rows are already locked, so the order no longer matters for deadlocks.
- **D9, approved change.** The mirror duplicate guard uses the material's **current** author, read under its lock, instead of the author loaded with the page. Outside a race the two are identical.
- **Kept for parity (not changed; see §18.9):** a mirror submitted for a material deleted meanwhile is still inserted as an orphan, using the bound record's author, exactly as before. This is proven by a test and by S5.

### 18.5 Regression results (local)

| Suite | Result |
|---|---|
| `tests/Feature/Admin` (full) | 1,561 tests: **1,548 passed, 13 skipped, 0 failed** |
| targeted Admin (Phase 1, multi-author, mirror administration/audit/authorization/move scope, item panel, media scope) | 208 / 208 |
| `tests/Feature/Content` (incl. GRX) | 1,816 passed, 1 skipped |
| `tests/Feature/Anasheed` + `tests/Unit` | 128 / 128 |
| PHPStan | 0 errors |
| Pint | passed |

The first Admin run, before the harness fix, failed 12 mirror tests on the missing `nuke_islamic_authors` fixture table. That was a test-environment gap, fixed in `MirrorAdminHarness`.

### 18.6 Concurrency results (disposable databases)

**Environment:**
- MySQL 5.7.44 (`mysql57` container, database `p1_disp`) and MariaDB **10.11.19** (container `w2a-p1-maria`, tmpfs, `REPEATABLE-READ`, `innodb_lock_wait_timeout = 50`);
- a structure-only copy of the 14 relevant tables from `olddb`, the production-form triggers (NULL-safe update trigger) and `fk_khotab_category … ON DELETE CASCADE`;
- a restricted user with random credentials in 0600 files, never printed; fixture data only.

**Method:**
- Real actions run in separate PHP processes (authorization stubbed; it is covered by the feature tests).
- A deterministic pause is injected **inside** the running action, after a given SQL statement, through a `DB::listen` hook, so the second process collides at a known point. Waits were confirmed through `information_schema.innodb_trx` (LOCK WAIT).
- Each scenario was run against the new code and against the pre-Phase-1 code (`git archive HEAD`), on both engines.

| # | Scenario | Pre-Phase-1 code (both engines) | Phase 1 code — MySQL 5.7 | Phase 1 code — MariaDB 10.11.19 (snapshot isolation OFF / ON) |
|---|---|---|---|---|
| S1 | identical single-mirror submissions, same material | **2 mirrors** (race) | 1 mirror; the second waited, then was refused | same / same |
| S2 | same link, two materials of the same author | **2 mirrors** | 1; refused after waiting on the author | same / same |
| S3 | opposite moves with series/group change | both ok (serialized by the group updates) | both ok, counters exact | same / same |
| S3b | opposite author moves, same series/group | **deadlock**: one move failed (no retry) | both ok, no deadlock, counters exact | same / same |
| S4 | author reassignment + mirror insert on the same material (link already used by the new author) | **duplicate for the new author** (stale author) | refused (the current author is read after the move) | same / same |
| S5 | single delete + mirror insert on the same material | orphan mirror (existing behaviour) | same orphan behaviour (parity) | same / same |
| S6 | series creation + delete in another series of the same group | creation **deadlocked** and succeeded on its 2nd attempt | no deadlock (1 attempt each), counters exact | same / same |
| S7 | forced deadlock, mirror insert as victim | — | retried (2 attempts): 1 mirror, counter + 1, exactly 2 audit rows | same / same |
| S7b | forced deadlock, single delete as victim | **delete failed** (deadlock, no retry) | retried: 1 deletion, counters −1, exactly 1 `del_item` | same / same |
| S8 | opposite mirror moves between two materials | **deadlock**: one move failed | both ok, counters exact | same / same |
| S9 | edit with location change + move of a sibling | both ok | both ok (serialized on the owners) | same / same |

Every Phase 1 scenario passes on both engines with snapshot isolation OFF and ON. Every race or deadlock defect of the old code shown above is gone.

Cases that need features of later phases (bulk mirror, bulk delete, family membership; §14.3 table) are **not** testable yet and are scheduled for their phase.

### 18.7 Performance (no contention; 60 runs per action, two rounds, median / p95 in ms)

| Action | MariaDB before → after | MySQL 5.7 before → after | Extra statements |
|---|---|---|---|
| single mirror insert | 6.9–7.0 / 8.7 → 8.1–8.4 / 10.4–11.4 | 8.7–9.0 / 11.4–12.4 → 9.8–10.2 / 13.3–13.4 | +2 lock reads |
| move | 10.3–10.5 → 10.7 | 12.3–12.6 → 12.5–13.1 | ±0 (3 reads became locking reads) |
| edit with location change | 10.9–11.2 → 13.0–13.2 | 12.7–13.6 → 15.7–16.1 | +3 lock reads (only on a location change) |
| mirror move | 8.1–8.3 → 8.3–8.4 | 10.2–10.3 → 10.8–11.2 | ±0 |
| single delete | 6.5–8.5 → 8.3–8.8 | 8.2–9.5 → 10.5–11.3 | +3 lock reads |
| series creation | 9.7–9.9 → 10.4–10.6 | 12.2–12.7 → 12.9–13.1 | +1 lock read |

The overhead is about 0.2–2.3 ms per administrative action, from 0–3 extra primary-key locking reads. It is not significant for admin operations. Lock hold times are unchanged in order of magnitude. Each action now waits for a conflicting one instead of racing or deadlocking with it.

### 18.8 Parity checks of the protocol itself

- `KhotabLockProtocol` throws outside a `main` transaction, and on any out-of-order or repeated level.
- It drops non-positive ids and locks ascending.
- A missing row is simply absent, and takes no row lock.
- Because the order is enforced at runtime (it throws even in production), a future change that inverts the order fails in tests, never silently. This supersedes v2 §8.1 rule 7's "non-production only", and is intended.

### 18.9 Remaining risks, blockers and unverified assumptions (for owner review; nothing decided by assumption)

1. **Legacy writers (release item, §16.2).** OLD AdminCP, Gen 2 admincp and any external writer do not follow the protocol. Their writes can still race or deadlock with Laravel; only Laravel's side retries. Production use of them is **[P]**, unverified.
2. **Container operations outside Phase 1 still take the reverse order.** Each locks the container and then updates many material rows:
   - `DeleteKhotabGroupAction` (group → materials by `group_id` → series);
   - `DetachKhotabSeriesAction` (series → materials by `ser_id`);
   - `ReArrangeKhotabItemsAction` / `ReArrangeKhotabSeriesItemsAction` (group or series → material weights);
   - `RepairKhotabAuthorCountersAction` (author → materials, series, groups).

   They can deadlock with item-first operations; the new code retries, the old code may fail. Bringing them into the protocol is a separate change. **Owner decision: which phase, if any.**
3. **Locally there is no index leading on `nuke_islamic_khotab.ser_id` / `group_id`.** The container operations above therefore lock every scanned row of the table under REPEATABLE READ, which is effectively a table lock while they run. Production has `idx_ser_id_hidden` (GRX Phase 2 evidence); a `group_id` index is **[P]**. Pre-existing; affects throughput, not correctness.
4. **A material with author `0`, `NULL` or a deleted author has no author row to lock.** For such materials, the D9 serialization holds per material (L1), not across different materials of that non-existent author. A gap lock on a missing row does not serialize. Pre-existing edge, documented.
5. **A mirror added to a material deleted meanwhile** is still inserted as an orphan (existing behaviour, kept for parity). Refusing it (404) would be a new rule. **Owner decision.**
6. **Authorization still runs before the transaction**, on the record loaded with the request (unchanged). The family phases add in-transaction re-authorization for their targets (§5.2, §6.3).
7. **The proof is at action level.** The concurrency runs drove the real actions in parallel processes, not HTTP requests with admin sessions. HTTP-level parallel runs are planned for Phase 8 (§14.3).
8. **The production value of `innodb_snapshot_isolation` is [P].** Both settings are proven correct.

### 18.10 GRX untouched

The runtime checksums are identical to the last recorded GRX state:
- `CategoryDownItemsController.php` `7524f09c…`;
- `KhotabGrxExport.php` `70a64a32…`;
- `KhotabGrxText.php` `18e07723…`;
- `KhotabGrxLink.php` `0773e83e…`;
- `KhotabGrxDiagnostics.php` `7acfeffa…`.

The GRX tests pass inside `tests/Feature/Content`.

### 18.11 Disposable environment

The databases, user, container, baseline code copy (including its temporary `.env` copy) and credential files were removed after the runs. The harness scripts and the result files remain in the session scratch directory (`p1/`).

### 18.12 Readiness for Phase 2

**Ready.** The protocol, the D9 fix and the reordered existing actions are verified for parity and under real concurrency on both engines. Phase 2 (`KhotabMirrorWriter`, `KhotabItemDeletion`) can build on `KhotabLockProtocol` directly. Items 2 and 5 of §18.9 need owner decisions, but they do not block Phase 2.

---

## 19. Phase 1B implementation record — completing the lock protocol (D20) and no new orphan mirrors (D21) (2026-11-28)

Authorized by the owner on 2026-11-28 for Phase 1B only. The work is local. There is no schema, index, migration, family table, bulk feature or data change; local `olddb` was only read. Nothing was staged or committed. GRX is untouched (§19.11).

### 19.1 Changed files

**New:**

| File | Purpose | SHA-256 |
|---|---|---|
| `app/Domain/Admin/Support/KhotabLockProtocol.php` | `withStableTargets()`, `assertCovered()`, `batches()`; locks short lists with **one single-value statement per id** (≤ 50 ids) and longer lists in ascending chunks of **500**; `ROUNDS = 3` | `57fa3f4835ec41cda4b5349738414ea509133a8f973c4edb86a8b92cdf03a3b7` |
| `app/Domain/Admin/Support/KhotabTargetsChanged.php` | internal restart signal (never shown) | `2a907cd6ad2e57eff460ce1e1858bd0933d6074b18686a8eab2be39cff640f0e` |
| `app/Domain/Admin/Actions/Khotab/KhotabReArrangeTargets.php` | the submitted ids that exist, read before the transaction | `44faf6137b1e8280209a26cbeb0c8fada79ff43e47a81f036fa27a371361af84` |
| `app/Domain/Admin/Actions/Mirrors/KhotabMirrorTargetMissing.php` | D21 refusal, with its localized message | `05718d3ede4f984e90c6fc193cd913528013748de15ad2c60a5ffec1e3f56fc8` |
| `tests/Feature/Admin/KhotabLockProtocolPhase1bTest.php` | 10 tests (§19.6) | `b7145a934385db2499e789afc446eef0f0e00554e5b99fd68e953b0c43e29ff8` |

**Modified:**

| File | Purpose | SHA-256 |
|---|---|---|
| `app/Domain/Admin/Actions/Khotab/DeleteKhotabGroupAction.php` | D20: set-based protocol | `556d5819d1bc6ede4d983d246e9d7327c4458bf0f3b34d3786f9b60030798424` |
| `app/Domain/Admin/Actions/Khotab/DetachKhotabSeriesAction.php` | D20: set-based protocol; also locks the group the materials leave | `9e50ff5ab61316a6bcd9eba6ca18002d3a535c41c083f53186b7ee37cc2a455d` |
| `app/Domain/Admin/Actions/Khotab/ReArrangeKhotabItemsAction.php` | D20: materials → group | `9d29862942e1378d914c6647cab245ebfe0cb96772bbd03fd724e0ed2d232da7` |
| `app/Domain/Admin/Actions/Khotab/ReArrangeKhotabSeriesItemsAction.php` | D20: materials → series → group | `457fea9be64c7e612893133b31d74e157d5ae6c330732032972c13f6022290ee` |
| `app/Domain/Admin/Actions/Khotab/RepairKhotabAuthorCountersAction.php` | D20: set-based protocol (per-author repair); `repair()` keeps its reference use | `0bd95e6233ae727f143df124314fb4456239d590ecbfe50e9cab9595c25d13eb` |
| `app/Domain/Admin/Actions/Mirrors/InsertKhotabMirrorAction.php` | D21: revalidate and re-authorize under the material lock; refuse if missing | `0257a6b277e18f052db45556e2323f2648b0a70fcc8cb3926589a4f0181c5db1` |
| `app/Domain/Admin/Http/Controllers/KhotabMirrorController.php` | D21: on refusal, redirect to the mirror lookup with the localized error | `624021dd53faae93fff9e5b5724b094b84d53ebe750c92fc2da9b23f456c1614` |
| `tests/Feature/Admin/KhotabLockProtocolPhase1Test.php` | the D21 expectation (was: orphan parity); point-lock and chunk tests; one entry per level in the order helper | `f16f04a8b4f1940f2deed4ad6fdc3e02fadb24bccfc08bead2fafbfe434a9a9b` |

The Phase 1 action files are unchanged since §18 (same checksums). Their lock statements now follow the protocol's point and chunk rule (§19.4).

### 19.2 Final locking protocol

1. **Order.** L0 mirrors → L1 materials → L2 series → L3 groups → L4 authors. Each level at most once, ids ascending, location rows only after their owners. L5 (family) is reserved.
2. **Lock phase before any plain read** (REPEATABLE READ: the read view starts at the first plain read).
3. **Plan-independent primary-key statements.** Lists of up to 50 ids are locked and written with one `WHERE id IN (?)` statement per id: a constant primary-key lookup on both engines. Longer lists use ascending chunks of 500, an ascending PRIMARY range on the large material table, below MariaDB's `in_predicate_conversion_threshold` of 1000 (§19.4).
4. **Set-based targets** (group / series / author operations; `withStableTargets()`):
   - discover the candidate ids with a plain read **outside** the transaction;
   - lock them by primary key in the canonical order, then the container;
   - re-read the real set (the first plain read) and require it to be covered by the locked set;
   - otherwise roll back and start again (at most 3 rounds), and write only the verified rows by primary key.

   Correctness rests on one invariant: **every protocol writer that adds a material or series to a container holds that container's row lock.** Creation, move, single delete, detach, group delete and repair satisfy it; the exceptions are listed in §19.9.
5. **Retries.** Deadlock, lock wait or snapshot conflict: the whole transaction, up to 3 attempts (D17). Target-set change: a new round (up to 3). After the 3rd changed round: HTTP 409 «تعذّر إكمال العملية لأن المواد المعنية تتغيّر بتعديلات متزامنة — لم يُحفظ أي تغيير، أعد المحاولة بعد قليل.», with nothing written. This is a new admin-visible message, reachable only under continuous concurrent churn of the same container.
6. **No nesting.** A set-based operation refuses to run inside an open `main` transaction (`LogicException`).

### 19.3 The five operations (how targets are discovered and locked)

| Operation | Discovery (outside the transaction) | Locks | Verified after the locks | Writes |
|---|---|---|---|---|
| Group delete | materials `WHERE group_id = G`; series `WHERE group_id = G` | materials → series → G | both sets ⊆ locked | materials and series by PK (`AND group_id = G`), then the group |
| Series detach | materials `WHERE ser_id = S` | materials → S → S's group | set ⊆ locked | S, then materials by PK (`AND ser_id = S`) |
| Group re-arrange | the submitted ids that exist | those materials → G | — (only submitted ids) | the same per-id weight statements; a missing id matches nothing, as before |
| Series re-arrange | the submitted ids that exist | those materials → S → S's group (group 0 if it no longer exists, as `KhotabSeriesContext::groupId()` decided) | — | the same per-id statements |
| Author-counter repair (per author) | the author's series; their materials; the author's groups ∪ the series' groups ∪ the materials' current groups | materials → series → groups → author | all three sets ⊆ locked | the same counts and propagation, by PK; series counts = the verified materials per series; group counts in one grouped read |

**Unchanged:** permissions, messages, return values, counters, audit rows (same `items_detached` / `series_detached` / `weights` / `rows_matched` / `repair_counts` contents), and the 404s.

### 19.4 Query plans and indexes (EXPLAIN, disposable copies; no index added)

- **Indexes.** `nuke_islamic_khotab` has no index leading on `ser_id` or `group_id`; `_series` and `_groups` have only their primary key. Before Phase 1B, `UPDATE … WHERE group_id = ? / ser_id = ?` therefore scanned and locked **every** material row. The discovery and verification reads still scan, but without locks.
- **Long IN lists on MariaDB.** From 1000 values on (`in_predicate_conversion_threshold`), MariaDB 10.11.19 turns an IN list into a materialized table joined `eq_ref` on PRIMARY. The rows are then no longer locked in ascending order. At 999 values the plan is an ascending `range`. Hence chunks of 500 (verified on a 105k-row table: `range PRIMARY` for both the lock read and the update, both engines).
- **Multi-value IN on small tables.** On small tables, both engines may plan a multi-value IN as a full `index` scan, and under REPEATABLE READ that locks every row read:
  - MySQL 5.7: `SELECT … WHERE id IN (40, 42) … FOR UPDATE` on a 3-row series table;
  - both engines: `UPDATE … WHERE id IN (8 ids)` on a 12-row table.

  The run made this concrete: on MySQL 5.7 an unrelated deletion waited 2 s on a series row the group deletion never targeted. Local `olddb` has 328 groups and 736 authors.

  Fix: a single-value IN is always `const` on both engines, so short lists use one statement per id. After the fix, no row outside the targets was locked in any run.

### 19.5 D21 — no new orphan mirrors

- **Insert.** `InsertKhotabMirrorAction` locks the material (L1). If it is missing, it throws `KhotabMirrorTargetMissing`: no mirror row, no counter change and no audit row are written.
- **Re-authorization.** `khotab.addmirror` is checked again on the locked row's section (`KhotabMediaTarget`).
- **Reassigned material.** Its current author is locked (L4) and scopes the duplicate guard.
- **Controller.** It redirects to the mirror lookup page with «لم تتم إضافة الوصلة البديلة: المادة #N لم تعد موجودة (ربما حُذفت للتو).» (the material's own page no longer exists).
- **Unchanged:**
  - existing orphan mirrors (not cleaned);
  - material deletion (D18: mirrors kept; a mirror committed **before** the deletion stays, proven by S5b).
- **Other mirror writers with the same missing-target risk (reported, not changed):**
  - `MoveKhotabMirrorAction`: a target deleted after the page loaded still receives the mirror;
  - `InsertAnasheedMirrorAction`: no revalidation of the Anasheed material.

  The other mirror writers (`UpdateKhotabMirrorAction`, `DeleteKhotabMirrorAction`, link repair, link-quality and backup API) only update or delete existing rows.

### 19.6 Regression results (local, final code)

| Suite | Result |
|---|---|
| `tests/Feature/Admin` (full) | 1,573 tests: **1,560 passed, 13 skipped, 0 failed** |
| Phase 1 + Phase 1B protocol tests | 30 / 30 |
| Group / series / main panel parity and media scope (incl. the sweep equivalence test that uses `repair()` as reference) | 97 / 97 |
| `tests/Feature/Content` (incl. GRX) | 1,816 passed, 1 skipped |
| `tests/Feature/Anasheed` + `tests/Unit` | 128 / 128 |
| PHPStan | 0 errors |
| Pint (`app`, `tests`) | passed |

### 19.7 Concurrency results (disposable databases; real actions in parallel processes)

**Environment:** as in §18.6. MySQL 5.7.44 and MariaDB **10.11.19**, REPEATABLE READ, structure-only copies with the production-form triggers and `fk_khotab_category` CASCADE.

**Fixtures:**
- **small** (a dozen materials);
- **large**: group 30 with 5,000 materials (3,000 in series 40) plus 100,000 filler materials, about 105k rows.

**Method:**
- An injected pause inside the running action holds its locks; the second process starts 1 s later.
- `information_schema.innodb_trx` confirms LOCK WAIT.
- Final **invariants** are checked after each scenario:
  - no material or series referencing a missing group;
  - no material referencing a missing series;
  - counters equal to the real rows, where relevant.

**Final code, all 34 scenarios:**
- **MySQL 5.7:** 34/34 small, 34/34 large;
- **MariaDB 10.11.19:** 34/34 small, 34/34 large, plus 34/34 with `innodb_snapshot_isolation = ON` (pre-final code; no "Record has changed" error).

**Pre-Phase-1 code (`git archive HEAD`), same scenarios:** 19/34 on both engines.

**Phase 1 scenarios (S1–S9, S3b):** all pass.
- S5 now expects the **D21 refusal**: material deleted first, then a mirror insert → refused, 0 mirrors, 0 `add_mirror` audit rows.
- **S5b (new):** mirror inserted first, then the material deleted → the mirror remains, as D18 requires.

**Phase 1B scenarios:**

| # | Scenario (first → second) | Pre-Phase-1 code | Phase 1B code (both engines, both fixtures) |
|---|---|---|---|
| G1 | creation in the group → group delete | ok | ok; the delete **restarts once** (the new material joined after discovery) and covers it; invariants hold |
| G2 | group delete → creation in the group | ok | ok; the creation gets 404 (group gone); invariants hold |
| G3 | move into the group → group delete | ok | ok, invariants hold |
| G4 | group delete → move into the group | ok | ok; the move is refused («خطأ في المجموعة المختارة») |
| G5 | single delete in the group → group delete | **deadlock**: group delete failed | ok |
| G6 | group delete → single delete in the group | **deadlock**: group delete failed | ok |
| D1 | creation in the series → detach | ok | ok; the detach restarts once and covers the new material |
| D2 | detach → creation in the series | ok | ok; the new material gets group 0 |
| D3 | move into the series → detach | ok | ok |
| D4 | detach → move into the series/group | **deadlock**: detach failed | ok; the move is refused |
| R1 | creation in the group → group re-arrange | ok | ok, weights exact |
| R2 | move a listed material out → group re-arrange | ok | ok; the moved one is not written |
| R3 | group re-arrange → delete a listed material | **deadlock**: re-arrange failed | ok |
| R4 | creation in the series → series re-arrange | ok | ok |
| R5 | series re-arrange → move a listed material out | **deadlock**: re-arrange failed | ok |
| R6 | delete a listed material → series re-arrange | **deadlock**: re-arrange failed | ok |
| P1 | creation → repair | ok | ok; restart once; counters equal the rows |
| P2 | repair → creation | ok | ok; counters equal the rows |
| P3 | move (author 8 → 7) → repair | ok | ok; restart once; counters exact |
| P4 | repair → single delete | **deadlock**: repair failed (counters left wrong) | ok; counters exact |
| P5 | repair → move | **deadlock**: repair failed | ok; counters exact |
| F1 | forced deadlock, group delete as victim | — | retried (2 attempts); one deletion, one `del_group` audit row |
| S7, S7b | forced deadlocks (mirror insert, single delete) | single delete failed | retried; exact rows and audit |

**Retries in the final runs (attempts > 1):**
- only the forced deadlocks (S7, S7b, F1);
- the expected target-set restarts (G1, D1, P1, P3).

There were no other retries and no lock-wait timeouts. Owner-required cases not yet testable (bulk mirror, bulk deletion, family membership) remain scheduled for their phases (§14.3).

### 19.8 Performance and contention (large fixture; median of 3 uncontended runs; lock hold = first locking statement → commit)

| Operation | MariaDB: before → after | MySQL 5.7: before → after |
|---|---|---|
| Group delete (5,000 materials, 2 series) | 403 / 398 → 415 / 348 ms | 571 / 566 → 535 / 479 ms |
| Series detach (3,000 materials) | 354 / 347 → 310 / 259 ms | 494 / 487 → 369 / 315 ms |
| Group re-arrange (2,000 submitted) | 1,644 / 1,637 → 1,652 / 1,617 ms | 2,583 / 2,576 → 3,102 / 3,059 ms |
| Series re-arrange (3,000 submitted) | 2,370 / 2,363 → 2,405 / 2,362 ms | 4,161 / 4,154 → 3,905 / 3,856 ms |
| Author repair (author with 5,000+ materials) | 542 / 536 → 259 / 211 ms | 649 / 644 → 386 / 299 ms |

**Contention.** Each operation was paused 2 s after its first material write, and an **unrelated** single deletion ran meanwhile (another group, series and author):

| Operation | Unrelated deletion latency, before | After |
|---|---|---|
| Group delete | **1,993 ms** (MariaDB) / **2,045 ms** (MySQL) | 22 / 26 ms |
| Series detach | **1,894 / 1,958 ms** | 21 / 28 ms |
| Author repair | **2,068 / 2,235 ms** | 22 / 26 ms |
| Re-arrange (both) | 17–22 ms | 21–27 ms (unchanged: per-id writes) |

The old code locked every material row; the new code locks only its targets.

**Durations.**
- The re-arrange time is dominated by its per-id weight statements, which are the same as before. The MySQL group re-arrange varied between runs: over two measurement rounds, 1.9 s and 3.1 s new against 2.1 s and 2.6 s old. This is run-to-run noise around identical write statements; the new code adds one existence read and four lock statements.
- Repair is about twice as fast, with one scan instead of three per series.
- Group delete and detach are comparable or faster, and hold their locks for a shorter time.

### 19.9 Remaining risks, limitations and owner decisions (nothing decided by assumption)

1. **Architectural conflict: `RepairAllKhotabAuthorCountersAction` (the all-authors sweep) was NOT changed.**
   - It recounts and re-propagates the whole material table in one transaction.
   - Following the protocol would mean range-locking every material row (L1) before series, groups and authors. Material creation inserts its new row after it already holds its author lock, so such a sweep would deadlock with every concurrent creation by design.
   - Today it locks all authors first and then every material row through its unindexed updates (the reverse order). It can deadlock with item-first operations, and it has no retry.
   - Options for an owner decision:
     - (a) run it per author, as N protocol transactions (no longer one atomic sweep);
     - (b) run it only in a maintenance window;
     - (c) keep it as is.
2. **`UpdateKhotabSeriesAction` was not in the D20 list and was not changed.** A series edit that changes its group rewrites the group of every material of the series. It locks the series only, then runs `UPDATE … WHERE ser_id = ?`, which locks every scanned material row; it never locks the old or new group. It is therefore a membership writer outside the invariant of §19.2(4): a concurrent group deletion cannot see it coming. Recommendation: bring it under D20 (owner decision).
3. **Missing authors (investigated; current behaviour unchanged).**
   - **Local data:** 2 materials with `author IS NULL` (2 mirrors); no material with a deleted author id. 4 series and 1 group reference a missing author. Production is **[P]**.
   - **Behaviour:**
     - creation and move require an existing author;
     - deleting an author is refused while materials exist, so a dangling id can only come from outside Laravel;
     - counter updates on a missing author change nothing;
     - repair only reaches existing authors.
   - **Duplicate detection:** the mirror guard uses OLD's `(int) (author ?? 0)` coercion. NULL-author materials are compared with `author = 0` materials, so there are none, and duplicates among NULL-author materials are never detected. That is an existing rule gap, not a race. For a deleted author id, the scope is that id.
   - **Concurrency:** there is no author row to lock, so serialization holds **per material** (L1) only. Two different materials of the same missing author are not serialized; a lock on a missing row is a gap lock and does not serialize.
   - **A safe fix needs a new business decision:**
     - treat NULL as its own scope;
     - refuse mirrors on materials without an existing author;
     - or serialize missing-author scopes with named locks (`GET_LOCK`), which would be a different locking strategy.
4. **D21 scope.** `MoveKhotabMirrorAction` (missing target) and `InsertAnasheedMirrorAction` can still create orphan mirrors (§19.5). Extending D21 to them is an owner decision.
5. **Optimizer dependence**, mitigated: point statements up to 50 ids and ascending chunks of 500 (§19.4). Above 50 ids, the material-table range plan was verified on 105k rows. Production has about 292k material rows, but its plans and the IN-conversion setting are **[P]**.
6. **Gap locks.** A target that vanished between discovery and locking takes a short gap lock on its primary-key gap. That can briefly delay a concurrent insert, and any resulting deadlock is retried.
7. **Discovery and verification scans.** Each set-based round reads the container's materials twice, without locks, because there is no `group_id` / `ser_id` index. That cost is included in §19.8. An index would remove it, but needs separate owner approval.
8. **Legacy and external writers** do not follow the protocol, and the invariant of §19.2(4) cannot cover them.

**Production-readiness items, kept open (unchanged by Phase 1B):**
- OLD AdminCP and other external writers;
- production indexes on `ser_id` / `group_id`, and the IN-conversion setting;
- production `innodb_snapshot_isolation`;
- database permissions for the future family-table migration;
- HTTP-level concurrency verification.

### 19.10 Supersedes

§18.1 described the protocol as «one locking read per level». Phase 1B replaces this with the point / chunk rule (§19.2(3)). §18.4's «mirror for a deleted material kept for parity» is replaced by D21 (§19.5).

### 19.11 GRX untouched

The runtime checksums are identical to the recorded state:
- `CategoryDownItemsController.php` `7524f09c…`;
- `KhotabGrxExport.php` `70a64a32…`;
- `KhotabGrxText.php` `18e07723…`;
- `KhotabGrxLink.php` `0773e83e…`;
- `KhotabGrxDiagnostics.php` `7acfeffa…`.

The GRX tests pass within `tests/Feature/Content`.

### 19.12 Readiness for Phase 2

**Ready.** Every operation on the D20 list follows the protocol, and D21 is in place. All 34 concurrency scenarios pass on both engines, with both fixtures, with invariants verified. The regression suites are green.

Phase 2 (`KhotabMirrorWriter`, `KhotabItemDeletion`) can build on `withStableTargets()` and the point / chunk rule. Items 1–4 of §19.9 need owner decisions, but none of them blocks Phase 2.

---

## 20. Phase 1C implementation record — final locking foundation closure (D22, D23, D24, D25) (2026-11-28)

Authorized by the owner on 2026-11-28 for Phase 1C only.

- **Local only:** no schema, index, migration, family table, bulk feature or data change.
- **Local `olddb`:** only read, to copy the real Khotab tables into disposable databases.
- **Anasheed:** not modified.
- **GRX:** untouched (§20.9).
- **Git:** nothing staged or committed.

### 20.1 Changed files

| File | Change | SHA-256 |
|---|---|---|
| `app/Domain/Admin/Actions/Khotab/RepairAllKhotabAuthorCountersAction.php` | **D22**: rewritten. Phase 1 runs the per-author repair, one protocol transaction per author; phase 2 recounts stale groups under the group locks. Includes the time budget, resumable progress, and accurate failed and unprocessed reporting. | `03a784c96f26648dc9c90f6dac3429a6feb83f14a8e5a9a99c3c717d8294968b` |
| `app/Domain/Admin/Http/Controllers/KhotabMainAdminController.php` | **D22**: budget from config; resumes an unfinished sweep from the session (same admin session, within 1 hour); three exact messages | `1bdae64faf6d2bb5d886e9c88fd37f86d27a2ea85a1b11d4771c8e652f611ca0` |
| `config/admin_khotab.php` | **D22**: `repair_sweep_budget_seconds` (env `KHOTAB_REPAIR_SWEEP_BUDGET`, default 25) | `0214316f859569d81c69bd6761ba4c7f0468733f5f4d57137a9b14a7b22b3e30` |
| `app/Domain/Admin/Actions/Khotab/UpdateKhotabSeriesAction.php` | **D23**: set-based protocol (materials → series → old and new group) | `9936b2d421744ef49bdd7d425d75b0e76c406722b3330cc659875596afb5549e` |
| `app/Domain/Admin/Actions/Mirrors/MoveKhotabMirrorAction.php` | **D25**: destination revalidated under its lock | `e0cb52cc4c9971a8a97cba82b5ac8722bdc2782b2d725b636fabf0719ac1c2eb` |
| `app/Domain/Admin/Actions/Mirrors/KhotabMirrorTargetMissing.php` | **D25**: move-specific message (the D21 add message is unchanged) | `28ae1952a39213a818b4e578891d922580c1759392324ed7ae36126cc62442e5` |
| `app/Domain/Admin/Http/Controllers/KhotabMirrorController.php` | **D25**: on refusal, redirect to the mirror lookup with the error; the mirror stays picked | `6f72ad078727fa57e6a7d9145faa70190be97ee28570bb5491faee08090b9ece` |
| `tests/Feature/Admin/KhotabLockProtocolPhase1cTest.php` | **new**, 12 tests (§20.6) | `c8ee8fed14ca42e05395f76557797bd1424b554966f8d175d499eb73658476db` |

**Unchanged since Phase 1B**, with the same checksums as §19.1:
- `KhotabLockProtocol.php`;
- `DeleteKhotabGroupAction.php`, `DetachKhotabSeriesAction.php`, `RepairKhotabAuthorCountersAction.php`;
- `InsertKhotabMirrorAction.php`;
- the Phase 1 actions.

### 20.2 D22 — all-authors counter repair, per-author atomicity

- **Phase 1:** each author, in ascending id order, gets the **same** verified per-author repair as «صيانة العدادات» (`RepairKhotabAuthorCountersAction::repair()`), in its own `withStableTargets()` transaction. Its writes and its `repair_counts` audit row (marked `sweep`, with the same contents as before) commit together. A failure (any exception) is logged, recorded as failed, and the next author is processed.
- **Phase 2:** groups whose stored count differs from their materials are found with one plain grouped read. They are then recounted per author, under the groups' locks (L3), and written only if still different, with an audit row marked `final_group_count`. This keeps the existing rule that a group is counted after every series has placed its items. A plain per-author sweep in id order would reintroduce OLD's stale count in that corner, so phase 2 is required.
- **Atomicity change (documented, approved):**
  - **before:** one transaction for the whole sweep — all or nothing, but every author and every material row locked for the full run (37 s locally), and outside the canonical lock order;
  - **now:** one transaction per author. A failure or an interruption leaves every finished author repaired and the rest untouched. Every step is idempotent, so a re-run or a resume is safe.
- **Time budget:** `admin_khotab.repair_sweep_budget_seconds`, default 25, env `KHOTAB_REPAIR_SWEEP_BUDGET`.
  - It is checked between two authors, and each request processes at least one author.
  - An unfinished request stores its progress in the admin's session. The next click on «إصلاح العدادات» resumes after the last finished author, provided the progress is less than an hour old; otherwise the sweep starts again from the first author.
  - `ignore_user_abort` and `set_time_limit(0)` are kept as before.
- **Reporting:**
  - complete with no failure: the same message as before, «تم إصلاح العدادات: …»;
  - complete with failures: «اكتمل المرور على جميع الدعاة لكن الإصلاح لم ينجح بالكامل: … — تعذّر إصلاح عدادات N داعية (#…). أعد «إصلاح العدادات» لإعادة المحاولة.»;
  - unfinished: «لم يكتمل إصلاح العدادات بعد: عولج X من Y داعية … اضغط «إصلاح العدادات» مرة أخرى للمتابعة من حيث توقف.»

  Complete success is never reported while an author failed or was not processed.
- **Unchanged:** permissions (`khotab.editauthor`, checked once per request), the counter rules, and the summary keys.
- **Two metric and audit differences** (documented, measured on real data):
  - `groups_changed` counts the groups written with a different value in either phase: 46 instead of the old sweep's 44 on the real copy. Two groups were written in phase 1 and then returned to their stored value in phase 2.
  - Phase 2 adds `final_group_count` audit rows: 188 rows instead of 180 on the real copy, 8 phase-2 rows.

**Real-data verification.** A disposable copy of the real `nuke_islamic_authors`, `_series`, `_groups` and `_khotab` tables was made: 736 authors, 14,548 series, 327 groups, 292,592 materials, copied from local `olddb`, which was only read. Each run started from a fresh copy.

| Run | MySQL 5.7 | MariaDB 10.11.19 | Result |
|---|---|---|---|
| Old sweep (one transaction) | 37.0 s; all locks held 37.0 s; 44 MB | 14.7 s; locks held 14.7 s; 44 MB | reference state |
| New, one call | **488 s**; longest lock hold per author about 70 ms; 744 transactions; 50 MB | **438 s**; about 73 ms; 48 MB | **state identical to the old sweep** (checksums of every author counter, series and group count, and every material's series, group and channel); `failed = []` |
| New, 25 s budget | 17 calls, 488 s in total | 17 calls, 442 s | identical state |
| New with the production index `(ser_id, hidden)` added to the copy (MySQL) | 341 s; **12 calls** at 25 s | — | identical state |

**Execution environment (D22 requirement).**
- **Safe:** each request stays within its budget plus one author (about 29 s at most observed). Memory is about 50 MB. No request holds locks for longer than one author's transaction.
- **Performance regression in duration:** a full repair now takes about 5–8 minutes in total (about 12–17 clicks at the default budget) instead of one click of 15–37 s. The cause is that each author's discovery and verification read the materials of its series without an index on `group_id`, and locally without one on `ser_id` (production has `idx_ser_id_hidden`, which reduced 488 s to 341 s here).
- **Option within existing configuration:** a larger budget, if the production web-server and proxy timeouts allow it, reduces the number of clicks. The timeouts are **[P]**.
- **Conclusion:** no blocker; the approach is safe in the existing environment. The longer duration is an **owner decision** (§20.8).

### 20.3 D23 — series edit in the protocol

`UpdateKhotabSeriesAction`:
- **Branches 1 and 3** (the group changes / no group with a channel cascade) write the series' materials:
  - the materials are discovered outside the transaction;
  - locked by primary key (L1), then the series (L2), then **the group it leaves and the group it joins** (L3, only when the group changes);
  - re-read after the locks (a material that joined restarts the round);
  - written by primary key.
- **Branch 2** (the group stays) takes the series lock only.
- **OLD's group lookup** (`id = posted AND author_id = series.author_id AND vedio = series.vedio`) now reads the locked row. A missing or foreign group still means «بدون مجموعة», exactly as OLD; that is what happens when a concurrent deletion removed the posted group (U5).
- **Unchanged:** branches, values, the unknown-channel refusal, the return value, and the audit row (`item_rows` counts the same changed rows).
- **The container-membership invariant of §19.2(4) now holds** for every Laravel writer that changes a group's materials or series: creation, move, delete, detach, group delete, series edit and repair.

### 20.4 D25 — no mirror moved onto a missing material

`MoveKhotabMirrorAction`:
- **Order:** lock the mirror (L0), then both parents ascending (L1).
- **Missing destination:** `KhotabMirrorTargetMissing` with «لم يتم نقل الوصلة البديلة: المادة #N لم تعد موجودة (ربما حُذفت للتو)، وبقيت الوصلة في مادتها الأصلية.». The mirror keeps its material, no counter changes, and no `move_mirror` row is written. The controller redirects to the mirror lookup, and the mirror stays picked.
- **Unchanged:** an orphan mirror (missing source) can still be moved onto a real material; permissions (`khotab.editmirror` on both sections) and the absence of a duplicate check, as in OLD.
- **Anasheed deferred:** `InsertAnasheedMirrorAction` is unchanged, as decided.

### 20.5 Lock acquisition order for large primary-key lists — guarantees, limitations, evidence

- **Guarantee relied on.** InnoDB takes a row lock when the access method reads the row. For a PRIMARY-key **range** read, rows are read, and therefore locked, in ascending key order. The protocol sends sorted ids, one per statement up to 50 ids, otherwise in chunks of 500.
- **Empirical test (not EXPLAIN).**
  - **Setup:** two processes, 150 transactions each, repeatedly lock two id sets of 2,000 rows that share 1,500 rows, submitted in different orders, then hold them. A deadlock is possible only if the two acquisition orders are inconsistent.
  - **Results:**

| Mode | MySQL 5.7 | MariaDB 10.11.19, snapshot isolation OFF | MariaDB, snapshot isolation ON |
|---|---|---|---|
| Protocol (sorted, 500-id chunks, ORDER BY id) | 0 deadlocks / 300 | **0 / 300** | **0 / 300** |
| One IN statement of 2,000 ids, ORDER BY id | 0 / 300 | **136 / 300 deadlocks** | **128 / 300 deadlocks** |
| One IN statement, both lists descending, no ORDER BY | 0 / 300 | 0 / 300 | 0 / 300 |

- **What the results show:**
  - **MySQL 5.7** sorts IN-list values for its range access, so it locks ascending even for one large unsorted list.
  - **MariaDB 10.11.19** converts IN lists of ≥ 1000 values (`in_predicate_conversion_threshold`) into a materialized table joined `eq_ref` on PRIMARY. The lock order then follows that table, not ORDER BY: two such statements over overlapping sets **deadlock** (136 / 300). The two all-descending lists did not deadlock because both used the same order, which confirms that consistency of order is what matters.
  - The protocol's sorted chunks below the threshold showed no deadlock on either engine.
- **Limitations (documented):**
  - The guarantee depends on the range or `const` access path. Small tables can be planned as full PRIMARY index scans, which still read ascending but lock **extra** rows; point statements up to 50 ids remove that risk for short lists.
  - The conversion threshold is a server setting (default 1000), and production's value is **[P]**.
  - A chunked lock is ascending within and across chunks, but not one atomic statement; this is harmless because the order is still ascending.
  - Ids that vanished between discovery and locking take short gap locks.
  - Writers outside Laravel are not covered.

### 20.6 Tests and regression (final code)

**New Phase 1C feature tests (12):**
- series edit: all branches, lock order, no material or group locks in branch 2, the channel refusal, the restart on a joining material;
- mirror move to a deleted material, both the action and the controller;
- sweep: one-author slices give exactly the state and audit of one uninterrupted sweep; a failed author is reported and never shown as success; session resume until success; the phase-2 corner with its `final_group_count` row.

**The existing sweep tests pass unchanged.** These are `KhotabMainPanelParityTest`:
- every author repaired once, with audit rows `[7, 8, 9]`;
- the state equals the per-author run in id order;
- a group counted after every series has placed its items.

| Suite | Result |
|---|---|
| `tests/Feature/Admin` (full) | 1,585 tests: **1,572 passed, 13 skipped, 0 failed** |
| `tests/Feature/Content` (incl. GRX) | 1,816 passed, 1 skipped |
| `tests/Feature/Anasheed` + `tests/Unit` | 128 / 128 |
| PHPStan | 0 errors |
| Pint (`app`, `tests`, `config`) | passed |

### 20.7 Concurrency matrix (final code; real actions in parallel processes; disposable databases)

**Environment:** MySQL 5.7.44, and MariaDB **10.11.19** with `innodb_snapshot_isolation` OFF and ON. REPEATABLE READ; production-form triggers; `fk_khotab_category` CASCADE.

**Fixtures:** small; and large (group 30 with 5,000 materials, plus 100,000 filler materials).

**Invariants checked after every scenario:**
- no material or series referencing a missing group;
- no material referencing a missing series;
- every material in its series' group;
- no orphan mirror except where D18 expects one;
- counters equal to the real rows, where relevant (every author, series and group for the sweep scenarios);
- the expected audit rows.

**Scenarios (49):**
- **Phase 1** (12): S1–S9, S3b, S5 (D21), S5b.
- **Phase 1B** (22): G1–G6, D1–D4, R1–R6, P1–P5, F1.
- **Phase 1C** (15):
  - U1–U8 (series edit):
    - U1: creation in the series, then edit (restart);
    - U2: edit, then creation (the new material follows the new group);
    - U3: move into the series, then edit;
    - U4: edit into a group, then deletion of that group (restart, and the series detached);
    - U5: group deletion, then an edit into it («بدون مجموعة»);
    - U6: detach, then edit;
    - U7: single deletion, then edit;
    - U8: edit, then re-arrange of the group it left;
  - V1 / V2 (mirror move against material deletion, both orders: refused / the mirror stays per D18);
  - W1–W5 (sweep with a concurrent creation, move, deletion, sliced sweep with a series edit, and a forced deadlock inside the sweep, retried, with exactly one audit row for the author).

| Configuration | Small fixture | Large fixture |
|---|---|---|
| MySQL 5.7, final code | **49 / 49** | **49 / 49** |
| MariaDB 10.11.19, snapshot isolation OFF | **49 / 49** | **49 / 49** |
| MariaDB 10.11.19, snapshot isolation ON | **49 / 49** | **49 / 49** |
| Pre-Phase-1 code (`git archive HEAD`), MySQL and MariaDB OFF | 28 / 49 | — |

**Pre-Phase-1 failures:**
- deadlock errors (S3b, S7b, S8, G5, G6, D4, R3, R5, R6, P4, P5, U4, U7);
- duplicates (S1, S2, S4);
- orphans (S5, V1);
- the creation deadlock hidden by a retry (S6);
- the old sweep leaving 2 stale group counts beside a series edit (W4);
- W5.

**Retries in the final runs (attempts > 1):** only the forced deadlocks (S7, S7b, F1, W5) and the expected target-set restarts (G1, D1, P1, P3, U1, U4). The sweeps report one transaction per author, plus restarts. There were no other retries and no lock-wait timeouts.

**Contention, large fixture.** An unrelated single deletion (another group, series and author) ran while each operation held its locks for 2 s:

| Operation | Unrelated deletion, before (MariaDB / MySQL) | After (MariaDB / MySQL) |
|---|---|---|
| Series edit (D23) | **1,869 / 2,091 ms** | 21 / 24 ms |
| Group delete | 1,911 / 58 ms (MySQL run not blocked this time; blocked 2,045 ms in Phase 1B) | 19 / 29 ms |
| Series detach | 1,969 / 2,008 ms | 19 / 20 ms |
| Repair (per author) | 2,103 / 2,242 ms | 26 / 23 ms |
| Re-arrange (group, series) | 17–191 ms | 21–33 ms |

**Durations, uncontended, before → after:**
- MariaDB: series edit 322 → 296 ms; group delete 425 → 391; detach 364 → 307; repair 685 → 261; re-arrange group / series 1,919 → 1,872 / 3,475 → 2,557.
- MySQL: series edit 539 → 483 ms; group delete 743 → 525; detach 622 → 438; repair 661 → 357; re-arrange 2,269 → 1,787 / 2,776 → 2,732.
- Peak memory: 28–32 MB.

### 20.8 Intentional behaviour changes, limitations and deferred issues

**Intentional behaviour changes (approved):**
- **D22:** per-author atomicity; resumable sweep; new messages for incomplete or failed runs; phase-2 audit rows; the `groups_changed` semantics; a full repair takes several requests.
- **D25:** refusal of a move onto a missing material, with the new message.
- **D23:** a concurrent deletion of the posted group now consistently leads to OLD's «بدون مجموعة» branch.

**Owner decisions:**
1. **D22 duration:** about 5–8 minutes and about 12–17 clicks for a full repair at the default 25 s budget, against one click of 15–37 s before, measured on the real data copy. Options:
   - accept;
   - raise `KHOTAB_REPAIR_SWEEP_BUDGET` to the production timeouts **[P]**;
   - later, a shared discovery read per request or a `group_id` index (needs separate approval).

**Deferred (documented, not in scope):**
- the Anasheed orphan-mirror path (`InsertAnasheedMirrorAction`);
- existing orphan mirrors (D18);
- **D24:** missing / NULL-author limitations, behaviour preserved (§19.9 item 3).

**Production-readiness items, still open:**
- OLD AdminCP and external writers (outside the protocol);
- production indexes on `ser_id` / `group_id`, and `in_predicate_conversion_threshold`;
- production `innodb_snapshot_isolation`;
- production web-server / PHP-FPM / proxy timeouts (for the D22 budget);
- database permissions for the future family-table migration;
- HTTP-level concurrency verification.

**Not found:** no new blocker affecting data integrity or the Material Family design.

### 20.9 GRX untouched

The runtime checksums are identical to the recorded state:
- `CategoryDownItemsController.php` `7524f09c…`;
- `KhotabGrxExport.php` `70a64a32…`;
- `KhotabGrxText.php` `18e07723…`;
- `KhotabGrxLink.php` `0773e83e…`;
- `KhotabGrxDiagnostics.php` `7acfeffa…`.

### 20.10 Disposable environment

The databases (`p1_disp`, `p1_real`, `p1_lock`), the restricted user, the MariaDB container, the baseline copy (including its temporary `.env`) and the credential files were removed after the runs. The local `olddb` row count was unchanged (292,592).

### 20.11 Phase 2 readiness

**Ready.** The locking foundation is closed:
- every Laravel writer of the Khotab container membership follows the protocol;
- the orphan-mirror paths for Khotab are closed;
- the sweep is per author;
- all 49 scenarios pass on MySQL 5.7 and MariaDB 10.11.19 (snapshot isolation OFF and ON), on both fixtures;
- all regression suites are green.

The open items are owner decisions or production-readiness checks, and none of them blocks Phase 2.

### 20.12 Owner acceptance (2026-11-28)

The owner accepted the Phase 1C results and closed the Locking Foundation phase. D1–D25 remain binding.

**All-authors counter repair (D22):** the per-author transactional approach and its current duration are accepted, subject to a **mandatory pre-release UX task**. It is not implemented in Phase 2:
- one explicit admin action, then automatic sequential requests, replacing the repeated manual clicks;
- accurate progress: processed, remaining and failed authors, and the current execution status;
- the existing per-request time budget and resumable execution preserved;
- overlapping requests and accidental duplicate execution prevented;
- safe resumption after an interruption or session expiry, with a clear message when resumption is no longer possible;
- success never reported before the complete operation has finished successfully;
- authorization, CSRF protection and audit consistency preserved;
- no new background workers, queues or infrastructure.

**Performance:** counter-repair optimization is deferred until the production indexes and query plans are verified. No server timeout, database index or production configuration is changed.

---

## 21. Phase 2 implementation record — Material Family schema and models (2026-11-28)

**Scope (owner authorization, 2026-11-28):**
- the two Material Family tables;
- their models and relationships;
- the membership integrity constraints;
- the material identity verification;
- factories and test fixtures;
- non-destructive rollback safeguards.

**Not in scope, and not done:**
- family creation in the existing creation actions;
- mirror forms, family panels and bulk operations;
- the counter-repair UX;
- Phase 3.

**Safety:** no historical data is touched, no backfill or reconstruction is done, and no existing material or mirror is changed. The new tables are empty outside test fixtures, and migrations ran only against disposable local databases.

### 21.1 Changed files (final SHA-256)

All are new files except `MainSchema.php`, where two fixture methods were added.

| File | SHA-256 |
|---|---|
| `database/migrations/2026_11_28_100000_create_khotab_material_family_tables.php` (new) | `0dd3fa07a71cc48c7d6c398b05c2f622bb61b1c5958328e268807434a8838c8a` |
| `app/Domain/Admin/Models/KhotabMaterialFamily.php` (new) | `e7c72b02afcf2d918d003fdcb166b898a667bce54d863363df845971780eda62` |
| `app/Domain/Admin/Models/KhotabMaterialFamilyMember.php` (new) | `5cec8b5abe38164cd0a4cfa687cac9aa88f40e903c88edc03e19d6a84b5546f8` |
| `database/factories/KhotabMaterialFamilyFactory.php` (new) | `3875d27648039f4ba0bc39f39513d21af8b42776f86ecc1d4cea8094868e3551` |
| `database/factories/KhotabMaterialFamilyMemberFactory.php` (new) | `b28d6589d775d06c20832fefdd7898e42078f7d1d686111fc68ea7947f2951b1` |
| `tests/Support/Fixtures/MainSchema.php` (modified: `khotabMaterialFamilies()`, `khotabMaterialFamilyMembers()`) | `91183661387494229b670baea3dca0dbf0269cfa09556ba25678512e91a42798` |
| `tests/Feature/Admin/KhotabMaterialFamilySchemaTest.php` (new, 10 tests) | `a610a6de7ec118edb4e91d78400ff61fcdb148bb91532a680d1f5bd1c60ea991` |
| `tests/Feature/Admin/KhotabMaterialFamilyModelTest.php` (new, 16 tests) | `75aba0fc4d95a0b138966f0458b427120bfb77fe11ce0ec919e91b63c9762527` |

Every other file in the working tree is unchanged: each pre-existing modified or untracked file matches its checksum from before Phase 2. That includes all Phase 1, 1B and 1C files, this design doc's earlier sections, and every Anasheed file. No existing model was modified, including `KhotabItem`.

### 21.2 Final table definitions

The DDL as created by the migration. `SHOW CREATE TABLE` is byte-identical on MySQL 5.7.44 and MariaDB 10.11.19:

```sql
CREATE TABLE `khotab_material_families` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `primary_khotab_id` bigint(20) unsigned NOT NULL,
  `created_by_admin_id` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_kmf_primary` (`primary_khotab_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `khotab_material_family_members` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `family_id` bigint(20) unsigned NOT NULL,
  `khotab_id` bigint(20) unsigned NOT NULL,
  `position` tinyint(3) unsigned NOT NULL,
  `material_time` int(10) unsigned NOT NULL,
  `author_id_at_creation` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_kmfm_khotab` (`khotab_id`),
  UNIQUE KEY `uq_kmfm_family_position` (`family_id`,`position`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

**Column widths and constraints:**
- `khotab_id` and `primary_khotab_id` match `nuke_islamic_khotab.id`, which is `bigint(6) unsigned` locally.
- `created_by_admin_id` matches `admin_audit_log.actor_admin_id`.
- Every column is NOT NULL with no default, so a writer must supply every value.
- There are no foreign keys from or to these tables (`information_schema` check), and therefore no cascade.
- Timestamps are integer unix values, as in `admin_audit_log`.
- `material_time` is `nuke_islamic_khotab.time` at creation (§3.3).

**Migration behaviour:**
- **One migration creates both tables.** That lets its `down()` check both before dropping either; two separate migrations could not guarantee that.
- **`up()` and `down()` return early under `runningUnitTests()`,** like the audit migration, because the test runner's `main` is a real database.
- **A failed second `CREATE` is undone:** the first table, just created and proven empty, is dropped again, so no half-schema remains and a retry starts clean.
- **A pre-existing table of either name fails loudly** and is never touched.

### 21.3 Models, relationships and integrity guarantees

The models are `App\Domain\Admin\Models\KhotabMaterialFamily` and `KhotabMaterialFamilyMember`, both on `main` with `$timestamps = false`. They live in the Admin domain because the architecture rule forbids Content from depending on Admin, and only Admin features create or read families. `KhotabItem` is deliberately not given a relation in this phase.

**Relationships:**

| Relationship | Meaning |
|---|---|
| `KhotabMaterialFamily::members()` | `HasMany`, ordered by `position`. Raw rows, **unverified**. |
| `KhotabMaterialFamily::primaryMember()` | `HasOne` for position 0. Unverified. |
| `KhotabMaterialFamily::createdBy()` | `BelongsTo AdminUser` (`created_by_admin_id`). |
| `KhotabMaterialFamily::verifiedMembers()` | The members passing the identity guard, in position order, with `material` eager-loaded. **The only member list readers may display, target or delete.** |
| `KhotabMaterialFamilyMember::family()` | `BelongsTo` the family. |
| `KhotabMaterialFamilyMember::material()` | `BelongsTo KhotabItem` by id. Raw and **unverified**: after an id reuse it returns the unrelated material (tested). |
| `scopeVerified()` | Correlated `EXISTS (… nuke_islamic_khotab.id = khotab_id AND time = material_time)`. Composes with any other constraint. |
| `matches(?KhotabItem)` | True only for that material with its creation identity. A NULL `time`, a different id or an unsaved model is never a match. |
| `verifiedMaterial()` | The current material if it passes the guard, otherwise null. |
| `forMaterial(KhotabItem)` | The material's valid membership, or null: no row (every historical material) or an identity mismatch. |

**Guarantees, each tested in SQLite and on both engines:**
- A material belongs to at most one family (`uq_kmfm_khotab`, error 1062).
- There is one member per position within a family (`uq_kmfm_family_position`, error 1062).
- `position` is 0–255: strict mode rejects 256 (error 1264).
- `material_time` is never negative, NULL or omitted (errors 1264, 1048, 1364).
- Rejected writes leave no row.
- **External deletion:** a member whose material was deleted outside Laravel is ignored. The row is kept as it is, with no repair and no deletion (D13).
- **Reused id:** a reused id with a different `time` is not a member.
- **Singleton family:** a family with one remaining valid member reads as a one-member family and is kept (D2).
- **All members invalid:** the family reads as empty and is not removed by a reader. Removing empty families is a write-path task for Phase 3 and later.
- **No cascade either way:** deleting a material or a family row deletes nothing else.
- **`KhotabItem` unchanged:** loading and serialising a material is not affected.
- **Factory:** `KhotabMaterialFamily::factory()->forMaterials(...)` builds a family as creation will: positions 0..n contiguous, each material's own `time` and current author, and no write to `nuke_islamic_khotab`.

**Query plans** (EXPLAIN on both engines, 1,000 families and 2,000 members after `ANALYZE`):
- `forMaterial`: `const` on `uq_kmfm_khotab`.
- The verified family read: `ref` on `uq_kmfm_family_position`, then `eq_ref` on `nuke_islamic_khotab.PRIMARY`.

**Documented identity limitations** (§3.3, unchanged):
- A reused id whose new material was created in the **same second** as the original is indistinguishable. This is tested and asserted as a known limitation.
- A direct-SQL change of `time` is not detected.
- Production legacy writers are not verified **[P]**.

The guard only ever *ignores* a membership; it never grants or repairs one.

### 21.4 Migration and rollback tests

**SQLite** (`KhotabMaterialFamilySchemaTest`, which runs the migration's real `up()` and `down()` with the environment set to `local`):
- columns, types, nullability, defaults and indexes are identical to the fixtures;
- the only statements are create and drop on the two tables, with no foreign keys;
- both methods do nothing under unit tests;
- `down()` refuses when there are family rows only, member rows only, or both, and then drops **neither** table and changes no row;
- empty tables are dropped, and an already-dropped schema is a no-op;
- `up` → `down` → `up` round-trips;
- after a failed second `CREATE`, no half-schema remains, the conflicting table is untouched, and a retry succeeds;
- a pre-existing families table fails loudly and is kept.

**Real engines** (`engine.php`, 35 checks per run; disposable `p2_disp`; current code; migrations through artisan with `--database=main`):

| Engine | Result |
|---|---|
| MySQL 5.7.44 | 35 / 35 |
| MariaDB 10.11.19, `innodb_snapshot_isolation` OFF | 35 / 35 |
| MariaDB 10.11.19, `innodb_snapshot_isolation` ON | 35 / 35 |

The 35 checks cover:
- empty rollback, then migrate;
- the definitions of the 14 legacy tables are identical before and after (`SHOW CREATE TABLE` checksum);
- InnoDB and `utf8mb4_unicode_ci`;
- exact column types and indexes, and no foreign keys;
- the integrity errors listed above;
- the identity cases on the real join, and EXPLAIN;
- rollback refused in each of the three data cases, with rows byte-identical and the migration **still recorded**;
- empty rollback succeeds;
- conflicting-table cases in `up()`, with no half schema and nothing recorded;
- empty round trip;
- legacy definitions still unchanged;
- tables empty at the end, and strict session restored.

**Normal application rollback, and the previous release with the tables present** (`compat.sh`, on all three engine configurations):
- **Previous release:** git HEAD `8fc84f8`, exported with `git archive`, with its own `vendor` copy. It has no Phase 1–2 code.
- **Setup:** two families (3 and 2 members) on fresh fixtures.
- **Operations:** the same ten real admin operations ran on the previous release and on the Phase 2 tree: edit, mirror insert, two moves (one of a family member), deletion of a family member, series edit, series re-arrange, per-author repair, all-authors repair and group delete.

| | Previous release | Phase 2 tree |
|---|---|---|
| Operations succeeded | 10 / 10 | 10 / 10 |
| Family rows before → after | byte-identical | byte-identical |
| Resulting legacy state (materials, mirrors, series, groups, authors) | `db9eaec3…` | `db9eaec3…` (identical) |
| The member deleted by the code | an inert row, skipped by `verifiedMembers()` | the same |

- **The previous release's `migrate:rollback`:** it reports «Migration not found» and leaves the tables, the rows and the migration record in place. A code-only rollback therefore keeps the tables and their data.
- **The new `migrate:rollback` with rows present:** it is refused, and the rows and the record are unchanged.

### 21.5 Regression (final code)

**Full Pest suite** (every test directory, not only the Phase 1C subsets): 4,508 tests; **4,455 passed**, 52 skipped, **1 failed**. The 26 new family tests all pass.

**The one failure is pre-existing and environment-dependent:**
- **Test:** `DeploymentInstallerControllerTest` › «a rerun cannot change existing Laravel grants…» (line 223).
- **Cause:** `RoleSeeder` assigns `super-admin` to vBulletin users 1 and 16715 whenever the `vbulletin` connection is reachable. Locally it is reachable and user 16715 exists, so the test's precondition (`model_has_roles` empty) fails before the installer is called.
- **Not caused by Phase 2:** it fails identically with every Phase 2 file removed from the tree. The test, the seeder and the installer have no local changes, and none of them touches the family code.
- **Status:** documented and not fixed (out of scope).

**PHPStan** (level 5, whole project): 0 errors. **Pint** (whole project): passed.

### 21.6 Remaining risks and open decisions

**1. Rollback race window.** `down()` checks both tables and then drops them; between the two steps a concurrent writer could insert a row. MySQL DDL is not transactional.
- **Why it's acceptable now:** no Phase 2 production code writes families, and a schema rollback is a deliberate manual step (§15).
- **Owner's choice:** whether later phases need the drop run under `LOCK TABLES` or in a maintenance window.

**2. A failed second drop.** If the members drop succeeds and the families drop then fails (for example a lost connection), the empty families table remains, and the migration stays recorded because `down()` threw. Re-running the rollback completes it, and no data is at risk (both tables were proven empty).

**3. Identity limitations (§3.3).** Same-second id reuse, direct-SQL `time` changes and production external writers remain **[P]**. They are unchanged and documented.

**4. Production pre-checks** (§15), still open **[P]**:
- the application user's `CREATE`/`DROP` privilege on `main`;
- no tables with these names exist;
- `@@innodb_snapshot_isolation`;
- external Khotab writers.

**5. Before release:**
- Running the previous release's full test suite with the tables present is still a release item (§15, item 9). Phase 2 verified that release's real operations on real engines instead; its own tests use SQLite and never see `main`.
- The counter-repair UX is a mandatory pre-release task (§20.12).

**6. Phase 3 dependency.** `KhotabItem` has no `family` relation. Phase 3 should read through `KhotabMaterialFamilyMember::forMaterial()` and `verifiedMembers()`. Adding a relation to `KhotabItem`, if wanted, is a Phase 3 decision.

**7. Phase 3 locking.** The family-row lock (§3.2, §8.1 rule 6) and the empty-family cleanup (D2) are write-path concerns for Phase 3. They are not in this phase, and `KhotabLockProtocol` is unchanged.

**Not found:** no new blocker affecting data integrity or the Material Family design.

### 21.7 Historical data, GRX and Anasheed untouched

- **`olddb`:** only read, for `SHOW CREATE TABLE` of three tables and row counts. 292,592 materials (max id 298,784) and 426,052 mirrors, before and after, with the same content checksum over `id, time, author` (`1132539436`). No family table exists in `olddb`.
- **GRX runtime files:** identical (`7524f09c…`, `70a64a32…`, `18e07723…`, `0773e83e…`, `7acfeffa…`).
- **Anasheed:** no Anasheed file changed.
- **Production:** not accessed.
- **Git:** nothing staged or committed.

### 21.8 Disposable environment

- **Created:** `p2_disp` on the local MySQL 5.7 server, with a restricted `p2_user`; a MariaDB 10.11.19 container `w2a-p2-maria`; the git-HEAD copy with its temporary `.env`. Credentials were kept only in files and never printed.
- **Removed after the runs:** the database, the user, the container, the git-HEAD copy with its `.env`, and the credential files. Afterwards there is no `p2_*` database, no `p2_user` and no container.
- **Kept for reference:** the harness scripts and raw results, in the session scratchpad `p2/` (`engine.php`, `compat.sh`, `mig.php`, `boot.php`, `eng-*.jsonl`, `compat-*.txt`, `ddl-*.sql`).

### 21.9 Phase 3 readiness

**Ready:**
- the schema, models, identity guard, factories and fixtures exist;
- all checks pass on SQLite and on MySQL 5.7 and MariaDB 10.11.19 (snapshot isolation OFF and ON);
- rollback cannot silently drop data or leave a partial schema;
- the previous release runs unchanged with populated tables.

**Phase 3 will need:** the creation-flow integration, the family-row lock in the protocol, and the D1/D2 membership cleanup on single delete.

---

## 22. Phase 3 implementation record — family creation and membership lifecycle (2026-11-28)

**Owner acceptance of Phase 2 (2026-11-28):**
- The Phase 2 implementation and test results are accepted.
- The `DeploymentInstallerControllerTest` failure is acknowledged as a reproduced, pre-existing environment issue. It stays documented, and the test is neither modified nor suppressed.
- D26–D30 are approved (§0.2). D26 settles §21.6 item 1: no `LOCK TABLES` in the application, and any schema removal needs a maintenance window with writers stopped.

**Scope (Phase 3 only):**
- family creation in the three Multi-Author creation flows;
- the L5 family level in `KhotabLockProtocol`;
- membership cleanup in the single-material delete;
- verification that edit and move preserve membership.

**Not done:** the Shared Mirror Writer (D30), mirror forms, family panels, bulk operations, the counter-repair UX, any schema change, any backfill, and Phase 4.

### 22.1 Changed files (final SHA-256)

| File | Change | SHA-256 |
|---|---|---|
| `app/Domain/Admin/Support/KhotabLockProtocol.php` | modified: level L5 `FAMILIES`, `familyMembers()` | `79e46a4d6f53eaeee9e0b1f89d8f6b7562d0744557dc325c8c54e97471a90101` |
| `app/Domain/Admin/Actions/Khotab/KhotabMaterialFamilies.php` | new: `open`, `complete`, `discover`, `lock`, `leave`, `recordRemoval` | `939d96f717008f42bf36a48f279ee00fa319d48678319ba032e1bfb2a6919bda` |
| `app/Domain/Admin/Actions/Khotab/KhotabAdditionalAuthorCopies.php` | modified: `openFamily()`, `family_id` in the copies' audit, `complete()` after the copies | `fe2cda6203219d8bd55445e37a28059aa872c2ab04d0706ef31f5a1c7f077fc7` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabAuthorItemAction.php` | modified: open the family before the primary audit; pass it on | `c99f37699c25f466044a9de8a367189220ae4226fce6a9b044c91529ae3a134e` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabItemAction.php` | modified: the same | `285f85bd7c85efff4c0245123d74aeba1ce32271a4089c6074c7fa9de1adb647` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabSeriesItemAction.php` | modified: the same | `a1b9d931cb280b4f09e8b56a9670555c8382775592365eefbfb637e79f280554` |
| `app/Domain/Admin/Actions/Khotab/DeleteKhotabItemAction.php` | modified: discovery, L5, `leave()`, `family_id` / `del_family` audit | `8e1b7234d6b7b6cf96c5c76b8df1636eda0cbdb07e9b3e88c752883849f708fe` |
| `tests/Support/ContextualAdminHarness.php` | modified: the two family fixture tables | `1d796d355b6de93d250c429f1a6b96f51b5b40acd6b3cdffcf249d4758223117` |
| `tests/Support/MirrorAdminHarness.php` | modified: the two family fixture tables | `c9c27c337e26b944161febed4e1e01d013561c864e7c8f159b4ee8c3464641ff` |
| `tests/Feature/Admin/KhotabMultiAuthorCreationTest.php` | modified: one assertion now expects `add_family` and `family_id` (§10, intentional) | `6574f59f54ed34936148ed71d81eb3e6351e6d567416a5509e70b106879bfa72` |
| `tests/Feature/Admin/KhotabMaterialFamilyLifecycleTest.php` | new: 21 tests | `4e17b4c93041fd52a55505e090b4b813eb7aafc78b9ed7011b1fb42d52ab00f4` |

No other file changed: every other modified or untracked file in the working tree matches its pre-Phase-2 checksum. That includes `MoveKhotabItemAction`, `UpdateKhotabItemAction`, the Phase 2 models and migration, Anasheed and GRX.

### 22.2 Creation flow (author, group and series, single- and multi-author)

The flow runs in one `main` transaction (`KhotabAdditionalAuthorCopies::transaction`, never nested, three attempts):

1. **Locks:** series → group → authors (unchanged from Phase 1). The creation takes no L5 lock: it **inserts** its new family row, and that insert serializes the family's member set.
2. **Checks:** duplicate link, author selectability, authorization (unchanged).
3. **Primary:** the primary material, its counters and location counts (unchanged).
4. **Open the family (new; multi-author only):** `openFamily()` inserts the family row, with `primary_khotab_id`, the creating admin and `created_at`. A single-author submission writes nothing here.
5. **Primary audit:** the primary's `add_item` row, plus `family_id` for multi-author.
6. **Copies:** the copies, their counters and their `add_item` rows (each with `created_with` and `family_id`), as before.
7. **Complete the family (new; multi-author only), `complete()`:**
   - **(a) Read back** `id, time, author` of every new material from the persisted rows. The identity and author stored in the member rows are what was actually written. A row missing, or with a NULL `time`, is a programming error (`LogicException`) and rolls everything back.
   - **(b) D28 conflict check:** if any new id is already referenced by a member row (an old, invalid membership after an id reuse), the submission is refused. The refusal is a `ValidationException` on `additional_authors`: «… ما زال مسجّلًا في عائلة مواد قديمة غير صالحة. لم يُحفظ أي شيء — أعد الإرسال …». The whole transaction rolls back, the old row is never deleted or changed, and the new material is never attached.
   - **(c) Insert the members** in one statement: position 0 is the primary, then the copies in creation order (ascending author id), each with `material_time` and `author_id_at_creation` from (a). `uq_kmfm_khotab` is the backstop: a unique violation becomes the same refusal.
   - **(d) Audit:** one `add_family` row (`family`, id) with `primary`, `members` and `authors` (§10).
8. **Commit.** Images (post-commit, unchanged) follow, then the success message, the image warning and the redirects, all unchanged.

Any failure in steps 3–7 rolls back every material, counter, location count, family, member and audit row. This is tested by failure injection at a copy, the family row and the last member, in SQLite and through real deadlock retries.

**D28 on the real engines (FC9):**
- A stale member row on the id the next copy would receive was refused, and nothing changed: materials, audit, counters and the stale row are all identical.
- An immediate resubmission succeeded, because InnoDB does not reuse the consumed `AUTO_INCREMENT` values after a rollback. On SQLite the sequence *is* rolled back, so there the refusal repeats; the tests assert only the refusal.

### 22.3 Single-delete flow (`DeleteKhotabItemAction`)

1. **Discovery (outside the transaction):** `discover()`, a plain indexed `EXISTS` on `uq_kmfm_khotab` (query builder). It is stable for the transaction:
   - member rows are inserted only with a new material, in its creation transaction;
   - they are removed only by a delete of that material, which serializes on L1.
   - So no snapshot exists before the locks, and no gap lock is ever taken for a material without a membership.
2. **In the transaction (three attempts):**
   - **(a) Locks:** L1 material (now also reading `time`) → L2 series → L3 group → L4 author (unchanged).
   - **(b) L5 lock (new, only if discovered):** `familyMembers([id])`, which locks the member row by `khotab_id` (unique equality, a record lock), then the family row by primary key.
   - **(c) Writes:** OLD's writes, unchanged: the material delete, the group and series `count-1`, the author `-1`, and the location recounts (the first plain reads, after every lock).
   - **(d) Leave the family:** `leave()` removes the member row **only if** it is this material's verified membership (`khotab_id = id` and `material_time = time`). Then a consistent read counts the family's remaining member rows (of any kind), and the family row is deleted only when none is left.
   - **(e) Audit:** `del_item`, plus `family_id` when a verified membership was removed. If the family was removed, a `del_family` row (`family`, id, `item_id`) follows.
3. **Unchanged:**
   - only the requested material is deleted;
   - no other material, mirror, comment, file, counter or visibility flag is touched (D18 unchanged);
   - a material with no family produces exactly the same statements and audit row as before, plus `time` in its lock read.

**Why the count reads only after the locks.** While the operation holds the family row, the family's member set cannot change: creation inserts a *new* family, and every delete of a member takes that row. So two concurrent deletes of the last two members serialize on the family row. The second one's count, taken after the first commits, sees zero rows, and exactly one `del_family` is written (FC2).

### 22.4 Final lock acquisition order

```
L0 mirror rows → L1 material rows → L2 series → L3 groups → L4 authors
  → L5 Material Family: member rows by khotab_id (ascending, one statement each),
       then their family rows by primary key (ascending)
  (L6 location-count rows: written only after their owner row is locked)
```

- `KhotabLockProtocol::FAMILIES = 5`, entered through `familyMembers()`. Locking any level after L5 throws `LogicException`, and L5 after L1 and L4 is accepted (both tested).
- **Point locks only:** there is never a locking read on `family_id` (§8.1 rule 6, finding A16). Locks are taken only for discovered memberships, so there is no gap lock.
- **Unchanged:** every other level and the Phase 1–1C operations. The full 49-scenario matrix was re-run on the final code (§22.7).
- **The creation and the multi-material operations of later phases:** creation holds no L5 while waiting on L2–L4. The future bulk operations take L5 before L2–L4, as in §8.2. The cycle argument there is unaffected, because the single delete takes L5 last.

### 22.5 Lifecycle and integrity guarantees (each tested)

| Guarantee | Evidence |
|---|---|
| Single-author creation: no family, unchanged audit | SQLite ×3 flows; FC8 / FC9 counts |
| Multi-author creation: exactly one family, one membership per new material, positions 0..n, primary first, copies by ascending author, real persisted identity and author | SQLite ×3 flows; 11-member maximum; FC5, FC6, FC8 |
| Atomic with materials, counters and audit | Failure injection at a copy, the family and the last member; FC8 deadlock retry (one family, `add_item` ×3, `add_family` ×1) |
| Duplicate detection and authorization unchanged | SQLite: refusals write nothing (no family) |
| Deleting a copy removes only it and its membership; others' mirrors, flags and counters unchanged | SQLite (9); FC1 |
| Deleting the primary keeps a working family: `primary_khotab_id` kept, no promotion, found from any survivor, a reused primary id is not a member (D29) | SQLite (10, 20) |
| Singleton family kept; last legitimate membership removes the family (`del_family`) | SQLite (11, 12); FC2 (concurrent: exactly one removal) |
| Edit and move keep the member row, `material_time` and `author_id_at_creation`; display uses the current author | SQLite (13); FC3, FC4 (current author 7, creation author 8) |
| Historical materials unchanged | SQLite (14); matrix 49/49 |
| Externally orphaned membership never removed and keeps its family (D13); a stale row on a reused id untouched by deleting the new material | SQLite (15 ×2) |
| A reused id at creation fails safely and atomically (D28) | SQLite (16); FC9 |
| Concurrent deletes of members, delete vs reassignment, creation vs delete, creation vs creation | FC1–FC6 |
| Deadlock retries without duplicated rows | FC7, FC7b (delete retried: one `del_item`, one `del_family`), FC8 (creation retried) |

**Invariants checked after every concurrency scenario:**
- no family without member rows;
- no member without its family;
- no member whose existing material disagrees with its stored identity;
- no orphan mirror;
- the stored counters minus the real rows unchanged for every author, series and group.

**Mutation check of the SQLite suite:**
- *"never remove the family"* is caught by test 11/12;
- *"skip the identity check"* is caught by test 15;
- *"skip the D28 pre-check"* is **not** caught. The unique key's backstop then produces the same refusal with nothing saved, which is the intended defence in depth.

### 22.6 Regression (final code)

- **Full Pest suite** (every directory, final code): 4,529 tests; **4,476 passed**, 52 skipped, **1 failed**. The failure is the acknowledged, pre-existing `DeploymentInstallerControllerTest` environment issue (§21.5), unmodified and not suppressed.
- **The 21 new lifecycle tests** pass.
- **Family, multi-author and lock-protocol suites** (Phase 1 / 1B / 1C / 2 / 3): 141 / 141.
- **PHPStan** (level 5, whole project): 0 errors. **Pint** (whole project): passed.

### 22.7 Concurrency (disposable databases; real actions in parallel processes)

**Family scenarios FC1–FC9** (`fam_run.py`, 11 scenarios):

| Engine | Result | Lock waits observed (10 concurrent scenarios; FC9 is sequential) | Forced deadlocks retried |
|---|---|---|---|
| MySQL 5.7.44 | 11 / 11 | in all 10 | FC7, FC7b, FC8 (attempt 2) |
| MariaDB 10.11.19, snapshot isolation OFF | 11 / 11 | in all 10 | FC7, FC7b, FC8 |
| MariaDB 10.11.19, snapshot isolation ON | 11 / 11 | in all 10 | FC7, FC7b, FC8 |

**What each scenario does:**
- **FC1:** two members of a three-member family deleted at once. The family is kept with the survivor.
- **FC2:** the last two members deleted at once. The family is removed exactly once.
- **FC3:** one member deleted while another is reassigned to the deleting member's author.
- **FC4:** the same member reassigned, then deleted (serialized on L1).
- **FC4b:** the same member deleted, then reassigned. The move gets a 404 and writes nothing.
- **FC5:** a creation holding an author lock while a member of another family with that author is deleted.
- **FC6:** two creations with overlapping authors. Two disjoint, complete families result.
- **FC7 / FC7b:** forced deadlocks with the delete as victim.
- **FC8:** forced deadlock with the creation as victim.
- **FC9:** D28 on the real auto-increment.

**Phase 1C matrix re-run on the final Phase 3 code** (`run.py`, 49 scenarios):

| Engine | Result |
|---|---|
| MySQL 5.7.44 | 49 / 49 |
| MariaDB 10.11.19, snapshot isolation OFF | 49 / 49 |
| MariaDB 10.11.19, snapshot isolation ON | 49 / 49 |

The locking foundation is unchanged by the L5 addition. The deletes, creations and moves of the matrix now run with the family tables present.

### 22.8 Performance (median of 7 uncontended runs, action call only, family tables present)

| Operation | MySQL 5.7: previous release → Phase 3 | MariaDB 10.11.19: previous release → Phase 3 |
|---|---|---|
| Single-author creation | 23 → 26 ms | 23 → 23 ms |
| 3-author creation | 34 → 42 ms | 34 → 44 ms |
| 11-author creation (maximum) | 73 → 87 ms | 76 → 97 ms |
| Delete, material without a family | 21 → 29 ms | 20 → 24 ms |
| Delete, family member | 19 → 25 ms | 17 → 26 ms |

**How to read these numbers:**
- **The baseline:** the "previous release" is git HEAD, which also predates the Phase 1 lock changes, so each delta contains both.
- **Creation cost:** the family adds five statements to a multi-author creation (family insert, read-back, conflict check, one multi-row member insert, `add_family`). A single-author creation adds none.
- **Delete cost:** every delete gains the discovery `EXISTS`, about 1 ms warm, measured in-process (the first query of a cold process costs about 10 ms, which a real request has already paid during route binding). A member delete also gains two point locks, one delete, one `EXISTS` and, for the last member, one delete and one audit row.
- **Locks:** no table-wide lock and no gap lock is added.

### 22.9 Remaining risks and open decisions

1. **Deployment order (release item).** The delete runs the discovery query for every material, so **the migration must be applied before this code is deployed** (§15 order: backup → migrate → deploy). Code without the tables fails on every delete. The code-only rollback to the previous release remains safe with the tables present (§21.4).
2. **D28 resolution pending.** The refusal is safe, but needs the admin to resubmit. On InnoDB the next attempt gets new ids. If repeated conflicts occur in production, a resolution (for example an owner-approved cleanup of identified stale rows) needs a decision; nothing is removed automatically.
3. **Other material deleters.** Only `DeleteKhotabItemAction` deletes materials in Laravel; group, series and author deletion never delete materials. Deletions by OLD AdminCP or external SQL leave inert member rows and keep their families (D13), as designed; such families can read as empty without being removed. Whether legacy writers remain is still **[P]**.
4. **Identity limitations (§3.3, D28):** same-second id reuse and direct-SQL `time` changes remain undetectable. They are documented, not changed.
5. **The `add_item` audit vocabulary** now carries `family_id` for multi-author creations, and two new actions exist (`add_family`, `del_family`), as approved in §10. Any consumer of the audit log that expects exact key sets should be checked **[P]** (none in Laravel; one existing test updated, §22.1).
6. **Carried forward:** the counter-repair UX (mandatory pre-release), the production pre-checks (§15, §21.6), and the pre-existing `DeploymentInstallerControllerTest` environment failure.

### 22.10 Historical data, GRX and Anasheed

- **`olddb`:** only read (this phase read nothing from it beyond the final check). 292,592 materials (max id 298,784), 426,052 mirrors, content checksum `1132539436`; no family table. Unchanged.
- **No backfill:** historical materials have no family and behave as before.
- **GRX runtime files:** identical (`7524f09c…`, `70a64a32…`, `18e07723…`, `0773e83e…`, `7acfeffa…`).
- **Anasheed:** no Anasheed file changed.
- **Production:** not accessed.
- **Git:** nothing staged or committed.
- **Disposable environment:** `p3_disp` on MySQL 5.7 with a restricted user, a MariaDB 10.11.19 container, the git-HEAD copy with its temporary `.env`, and the credential files were created for the runs and removed afterwards. The harness and raw results are kept in the session scratchpad `p3/` (`fam_run.py`, `run.py`, `perf3.py`, `fc-*.jsonl`, `m-*.jsonl`, `perf-*.json`).

### 22.11 Readiness for the next phase

**Ready.**
- Families are created atomically by all three flows, maintained by the single delete, and kept by edit and move.
- L5 is part of the protocol.
- All family scenarios and the full 49-scenario matrix pass on MySQL 5.7 and MariaDB 10.11.19 (snapshot isolation OFF and ON).

**The next phase** (mirrors at creation, design phase 5) needs the Shared Mirror Writer extraction first, with its own parity verification (D30).

---

## 23. Phase 4 implementation record — shared mirror writer (4A) and mirrors at material creation (4B) (2026-11-29)

**Owner acceptance of Phase 3 (2026-11-29):**
- The family lifecycle is accepted.
- D28's safe atomic refusal stays.
- No automatic orphan cleanup is added.
- The identity mechanism and its limitations are kept.
- The installer test failure stays documented and unchanged.
- **Two release-checklist items were added (§16.2):** migration before runtime deployment (mandatory), and audit-log consumer compatibility.

**Scope:**
- **4A:** extract the Khotab mirror insertion into `KhotabMirrorWriter` and route the single-mirror action through it, with parity verified before 4B started.
- **4B:** optional mirrors on the three creation forms, written to every new material inside the creation transaction.

**Not done:** family panels, post-creation bulk mirror addition, bulk deletion, the counter-repair UX, any schema or index change, any historical-data change, and the next phase.

### 23.1 Changed files (final SHA-256)

| File | Change | SHA-256 |
|---|---|---|
| `app/Domain/Admin/Actions/Mirrors/KhotabMirrorWriter.php` | new (4A): columns, OLD's per-author duplicate query (one or several links), insert + counter + two audit rows; refuses to run outside a transaction | `14fdf6e92adc1292323efb8e2b0052e48504942ca844eadde60dde3b37505a0e` |
| `app/Domain/Admin/Actions/Mirrors/InsertKhotabMirrorAction.php` | modified (4A): routed through the writer; keeps authorization, transaction and locks | `9933b98f594cef07aebc3ee88a22320156410249887f8d4838411d0a59613436` |
| `app/Domain/Admin/Actions/Khotab/KhotabCreationMirrors.php` | new (4B): authorization, duplicate rules, insertion on every new material | `8e29e6a5d4bfdd08fd38ecf32e6234ae4b49369419237ea31a18cd67e3bb4c97` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabAuthorItemAction.php` | modified (4B): authorize → check after the locks → insert after the family | `a0b46c6d30d2cb52aaafc762e799781dba2d96edaeb9b3eb4e1251c1ff130ee9` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabItemAction.php` | modified (4B): the same | `05d3cf67848f06756c8af6e28bca32e9b8eb657e9828f494d14700ec0e21bf2c` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabSeriesItemAction.php` | modified (4B): the same | `390ac05c4322706cd2f3042392b88430919524153f151a53ca9c2d22ffba6bff` |
| `app/Domain/Admin/Http/Requests/Mirrors/StoreKhotabMirrorRequest.php` | modified (4B): rules exposed as `fieldRules()`; same rules | `c430a1d7a7ebae3e5898d8dcc1d45510d24910212d3bdac73f7fd301341e413a` |
| `app/Domain/Admin/Http/Requests/Khotab/StoreKhotabItemRequest.php` | modified (4B): `mirrors[]` rules (the mirror page's), at most 10, blank rows dropped, Arabic messages | `295613c420f3b02dcccc18f6995a4bd37060fcecced6f48c843ae7dfcf0bbfba` |
| `app/Domain/Admin/Http/Controllers/KhotabAuthorAdminController.php` | modified (4B): `canAddMirrors` for the form (D4) | `c81768f762b52038eebc5cff4f8e24c16af5d46375da6fbcb9627b9f5c2f67df` |
| `app/Domain/Admin/Http/Controllers/KhotabGroupAdminController.php` | modified (4B): the same | `347556ccb06bc03c537eafc5f48326c7842c924f158464e5433bc7249874ca76` |
| `app/Domain/Admin/Http/Controllers/KhotabSeriesAdminController.php` | modified (4B): the same | `9a33d000e34499ae9cb8a1822cfccb61356500adfc63dd2a55418d43665baf72` |
| `resources/views/admin/khotab/_creation-mirrors.blade.php` | new (4B): the repeatable section, add / remove / renumber, limit, errors | `8cb7feb1977615355061858c142d7966fe316f0ef8a6a9550eeb7be3a8a9e327` |
| `resources/views/admin/khotab/_creation-mirror-row.blade.php` | new (4B): one row (the mirror page's fields) | `26b546884a2fa11836ed69254e2773ab7fcf69e3fce212769364ca8bfc8b866d` |
| `resources/views/admin/khotab/authors/item-create.blade.php` | modified (4B): includes the section when allowed | `81d2dd5dc1ca261a2f8b6bdedfe793cccac88a53497b66cb13864ec2580f9055` |
| `resources/views/admin/khotab/groups/item-create.blade.php` | modified (4B): the same | `1c5c5104eb24c0f8680ec11dc8ce821cb0396b4b108e75c99710db69085aacf9` |
| `resources/views/admin/khotab/series/item-create.blade.php` | modified (4B): the same | `a3a43cb6870ca9d19caa0ccc9707e75119f76acc9226b0e1eaae22671e694096` |
| `tests/Feature/Admin/KhotabCreationMirrorsTest.php` | new: 32 tests (4A contract + 4B) | `2bbbc112f55e8f02b3e3c5204d3d3c323a28c1288b69d9fc237eca0879058bfc` |
- **Browser evidence:** `docs/reports/khotab-material-family-phase4-browser/`, with 12 screenshots and `browser-results.json` (16 / 16).
- **No other file changed:** the Phase 3 files (`KhotabLockProtocol`, `KhotabMaterialFamilies`, `KhotabAdditionalAuthorCopies`, `DeleteKhotabItemAction`, both harnesses, both Phase 3 test files) match their §22.1 checksums. The only other files modified are Laravel's git-ignored `bootstrap/cache/*.php`.

### 23.2 Phase 4A — the shared writer and its parity

**Writer and callers.** The writer handles **what** is written:
- `columns()` — OLD's normalization: `link`, `comment`, `linksize` from MB, `vedio`, `backupme`. Every quality and backup column is left to its table default.
- `existingForAuthor()` / `existingForAuthorLinks()` — OLD's per-author rule, using the database's collation, with an inner join so orphans stay invisible.
- `insert()` — the row, the parent's `mirror + 1` and `lastmirror`, and the two `add_mirror` audit rows.

**The caller owns, and must do first:**
1. **Authorization:** `khotab.addmirror` for every target, in its section.
2. **The `main` transaction:** opened, retried ×3 (D17) and committed by the caller. `insert()` throws `LogicException` outside a transaction, so the writer can never commit a partial result.
3. **The canonical locks** before the duplicate query, which is the first plain read: L1 an existing target (revalidated, D21), then L4 every author whose rule applies.
4. **The rule's scope:** the material's current author, read under its lock.

**The writer never** authorizes, locks, retries, commits, or decides an author.

**The single-mirror action** keeps authorization, the transaction, the L1 → L4 locks, D21 and the current-author revalidation. It calls the writer for the duplicate query and the insert. Its audit metadata gets no extra keys, so `$auditExtra` is empty on this path.

**Parity evidence:**
- **Statement logs:** a temporary capture test (deleted afterwards) ran six cases on the single path, before and after the refactor: full, minimal, duplicate, duplicate in other letter case, missing material and invalid input. Each case recorded every SQL statement with its bindings (times masked), the mirror, parent and audit rows, and the status, flash and validation messages. The two captures are **byte-identical**.
- **Existing suites:** mirror administration, authorization, audit, and lock protocols 1 / 1B / 1C — 160 / 160.
- **Real engines:** A1–A5 (§23.6) passed on MySQL 5.7 and on MariaDB OFF and ON before 4B started.
- **Result:** no unexplained regression was found, and 4B proceeded.

### 23.3 Phase 4B — the creation flow (author, group and series; single- and multi-author)

1. **Request:** `mirrors[]` rows, each validated with exactly the mirror page's rules (`StoreKhotabMirrorRequest::fieldRules()`). At most 10 (D5). Completely empty rows are dropped before validation. Arabic messages are keyed by row (`mirrors.N.link`).
2. **Before the transaction:**
   - the existing additional-author authorization;
   - then `khotab.addmirror` once per new material in the creation's section, only when mirrors are posted;
   - the 10-mirror limit again (the action never trusts the request).
3. **In the existing creation transaction** (unchanged locks, series → group → authors, L4 for the primary and every additional author):
   - **(a)** the existing material checks (duplicate link, selectability, author existence);
   - **(b)** the mirror checks, against the same snapshot, taken after every lock:
     - a link repeated within the submission;
     - OLD's per-author rule for **every** selected author: one query per author, all conflicts collected and named on their row (author name, material, existing mirror id);
     - a mirror equal to the material's own link is allowed (D6);
     - any conflict refuses the whole submission, and nothing is written;
   - **(c)** the primary, the family row, its audit row, the copies and the family completion, exactly as in Phase 3;
   - **(d)** the mirrors (new) — for each new material in creation order (primary, then copies by ascending author), each submitted mirror in the submitted order, through the writer:
     - one row each;
     - the material's `mirror + 1` and `lastmirror`;
     - the two `add_mirror` audit rows, with metadata plus `source: creation` and, for a multi-author creation, `family_id`.
4. **After the commit:** images, messages and redirects are unchanged. The success message is unchanged.

**Example:** 3 authors × 2 mirrors gives 3 materials, 1 family, 3 memberships, 6 mirror rows and 12 `add_mirror` audit rows. They are independent afterwards: editing or deleting one changes nothing else (tested).

**Form.** An optional «وصلات بديلة» section on the three forms:
- **Visibility:** rendered only when the admin may add mirrors in the section (D4).
- **Rows:** each row has the mirror page's fields (link, comment, MB, audio / video, backup). Rows are added and removed with renumbering, and adding stops at 10.
- **After a refusal:** submitted rows are restored with their values and their errors on the right row.
- **Layout:** RTL.
- **Submit protection:** the form's existing protection («أضف» → «جارٍ الحفظ…») covers it.
- **Nothing else changed:** no other part of the form is altered.

### 23.4 Duplicate detection and authorization (summary)

| Rule | Behaviour |
|---|---|
| Existing mirror of the **primary** author | Refused; the row names the author, material and mirror |
| Existing mirror of an **additional** author | Refused; every author is named on the same row |
| Several conflicts | All are reported, each on its row |
| The same link twice in one submission | Refused on the repeated row («هي نفسها الوصلة البديلة رقم N»), case- and trailing-space-insensitive |
| Mirror equal to the material's link | Allowed (D6) |
| Orphan mirrors | Invisible to the rule, as in OLD |
| The same link for authors **not** selected | Not a conflict |
| No `khotab.addmirror`, or the wrong section | Section hidden; a posted mirror is refused with 403 and nothing written; creation without mirrors still works |
| Tampered input (not a list, a row not a list, no link or type, bad type, negative size, too long) | Refused on the row; nothing written |

### 23.5 Tests (SQLite, through the routes)

`KhotabCreationMirrorsTest`, 32 tests, covering:
- **Writer contract:** the writer refuses to run outside a transaction.
- **Creation with and without mirrors:**
  - the three flows without mirrors, and with only empty rows;
  - the three flows single-author with 3 mirrors: fields, defaults, order, counter, `lastmirror`, and the audit pairs and their metadata;
  - the three flows 3 × 2 (multi-author);
  - the maximum: 11 materials × 10 mirrors = 110 rows, 220 audit rows, counters 10.
- **Limits and validation:**
  - more than 10, refused in the request and in the action;
  - eight tampering cases;
  - a repeated link;
  - conflicts against the primary and an additional author.
- **Authorization:**
  - D4: the section is hidden and a posted mirror is refused with 403;
  - the section rule.
- **Atomicity:** forced failure at the first mirror, at the last mirror of the last material (group and series flows), at the counter of the last material, and at the last audit row.
- **Afterwards:**
  - historical materials and the single-mirror page;
  - independence after creation;
  - the re-rendered form after a refusal.

**Mutation check (each mutation caught):**
- removing the in-submission check fails 1 test;
- removing the per-author query fails 2 tests;
- writing to the primary only fails 9 tests.

### 23.6 Concurrency (disposable databases; real actions in parallel processes)

**`run4.py`: 13 scenarios.**

| Engine | Result |
|---|---|
| MySQL 5.7.44 | 13 / 13 |
| MariaDB 10.11.19, snapshot isolation OFF | 13 / 13 |
| MariaDB 10.11.19, snapshot isolation ON | 13 / 13 |

**Phase 4A scenarios:**
- **A1:** two identical single adds on one material — one row, the other refused.
- **A2:** the same link on two materials of one author — one refused.
- **A3:** the target is reassigned to an author who has the link — refused by the *current* author.
- **A4:** the target is deleted meanwhile — refused (D21), with no orphan and no audit row.
- **A5:** forced deadlock — the add is retried, giving one row and one audit pair.

**Phase 4B scenarios:**
- **B1:** a creation with mirror L for authors 7 + 8 runs first; a single add of L on author 8 is then refused.
- **B1b:** the single add runs first; the whole multi-author creation is refused and nothing is written.
- **B1c:** the creation pauses after locking only author 7; the single add takes author 8 and wins, and the creation refuses itself.
- **B2:** two creations share author 8 and the same link; the second is refused entirely.
- **B2c:** the same, with the early interleaving; exactly one creation wins.
- **B2b:** the same two creations with different links both complete, with disjoint families and mirrors in order.
- **B3:** forced deadlock with the creation as victim, retried; exactly 3 materials, 6 mirrors, `add_item` ×3, `add_family` ×1, `add_mirror` ×12.
- **B4:** a series-flow creation with mirrors against a delete in that series; exact series counter.

**Invariants after every scenario:**
- every material's `mirror` counter equals its real rows;
- no orphan mirror;
- exactly one audit pair per mirror;
- the author counters are exact;
- no empty family, dangling member or identity mismatch.

**Where the earlier matrices stand:**
- The Phase 1C 49-scenario matrix and the Phase 3 `fam_run.py` harness were lost when the session scratchpad was cleared, and were not re-run in Phase 4.
- Phase 4 changes no lock code: `KhotabLockProtocol`, the delete, and the creation lock sequence are unchanged (§23.1).
- The relevant mirror and creation races (A1–A5, B1–B4) were rebuilt and run on all three configurations instead.

### 23.7 Maximum-size submission and contention (median of 3; action call only)

| Submission | MySQL 5.7: duration / lock hold | MariaDB 10.11.19: duration / lock hold | Peak memory |
|---|---|---|---|
| Single, no mirrors | 24 / 15 ms | 22 / 14 ms | 28 MB |
| Single, 10 mirrors | 75 / 66 ms | 78 / 68 ms | 28 MB |
| 3 authors × 2 mirrors | 83 / 74 ms | 79 / 70 ms | 28 MB |
| **Maximum: 11 materials × 10 mirrors (110 mirrors, 220 audit rows)** | **769 / 759 ms** | **751 / 742 ms** | 28 MB |

**Contention:** the maximum creation held all its locks for an extra 2 s while other operations ran.

| Operation started during the hold | MySQL 5.7 | MariaDB |
|---|---|---|
| Unrelated mirror add (author 9) | 27 ms | 20 ms |
| Unrelated delete (author 8, series 41) | 29 ms | 26 ms |
| Unrelated creation with a mirror (author 9) | 33 ms | 33 ms |
| Mirror add for an author the creation holds (7) | 2,335 ms — waits for the commit | 2,419 ms — waits for the commit |

No table-wide lock: only the selected authors and the new rows are held. An operation on one of those authors waits for the creation, which is the price of a correct per-author rule. For the largest submission that is about 0.75 s locally; production timings **[P]**.

### 23.8 Browser verification (headless Chrome over the DevTools protocol; local server)

- **Environment:** `main` was a disposable MySQL 5.7 database; the default database was a scratch copy of the local SQLite file; no `olddb`.
- **Result:** 16 / 16 checks.

**Checks:**
- **Section display:** RTL, with no row by default.
- **Rows:** three rows filled; removing the middle one renumbers names and legends and keeps the values.
- **Limit:** the add button stops at 10 rows, and works again below 10.
- **Multi-author submission:**
  - a sheikh selected through the real search;
  - during the in-flight request «أضف» is disabled and reads «جارٍ الحفظ…», and a second click sends nothing (one submission: 2 materials × 2 mirrors in the database);
  - success message shown.
- **Group page conflict:** the conflict is shown on the right row only, and both rows come back with their values (type and backup included); the corrected resubmission succeeds.
- **Series page:** a row with a comment but no link is refused on that row; the valid resubmission succeeds.
- **Limited admin:** an admin without `khotab.addmirror` gets the form without the mirror section.

**Screenshots:** in `docs/reports/khotab-material-family-phase4-browser/` (`01`…`12`).

**Two harness notes:**
- «التالي» (archive.org) was not clicked, to avoid external requests; the form's hidden part was revealed by script.
- The in-flight check submitted into a hidden frame, so the page could be observed.

### 23.9 Atomic rollback evidence

**SQLite, failure injection:**
- **Injection points:**
  - the first mirror;
  - the last mirror of the last material (group and series flows);
  - the counter update of the last material;
  - the last audit row.
- **Each leaves the database byte-identical**, compared table by table: materials, mirrors, families, members, audit, author counters, and group and series counters.

**Real engines:**
- **Forced deadlocks:** B3 (creation) and A5 (single add) are retried with no duplicate row of any kind.
- **Refusals:** B1b and B2 refuse whole multi-author creations with nothing written.

### 23.10 Remaining risks and open decisions

1. **§10's `source: single` is not applied to the single-mirror path**, to keep 4A's behaviour parity (its audit rows are byte-identical). Creation-path rows carry `source: creation`. **Owner decision:** add `source: single` later, or keep the single path as it is.
2. **In-submission duplicate comparison** approximates the column's collation (case- and trailing-space-insensitive). Links that are equal only under the collation's other equivalences, such as accents, could both be accepted within one submission. Existing mirrors are always compared by the database. This is rare for URLs, and documented.
3. **Section authorization for group and series flows** uses the container's section as loaded before the transaction, exactly as the additional-author authorization does. A concurrent section change of the container is not re-checked under the lock.
4. **Success message** is unchanged and does not mention the mirrors added. A wording change is the owner's choice.
5. **Duration of the largest submission:** about 0.75 s of author locks locally; to measure on production hardware **[P]**.
6. **Lost harnesses:** see §23.6. The earlier matrices were not re-run in Phase 4; Phase 4 changes no locking code.
7. **Carried forward:**
   - migration before deployment (mandatory);
   - audit-log consumer check, now also for `add_mirror` metadata **[P]**;
   - the counter-repair UX (mandatory);
   - D28's resolution;
   - production pre-checks;
   - the pre-existing installer test failure.

### 23.11 Regression

- **Full Pest suite** (final code): 4,561 tests; **4,508 passed**, 52 skipped, **1 failed**. The failure is the acknowledged `DeploymentInstallerControllerTest` environment issue, unchanged.
- **The 32 new tests** pass.
- **PHPStan** (level 5, whole project): 0 errors. **Pint** (whole project): passed.

### 23.12 Historical data, GRX, Anasheed and the disposable environment

- **`olddb`:** only read (structure dumps for the disposable databases and the final check). 292,592 materials, 426,052 mirrors, checksum `1132539436`; no family table. Unchanged.
- **GRX:** the five runtime files are identical (`7524f09c…`, `70a64a32…`, `18e07723…`, `0773e83e…`, `7acfeffa…`).
- **Anasheed:** no file changed.
- **Production:** not accessed.
- **Git:** nothing staged or committed.
- **Local SQLite database:** untouched (the browser run used a scratch copy).
- **Removed after the runs:** `p4_disp` on MySQL 5.7 with its restricted user, the MariaDB 10.11.19 container, the browser server and Chrome profile, the scratch SQLite copy, and every credential file.
- **Kept:** the harness and raw results, in the session scratchpad `p4/`.

### 23.13 Readiness for the next phase

**Ready.**
- One audited, transactional, lock-correct writer serves both the single-mirror page and creation.
- Creation writes materials, family, memberships and mirrors atomically.
- All races pass on MySQL 5.7 and MariaDB 10.11.19 (snapshot isolation OFF and ON).

**The next design phase** (family panel and post-creation multi-material mirror addition, §5) can reuse `KhotabMirrorWriter::existingForAuthorLinks()` and `insert()` with its own L1 + L5 + L4 locking.

### 23.14 Owner acceptance (2026-11-29)

Phase 4 was accepted subject to the corrective decisions **D31–D35** (§0.2), implemented in §24 before Phase 5 (§25).

---

## 24. Phase 4 corrections — D31–D35 (2026-11-29)

### 24.1 D31 — database-consistent duplicate detection

**Change.** `KhotabMirrorWriter::equalLinks()` / `repeatedLinks()` compare links in **one statement on `main`**:
- each value is `CONVERT(? USING <cs>) COLLATE <collation>`;
- the charset and collation are read once per connection from `information_schema.COLUMNS` for `nuke_islamic_mirror.link`, validated as identifiers, and the code fails closed if they can't be read;
- on the SQLite test fixture the comparison is a plain `? = ?`, which is that engine's own column comparison.

`KhotabCreationMirrors::assertFree()` uses `equalLinks()` / `repeatedLinks()`:
- for repeated rows;
- to map every existing per-author conflict back to the submitted rows it equals.

The PHP approximation (`mb_strtolower(rtrim())`) is removed.

**Unchanged:**
- OLD's per-author query (`existingForAuthor()` / `existingForAuthorLinks()`);
- D6;
- the schema, indexes and collation;
- no URL canonicalization is added.

**Evidence on the real engines.** `scenarios/corrections.py` D31 runs 16 pairs. For each, three real decisions are compared, each from a fresh fixture:
- **repeat:** a creation with mirrors `[a, b]`;
- **creation:** `a` stored for author 8, then a creation for authors 7 + 8 with `[b]`;
- **single:** the single insert of `b` on another material of author 8.

| Pair | Equal? MySQL 5.7.44 / MariaDB 10.11.19 OFF / ON | 3 decisions agree |
|---|---|---|
| identical; case; trailing space; accent (é/e); composed/decomposed é; Arabic diacritics; ß/ss; full-width ｘ/x; ligature ﬁ/fi | equal on all three | yes, all |
| trailing tab; leading space; Arabic hamza أ/ا; alef maksura ى/ي; percent-encoded %41/A; distinct | distinct on all three | yes, all |
| 4-byte characters (emoji) | not storable in the `utf8` column | n/a — see below |

- The six pairs from accent to ligature are the ones the removed PHP approximation decided differently from the database.
- SQLite feature tests (`KhotabMaterialFamilyCorrectionsTest`): the same agreement on the fixture's BINARY comparison; rows reported on their own index; D6 kept.

**Found, pre-existing, not changed.** A link containing a 4-byte character makes OLD's per-author query fail on both engines: MySQL "Illegal mix of collations (utf8_unicode_ci, utf8mb4…)", MariaDB the same with `utf8mb3`. That means a 500 on the single page and at creation. Such a link can't be stored anyway. Adding a validation rule is not approved; it is listed in §16.2 for an owner decision.

### 24.2 D32 — authorization on the locked container

**Investigation:**
- No Laravel action changes a group's or series' `vedio` after creation. `UpdateKhotabGroupAction` and `UpdateKhotabSeriesAction` write title, meta, hidden, channel and group membership only. `author_id` never changes.
- The material was already written with the *locked* row's section. Only the permission check used the copy loaded before the transaction.
- So the gap is reachable only by a writer outside Laravel (OLD AdminCP, SQL), or by a future change.

**Fix (cheap, no new locking):**
- `InsertKhotabItemAction` (group) and `InsertKhotabSeriesItemAction` re-run every creation permission on the **locked** container's section, right after the container lock (L2 / L3) and before any author lock:
  - `khotab.additem` for the primary and each additional sheikh;
  - `khotab.addmirror` per material when mirrors are submitted.
- A refusal inside the transaction rolls everything back (403).
- The pre-transaction check stays as a fast failure.
- The author flow takes its section from the route, not from a container, so it is unchanged.

**Evidence:**
- **Real concurrency, all three configurations:**
  - **D32a/b/c:** a raw transaction changes group 30 or series 40 to audio and holds the row; a video-only moderator's creation loads the container (still video), waits on the lock (LOCK WAIT observed), and is refused with `AuthorizationException`. Nothing is written: 0 materials, 0 mirrors, 0 audit rows. Covered for single-author, and for multi-author with mirrors.
  - **D32d (control):** a concurrent title change; the creation waits and succeeds.
- **Mutation:** removing the re-check makes D32a fail on MySQL and two SQLite tests fail.

### 24.3 D33 — mirror audit source

Both `add_mirror` rows of every mirror now carry `source`:
- `single`: `InsertKhotabMirrorAction`;
- `creation`: creation;
- `family_bulk`: the Phase 5 family path, plus `family_id` and `batch_targets`.

All earlier fields are kept, with two rows per mirror.

**Local consumers checked:**
- the audit log page (`AuditMetadataPresenter`) renders any key generically;
- the optional legacy `nuke_islamic_logs` writer copies only metadata *keys* into `extrainfo` (off by default);
- the filters use action, module, entity and actor only.

No consumer depends on the exact key set. Production-side consumers stay on the §16.2 release item.

### 24.4 D34 — creation success messages

- `KhotabItemCreation::withMirrors()` carries the number of mirrors per material. It is set only after the transaction returned, from the committed operation.
- `ArabicCount` handles number agreement for 1, 2 (nominative / genitive dual), 3–10, 11–99 and hundreds by the last two digits.

| Submission | Message |
|---|---|
| no mirrors (single / multi) | unchanged: «تمت إضافة المادة» / «تمت إضافة المادة لـ N دعاة (المواد: #…)» |
| single, k mirrors | «تمت إضافة مادة واحدة (#id)، وأُضيفت إليها وصلتان بديلتان.» |
| multi, n × k | «تمت إضافة 3 مواد (المواد: #…)، وأُضيفت إلى كل مادة وصلتان بديلتان، أي 6 وصلات بديلة في المجموع.» |

Tested for 1, 2 and 10 mirrors, and 2, 3 and 11 materials (110 mirrors). A forced failure produces no success flash.

### 24.5 D35 — persistent concurrency harness

Everything is in `tests/Concurrency/`; `README.md` gives execution, requirements and layout:
- the Phase 4 harness has moved there;
- the lost Phase 1 / 1B / 1C / 3 scenarios are listed in `RESTORATION.md`.

**Safety:**
- **Fail-closed.** Every entry point requires database `w2a_conc`, user `w2a_conc_user`, host 127.0.0.1, and a random marker token present in both `var/<engine>.json` and the database's `w2a_concurrency_marker` table. Verified to refuse with exit 2: a tampered token, a config naming `olddb` (both the SQL tool and the worker), and a missing environment.
- **No credentials.** Passwords are generated into git-ignored `var/` (0600). There is no production information.
- **`olddb` is only read**, structure only (`bin/dump-structure.sh`). The committed fixture `fixtures/legacy-structure.sql` has no rows.
- **Scoped cleanup.** `bin/env-down.sh` removes only `w2a_conc` and its user, or the container labelled `w2a.concurrency=1`.
- **Isolated workers.** They boot with the default connection on in-memory SQLite, so the local `database.sqlite` is never touched.

### 24.6 Phase 4 regression on the corrected code

`scenarios/phase4.py` (A1–A5, B1, B1b, B1c, B2, B2b, B2c, B3, B4) passes **13 / 13** on all three configurations:
- MySQL 5.7.44;
- MariaDB 10.11.19 with snapshot isolation OFF;
- MariaDB 10.11.19 with snapshot isolation ON.

The 32 Phase 4 feature tests pass. One test now uses an exact repeat, because the SQLite fixture compares case-sensitively (D31).

---

## 25. Phase 5 implementation record — Material Family panel and post-creation family mirror insertion (2026-11-29)

### 25.1 Changed files (final SHA-256)

| File | SHA-256 |
|---|---|
| `app/Domain/Admin/Actions/Mirrors/KhotabMirrorWriter.php` (D31) | `2e81f3ee81d4ca4afbd047a862232c38beb7225ff5b3c9359bd04dc062f46a6c` |
| `app/Domain/Admin/Actions/Mirrors/InsertKhotabMirrorAction.php` (D33) | `22aff71f544bd00d0696f8ed102a5701b3ce3d2f6d43e19309d8733ae55ff21e` |
| `app/Domain/Admin/Actions/Mirrors/InsertKhotabFamilyMirrorAction.php` (new) | `9b395c9922aa3a0f8ff1ef5f5ac64b1de3f76ce7b6c3a96c522c2f46fbbde371` |
| `app/Domain/Admin/Actions/Khotab/KhotabCreationMirrors.php` (D31) | `113b198c8d67268897eba5ffc433fb2e480c0df108b6d81ce8e957c16e9cf60d` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabItemAction.php` (D32, D34) | `9872d1b7a0dbc6f8db04842c31e0d53bc692cbd4a9164de438ab272bb39f4dce` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabSeriesItemAction.php` (D32, D34) | `90c41ae06b5dfedca1b963a66a8155783a363bfce51e47f9b3a0de286d6bffcd` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabAuthorItemAction.php` (D34) | `a06f209d478152d2f6cef2529ce79c96dcfb7be1bbbbfce83c0417776807b7d5` |
| `app/Domain/Admin/Actions/Khotab/KhotabItemCreation.php` (D34) | `6649c5bde41dfdc2cca940c91de3fbf6e0c896ff84ca0e22b0956cd82de18c13` |
| `app/Domain/Admin/Actions/Khotab/KhotabAdditionalAuthorCopies.php` (D34) | `d262105c9eeb3874ca461c1d033f849fc55f726674bc475725f5f39bc95d465e` |
| `app/Domain/Admin/Actions/Khotab/KhotabFamilyPanel.php` (new) | `a28d9231a41c0460fcef6893a2047febfcd45782c8a59fba248622b0467e0b38` |
| `app/Domain/Admin/Actions/Khotab/KhotabFamilyView.php` (new) | `33c5f62b767d19064a6adeb9fd20adf0b747d97a0d59c07df3bff6286864f7f2` |
| `app/Domain/Admin/Actions/Khotab/KhotabFamilyMemberView.php` (new) | `3859786a4d60098f2bf2d1c76071a739cf749278f1e98ef88c27375ca0bc77d0` |
| `app/Domain/Admin/Support/KhotabFamilyAccess.php` (new) | `767eb520872582a253bcfdd3e4e107fa942f5c4cd2ddd313cebe408adc25288d` |
| `app/Domain/Admin/Support/ArabicCount.php` (new, D34) | `de606e6154fa0e2ee3fc837aee17d8492e2f7222febd389ccf491faf5d9a788e` |
| `app/Domain/Admin/Http/Requests/Mirrors/StoreKhotabMirrorRequest.php` | `0325bc874d9063ca3f8446a685332e7f0146b97be292383c186a92853387236d` |
| `app/Domain/Admin/Http/Controllers/KhotabMirrorController.php` | `0973350eb1ce16cb6912b94e162af9911681f033caf6625f14042991d6a21909` |
| `app/Domain/Admin/Http/Controllers/KhotabItemAdminController.php` | `d3106a87c52d772ab55b69442d9cf3457d3b1c5aaec462cd476c992a329d7cf8` |
| `resources/views/admin/khotab/_family-panel.blade.php` (new) | `137b21d8099f40902d5dbd2c26f26b30ab09132e58600aec5e34f16295e69896` |
| `resources/views/admin/mirrors/khotab/show.blade.php` | `6e4eb56f4bbe859fba28f5e7cf7e935390412bbd09fff69e21b97c2f5ef700cb` |
| `resources/views/admin/khotab/items/edit.blade.php` | `64ce29342a679bb113797bd6b3705ed8e8d11ff58ea9532d36645bc55f103dce` |
| `tests/Feature/Admin/KhotabMaterialFamilyCorrectionsTest.php` (new, 19 tests) | `4c3ce63500740d9ba60b0b1bd1730bd5277953ea2a7e614b762295a605e42cd7` |
| `tests/Feature/Admin/KhotabMaterialFamilyPanelTest.php` (new, 28 tests) | `eb7053a410d20558fb1597a0738376db92c31a1af34de930a1d79c2241ee4fee` |
| `tests/Feature/Admin/KhotabCreationMirrorsTest.php` (one test adjusted, D31) | `dde6a9dd98aa17f85cc29ae81b15f593e143773ded801982806bcc279d3ae1b8` |
| `tests/Support/ReportingHarness.php` (family tables in its fixture) | `1409b1be277fc8859d3d36eb38fba1028ea228324d5cfbe2822b46b6be0cadd9` |

**Unchanged:**
- the harness files, listed with their checksums by `sha256sum` over `tests/Concurrency/` (§25.11);
- the screenshots in `docs/reports/khotab-material-family-phase5-browser/`;
- `KhotabLockProtocol`, `KhotabMaterialFamilies` and `DeleteKhotabItemAction`, which still match their §22.1 checksums: no locking work was reopened.

### 25.2 Family discovery and the panel (`KhotabFamilyPanel`, `KhotabFamilyAccess`)

**Discovery uses only the verified APIs (D27):**
1. `KhotabMaterialFamilyMember::forMaterial()`, the identity guard;
2. the family row;
3. `verifiedMembers()`.

What it handles:
- any valid member finds the family, and the original primary need not exist (D29);
- a singleton family is found;
- invalid memberships are ignored and never removed (D13): a deleted material, a mismatched identity, or a member row without its family row;
- public pages never use it, and `KhotabItem` has no family relation.

**Panel contents.** It appears on the mirror page and on the material edit page (D11). For each member it shows:
- id and title;
- the **current** author, plus «داعية مخفي» when the author is hidden;
- section;
- «المادة الحالية» on the current material;
- «مخفية» on hidden materials (D8);
- the **actual** mirror count from one grouped query (D3);
- links to the mirror page, the edit page and the public page, each shown only when allowed.

**Display rules:**
- The panel is shown only when at least one **other** viewable member exists. Otherwise (historical materials, singletons) both pages are exactly as before.
- **Query count is constant:** 6 statements for 3 members or 11 (tested).

**Access rules (`KhotabFamilyAccess`, one definition for the page and the server):**
- **Viewable (D14):** `AdminRecordAuthorizer::allows($admin, 'khotab.media_video' | 'khotab.media_audio')`. Super-admin passes; otherwise the section permission that guards the material's own admin pages. Fails closed.
  - Non-viewable members are **absent** from the HTML: no row, count, field, link, title or author (tested in the test suite and in the browser).
- **Target:** viewable plus `khotab.addmirror` on the member's section, through the authorizer. The current material keeps exactly the single page's rule (`canAddMirrorHere`), so the panel never takes away what the page allowed.
- **Visible but not a target:** shown with a disabled checkbox and «لا تملك صلاحية» (D7).
  - With today's permissions `khotab.addmirror` is not section-scoped, so this state appears only under an additional authorizer restriction (D14).
  - It is tested through one, and shown in the browser through a documented demo restriction.
- **Hidden materials:** there is no hidden-specific permission in the application, so they follow the same rules (D8).

### 25.3 Selection and the request

The selector sits inside the mirror page's add form: `family_form=1`, `targets[]`.
- **Default:** the current material only, when eligible.
- **Controls:** «تحديد الكل» selects enabled members only; «إلغاء التحديد» deselects all, the current material included. A live count is shown.
- **Empty selection:** refused on the client and on the server.
- **Submission protection:** «جارٍ الحفظ…», disabled, one submission at a time.
- **After errors:** the selection and the mirror values are restored.

**Routing in the controller:**
- a selection of **exactly the current material**, or the historical form without the selector, takes the ordinary single path (`source: single`, its own message and duplicate wording);
- any other selection takes the family path.

**Request rules:** `targets` is required with `family_form`, an array of at most `maxTargets()` = 1 + `admin_khotab.additional_authors.max` = 11; `targets.*` are integers ≥ 1 and distinct.

**Success message:** «تمت إضافة الوصلة البديلة إلى مادتين: #501 (الوصلة #903)، #503 (الوصلة #904).»

### 25.4 Server verification and transaction flow (`InsertKhotabFamilyMirrorAction`)

Nothing from the client is trusted. The selected ids are only candidates.

1. **Before the transaction:**
   - `khotab.addmirror`;
   - the id list re-validated: integers, distinct, at least one, at most 11;
   - never inside an open `main` transaction;
   - a plain discovery read of the candidates' member rows (no lock, no snapshot kept): the current material must be a member, and every target a member of **the same** family. Forged, unrelated, historical or non-existent ids are refused with «إحدى المواد المختارة لم تعد ضمن المواد المرتبطة… لم يُحفظ شيء».
2. **The transaction:** one `main` transaction, retried on deadlocks, 3 attempts (D17).
   - **L1:** the current material and every target, ascending point locks; section, author and `time` read under the lock.
   - **L4:** the current authors of the targets, ascending.
   - **L5:** the member rows (point locks by `khotab_id`, only for discovered members, so no gap lock), then the family row.
   - This is the canonical L1 → L4 → L5 order: no family-first locking and no earlier level after a later one. It replaces the "L1 → L5 → L4" sketch of §5.2, per the owner's Phase 5 instruction.
3. **Revalidation on locked rows:**
   - the current material exists, else D21 `KhotabMirrorTargetMissing`, with a redirect to the mirror lookup;
   - every target exists;
   - each target is authorized on its **locked** section (403 otherwise);
   - every member row still belongs to that family with `material_time = time`, and the family row exists.

   Anything stale refuses the **whole** operation. The selection is never silently reduced.
4. **Check phase**, the first plain read, after every lock: see §25.5.
5. **Write phase**, ascending target id: `KhotabMirrorWriter::insert()` per target. This writes:
   - an independent row with the mirror page's columns, quality and backup columns left to their table defaults;
   - `mirror + 1` and `lastmirror` on the parent;
   - the audit pair with `source: family_bulk`, `family_id` and `batch_targets`.

   No material, family, membership or existing mirror is created or changed.
6. **Commit.** Any failure rolls back every mirror, counter and audit row.

**Why no deadlock cycle.** Every participant acquires in ascending level order:
- creation: L2 / L3 → L4, then a **new** family;
- single insert: L1 → L4;
- single delete: L1 → L2 → L3 → L4 → L5;
- family insertion: L1 → L4 → L5.

Member rows are point-locked, and only discovered rows are locked, so a concurrent creation inserting a new family is never blocked (F10).

### 25.5 Duplicate detection

- **OLD's per-author rule**, unchanged (`existingForAuthor()`), for every selected target's **current** author, one query per distinct author.
- **Same author on two selected members** (after a reassignment) is refused, as the single page would refuse the second, with both named: «المادتان #X و#Y للداعية نفسه (…) — قاعدة التكرار الحالية تمنع تكرار الوصلة لدى الداعية، فاختر واحدة منها فقط.»
- **Every conflict is reported at once, on its target** (`target.<id>`), with a summary under `link`; the whole operation is refused.
- **An unselected member's conflict** blocks only through the per-author rule itself (tested).
- **D6 is unaffected.**

### 25.6 Atomic rollback evidence

**SQLite feature tests.** A forced failure on the **last selected target** leaves every table byte-identical:
- its mirror insert;
- its parent counter;
- its item audit row.

**Real engines:**
- **F9:** the forced deadlock is retried, with exactly one mirror per target and four audit rows.
- **F1–F7:** every refused race wrote nothing (checked per scenario).

### 25.7 Tests (SQLite fixture, through the routes and actions)

**`KhotabMaterialFamilyPanelTest`: 28 / 28**, covering the owner's list 1–28:
- historical material;
- discovery from every member, after primary deletion, and as a singleton;
- invalid and orphaned memberships;
- current author;
- grouped counts;
- default selection; all, subset and only-others;
- empty selection and the maximum;
- hidden members;
- non-viewable members (absent from HTML; 403);
- disabled members (403);
- forged, unrelated, historical and non-existent ids;
- repeated and non-integer ids;
- deleted and identity-mismatched targets, and a deleted current material;
- conflicts on one or several authors, with the page re-rendered;
- the reassigned same-author case;
- fields, defaults, counters, lastmirror and audit;
- three forced failures;
- independence afterwards: mirror edit and delete, material edit and delete;
- single-path parity (`source: single`);
- constant query count;
- the 11-member family (11 mirrors, 22 audit rows) and 12 targets refused;
- D27.

**`KhotabMaterialFamilyCorrectionsTest`: 19 / 19** (D31–D34).

### 25.8 Real concurrency (`scenarios/phase5.py`; disposable databases)

| Configuration | Phase 5 (17) | Corrections (5) | Phase 4 (13) |
|---|---|---|---|
| MySQL 5.7.44 | **17 / 17** | **5 / 5** | **13 / 13** |
| MariaDB 10.11.19, snapshot isolation OFF | **17 / 17** | **5 / 5** | **13 / 13** |
| MariaDB 10.11.19, snapshot isolation ON | **17 / 17** | **5 / 5** | **13 / 13** |

**What each scenario covers:**
- **F1:** two identical bulk insertions.
- **F2 / F2b:** overlapping target sets, with the same link and with different links.
- **F3 / F3b:** against the single insert, both orders.
- **F4 / F4b:** against a multi-author creation with mirrors, both orders.
- **F5 / F5b:** against material deletion, both orders; F5b leaves the D18 orphan and keeps the family.
- **F6 / F6b:** against author reassignment, both orders; F6 is refused as same-author.
- **F7 / F7b:** a target's section changing to audio under a video-only moderator, refused with 403; and the control, a title change.
- **F8 / F8b:** two operations on different members of one family; a member's single delete during a bulk insertion.
- **F9:** forced deadlock, retried.
- **F10:** the 11-member family held while a creation makes a new family; no wait.

**Proof the races happened:** every concurrent scenario except F10 observed a LOCK WAIT; F9 retried (attempts ≥ 2).

**Invariants after every scenario:**
- counters;
- orphans;
- empty and dangling families;
- identity;
- audit pairs;
- author counters;
- no author with the same link twice (waived only in F6b, where the existing move legitimately creates one).

**Mutation checks on MySQL:**
- without the in-transaction authorization, F7 fails;
- without D32's re-check, D32a fails.

### 25.9 Performance and query counts (median of 3; action call only)

| Operation | MySQL 5.7: ms / lock hold / statements | MariaDB 10.11.19: ms / lock hold / statements |
|---|---|---|
| single path (one material) | 24 / 16 / 8 | 22 / 15 / 8 |
| family path, 1 target | 33 / 24 / 13 | 29 / 19 / 13 |
| family path, 3 targets | 108 / 99 / 27 | 48 / 38 / 27 |
| maximum: 11 targets (11 mirrors, 22 audit rows) | 91 / 82 / 91 | 109 / 99 / 91 |

- Peak memory was 28 MB.
- The panel takes 6 statements for 3 or 11 members.
- The 3-target MySQL figure is run-to-run noise; the 11-target case is the bound.

**Contention.** The maximum operation was held for 2 s with all its locks.

| Concurrent operation | MySQL | MariaDB |
|---|---|---|
| unrelated mirror add (author 9) | 23 ms | 22 ms |
| unrelated delete (author 8) | 43 ms | 24 ms |
| unrelated multi-author creation (authors 8 + 9, a new family) | 70 ms | 54 ms |
| single add on a held material (602) | waits ≈ 1.6 s (until the commit) | ≈ 1.7 s |
| another family's bulk sharing author 7 | waits ≈ 1.6 s | ≈ 1.7 s |
| creation for a held author (20) | waits ≈ 1.6 s | ≈ 1.7 s |

Only operations sharing a material or an author wait. That is the cost of the per-author rule.

### 25.10 Browser verification (headless Chrome; local server; disposable MySQL `w2a_conc`): 19 / 19

**Screenshots** are in `docs/reports/khotab-material-family-phase5-browser/`, with `browser-results.json`:

| # | Screenshot |
|---|---|
| 01 | default selection |
| 02 | select all, disabled member skipped |
| 03 | empty selection blocked |
| 04 | conflict marked on its row, values and selection kept |
| 05 | success |
| 06 | forged target refused |
| 07 | edit-page panel, read-only |
| 08 | historical material, no panel |
| 09 | narrow 390 px |
| 10 | video-only admin, audio member absent |

**Checks covered:**
- RTL;
- current-member indicator;
- hidden marker;
- actual counts;
- select-all and individual selection;
- the disabled member;
- client empty-selection guard;
- conflict on the right row only, naming author, material and mirror;
- «جارٍ الحفظ…» while in flight, and a second click sent nothing;
- the success message;
- the forged target;
- the edit page;
- the historical page;
- the narrow layout (panel within the viewport, rows stacked);
- the video-only admin.

**The demo restriction** (`W2A_CONC_DEMO_DENY_AUDIO_MIRRORS`, harness router only) shows the disabled state (§25.2).

**Narrow screen:** the panel fits. The existing mirror table above it already overflowed at 390 px; it is unchanged.

**Phase 4 screenshots reviewed:** no visual defect found. They are RTL, with the conflict on its row and values kept. Cosmetic only: the small «حذف» buttons and the narrow size field.

**Natural archive.org creation workflow:** not exercised; it stays on the pre-release checklist (§16.2).

### 25.11 Persistent harness (D35)

- **Location:** `tests/Concurrency/`. Instructions are in `README.md` and `browser/README.md`; the lost scenarios are in `RESTORATION.md`.
- **Suites:** `phase4`, `corrections`, `phase5`.
- **Results:** `results/phase4/` (the original Phase 4 runs) and `results/phase5/` (every run of this phase, per engine and setting, plus perf).
- **Not part of `php artisan test`.**

### 25.12 Regression

- **Full Pest suite:** 4,608 tests; **4,555 passed**, 52 skipped, **1 failed**: the acknowledged `DeploymentInstallerControllerTest` environment issue, unchanged and not suppressed.
- **PHPStan** (level 5, whole project): 0 errors. **Pint:** passed on all changed files.
- **Regression found and fixed:** `ReportingHarness`'s fixture lacked the family tables, which the mirror page now reads; 4 `KhotabLinkReportPhase2Test` cases returned 500. This matches the production rule that the family migration runs before the code (§16.2).

### 25.13 Remaining risks and open decisions

1. **Restoration before release:** the lost Phase 1 / 1B / 1C / 3 scenarios (`RESTORATION.md`) must be rebuilt and run on every configuration.
2. **Links with 4-byte characters:** a pre-existing 500 in OLD's duplicate query on both engines (§24.1, §16.2). **Owner decision:** whether to add a validation message.
3. **Visibility definition (D14):** an admin holding `khotab.addmirror` but **no** media permission sees no other member; only the current material keeps its single-page behaviour. This is conservative and as specified.
4. **"Visible but not modifiable":** never occurs with today's permissions, because `khotab.addmirror` is unscoped. The UI and the server support it for any future authorizer restriction.
5. **D32:** the gap was reachable only by external writers. The fix re-checks on the locked row; external writers stay outside the protocol (§16.2).
6. **Contention:** the largest family insertion holds its authors' locks for about 0.1 s locally **[P]**.
7. **Carried forward:**
   - migration before deployment;
   - audit-consumer check **[P]**;
   - counter-repair UX (mandatory);
   - D28 resolution;
   - production pre-checks;
   - the archive.org browser check;
   - the installer test failure.

### 25.14 Historical data, GRX, Anasheed and the environment

- **`olddb`:** only read (structure dump; final check). 292,592 materials, max id 298,784, checksum `1132539436`, 426,052 mirrors; no family or harness table. Unchanged.
- **GRX:** the five runtime files are identical (`7524f09c…`, `7acfeffa…`, `70a64a32…`, `0773e83e…`, `18e07723…`).
- **Anasheed:** no file changed.
- **Production:** not accessed.
- **Git:** nothing staged or committed.
- **Local SQLite database:** untouched; the browser used a copy in the harness `var/`.
- **Data:** no historical material or mirror was modified, no family was backfilled, and no orphan membership was removed.
- **Disposable environments:** removed after the runs with `bin/env-down.sh`, together with every `var/` secret.

### 25.15 Readiness for the next phase

**Ready.**
- The family panel and the explicit, atomic, lock-correct family mirror insertion are verified on every configuration.
- The corrective decisions are in place, and the harness is persistent.
- **Not started:** bulk material deletion, the counter-repair UX, and the next phase.

### 25.16 Owner acceptance (2026-11-29)

Phase 5, the D31–D35 corrections and the reported test results were accepted. Phase 6A (D36), 6B and 6C were authorized in sequence (§26).

---

## 26. Phase 6 implementation record — D36, explicit family bulk deletion, counter-repair run (2026-11-29)

Each part passed its tests before the next started: 6A (D36), then 6B (bulk deletion), then 6C (counter-repair run).

### 26.1 Phase 6A — D36: safe mirror link validation

**Root cause** (live settings, local `olddb` structure and the disposable engines):
- `nuke_islamic_mirror.link` is `utf8` (= `utf8mb3`, ≤ 3 bytes per character) with `utf8_unicode_ci`.
- `main` connects with `utf8mb4` / `utf8mb4_unicode_ci`, and strict mode is on.
- OLD's per-author duplicate query compares the column with the bound literal. A literal holding a character outside the Basic Multilingual Plane (U+10000+: emoji, CJK extension B) cannot be converted to the column's charset, so both engines raise "Illegal mix of collations": 1267 for `=`, 1270 for `IN`. Before D36 this surfaced as a 500, before any write.
- The insert itself would fail in strict mode (1366).
- Invalid UTF-8 fails the same way.

**Fix:**
- **Validation:** `KhotabMirrorWriter::supportsLink()` decides from the live column. On `utf8mb3` it refuses U+10000–U+10FFFF and invalid UTF-8; a `utf8mb4` column would accept them. The SQLite test fixture is held to the production `utf8mb3`.
- **All three paths:**
  - **Request:** `StorableMirrorLink` is added to `StoreKhotabMirrorRequest::fieldRules()['link']`. That covers the single mirror page, every creation mirror row, and the family path.
  - **Actions:** a check that refuses *before* any transaction or query on the data — `InsertKhotabMirrorAction`, `InsertKhotabFamilyMirrorAction`, and `KhotabCreationMirrors::assertStorable()` in the three creation actions.
  - **Message:** «تحتوي الوصلة على أحرف لا يدعمها نظام التخزين الحالي. يرجى استخدام رابط مُرمّز بشكل صحيح.», on its own key (`link` or `mirrors.N.link`).
- **What does not change:**
  - Nothing is converted, truncated or percent-encoded.
  - Percent-encoded links (`%F0%9F%98%80`) and Arabic or other BMP links are accepted as before.
  - No database exception is caught.
  - No schema, charset, collation or connection change.
  - Stored links are untouched.
  - D31 is unchanged: the database still decides equality for supported links.

**Verification:**
- `KhotabMirrorLinkValidationTest`, 6 tests, all three paths:
  - the message on the right key;
  - values and selected targets preserved;
  - atomic rejection (every table identical);
  - percent-encoded and Arabic links accepted;
  - D31 duplicates still refused;
  - the action guards without a request.
- Real engines, `scenarios/phase6a.py` (D36a–d, 4 / 4 on MySQL 5.7.44 and MariaDB 10.11.19 with snapshot isolation OFF and ON):
  - an emoji and a CJK-B link refused with the message on every path, never a `QueryException`, nothing written;
  - Arabic and percent-encoded links accepted on every path;
  - an Arabic duplicate refused on the single and family paths.

### 26.2 Phase 6B — explicit family bulk deletion

**Flow** (design §6, with the owner's Phase 6 requirements):
- **Entry point** — the material's delete page, unchanged «نعم متأكد» (S1), plus a separate portlet «حذف مواد مرتبطة (عملية منفصلة)»:
  - shown only when the material has a verified family with another member this admin may view;
  - nothing ticked by default; the current material is deleted only if ticked (D15);
  - disabled «لا تملك صلاحية» for visible members that cannot be deleted; non-viewable members never rendered;
  - «تحديد كل المواد المتاحة» (enabled members only) is distinct from the scope «كل المواد المرتبطة (العائلة كاملة)»;
  - the read-only family panel on the edit page links to it («حذف مواد مرتبطة…»).
- **Review** — `POST …/items/{item}/delete/review`, then `GET …/delete/review`; a GET never deletes. `KhotabFamilyDeletionReview` resolves everything from the database:
  - the verified family;
  - authorization per member (`KhotabFamilyAccess::canDelete()`: section view + `khotab.delitem`);
  - the whole-family scope is refused as a whole when any valid member is not deletable: «لا يمكن حذف كل المواد المرتبطة: لا تملك صلاحية حذف بعضها…» — never reduced, and nothing about which member;
  - selections are validated (empty, repeated, forged, unrelated, historical, unknown).

  The review page shows:
  - each target's id, title, current sheikh, section, hidden marker, series/group and actual mirror count;
  - the number of materials;
  - the visible members that stay;
  - the irreversible warning;
  - exactly what is and is NOT deleted under the existing rules: mirrors stay orphaned, comments, files on disk and remote content stay;
  - an acknowledgement checkbox, the typed count, «إلغاء والرجوع».
- **Confirmation (D16)** — `KhotabBulkDeleteConfirmation`:
  - **Storage:** the reviewed payload lives server-side in this session, one per session; a new review replaces it.
  - **Bindings:** the admin, the route material, scope, sorted ids, family, a fingerprint per target, and expiry after 10 minutes (application clock).
  - **The form** carries only the nonce, the checkbox and the typed count; CSRF applies.
  - **Consumption, before execution:** removed from the session, then an atomic `Cache::add` claim (file store, exclusive lock). A replay — even with a stale session copy written back — and a simultaneous second submission are refused as already used.
  - **Token lifecycle:**

    | Event | Token |
    |---|---|
    | form error (checkbox, count) | **kept** (same review page) |
    | stale / unauthorized target, database failure, success | **consumed** — a fresh review is required |
    | deadlock retries (up to 3) | inside the single consumed run, rolled back between attempts |

- **Execution** — `DeleteKhotabFamilyItemsAction`, one `main` transaction, never a loop of committing single deletes, never nested:
  - **Locks, canonical order:** L1 targets ascending → L2 their series → L3 groups → L4 authors → L5 their member rows (point locks), then the family row. Every lock comes before the first plain read.
  - **Revalidation on the locked rows** — the whole operation is refused on any difference («تغيّرت المواد منذ المراجعة — لم يُحذف شيء…», or 403):
    - existence;
    - verified identity (`material_time = time`);
    - membership of the reviewed family; the family row exists;
    - authorization on the locked section;
    - the fingerprint: id, time, author, section, hidden, series, group, location, title, link and the actual mirror count, as the first plain read;
    - for the whole family, the current verified member set equals the reviewed one.
  - **Writes, per target ascending,** through `KhotabItemDeletion` — the single delete's own statements, extracted:
    - the row, group and series `count-1`, author `vedio|audio-1`, the three location recounts;
    - membership removal (D1); the family only when its last member row goes (D2 — an externally orphaned row keeps it, D13), with `del_family`;
    - `del_item` with its existing fields + `family_id`, `bulk_id`, `scope`;
    - then one `bulk_del_item` (`family`, id) with `bulk_id`, `scope`, `confirmed_ids`, `deleted_ids`, per-target authors, `route_item`, `family_removed`.
  - **Not done:** no filesystem or remote effect, no mirror, comment or file removal (D18), no promotion (D29).
  - **Redirect:** the route material's page; or, when it was deleted, its series / group / author page as the single delete does. The flash lists exactly the deleted ids («تم حذف مادتين: #…»).

**Single-delete parity:**
- `DeleteKhotabItemAction` keeps authorization, discovery, transaction and locks, and calls `KhotabItemDeletion`.
- A statement-log capture, before and after the extraction, is byte-identical, covering SQL + bindings, every affected table's final state, audit rows and flash messages. The cases: a series material without a family, a non-last member, the last two members with family removal. Evidence: `tests/Concurrency/results/phase6/single-delete-parity-{before,after}.json`.

### 26.3 Phase 6C — the all-authors counter-repair run

**What stays the same:**
- The approved D22 algorithm (`RepairAllKhotabAuthorCountersAction`) is **unchanged**: per-author transactions, the time budget, phase 2 group reconciliation, audit and failure reporting.
- No timeout, budget default, index or configuration change; no queue, worker, scheduler or Redis.

**Start and steps:**
- **Start:** the panel's existing «إصــــلاح الـــعــدادات» control, with its confirmation, is the ONE explicit action. Its POST starts a run, or keeps this session's unfinished run (never restarted), and opens the progress page. That request repairs nothing.
- **Steps:** the page sends sequential `POST …/repair-counts/step` requests, one in flight. Each is one call of the approved action, resumed from the previous progress. The step continues to completion if the connection drops (`ignore_user_abort`).

**Run state (`KhotabRepairSweepRun`):**
- **Session:** a random run id.
- **Cache (the existing file store), TTL one hour after the last step:** the action's progress, the sequence number, counters, request statistics.
- **Per admin:** the last run id, so a NEW session can tell that a previous unfinished run is lost.

**Execution safety:**
- **One step at a time, application-wide:** a non-blocking `Cache::lock`. Another tab or a repeated click gets `busy` and executes nothing.
- **Sequence numbers:** the client's must equal the run's (re-read under the lock). The previous number gets the stored result **replayed**; any other number gets `conflict` and the current state.
- **Expiry:** an expired run (session gone, state gone, another admin) answers `expired`. The page explains it — «انتهت صلاحية عملية الإصلاح السابقة… ما أُصلح منها بقي محفوظًا» — and offers only a new explicit start. Nothing runs in the background, and the page says so.

**The page shows:**
- status, with «اكتمل … بنجاح» / «اكتمل … لكن تعذّر …» / «لم يكتمل …»;
- current phase, a progress bar, total, processed, successfully repaired (and changed), remaining, failed (ids);
- group-reconciliation status, series/group totals, number of requests.

**The client:**
- retries network errors with the same sequence number, with backoff, up to 5 times, then offers «متابعة الإصلاح»;
- waits on `busy` and adopts the state on `conflict`;
- stops with an explanation on an ended session (a manual redirect or non-JSON answer) or a 401 / 403 / 419;
- reloads only after a completed run.

### 26.4 Changed files (final SHA-256)

| File | SHA-256 |
|---|---|
| `app/Domain/Admin/Actions/Mirrors/KhotabMirrorWriter.php` (D36) | `f47d8d9785bd5f98db0547e703753f55fb8c63e1376d63ee239385362875b904` |
| `app/Domain/Admin/Actions/Mirrors/InsertKhotabMirrorAction.php` (D36) | `cfacf70873078aeddafecef7b421eef4d6ba02341678d091659cec46ea8577ea` |
| `app/Domain/Admin/Actions/Mirrors/InsertKhotabFamilyMirrorAction.php` (D36) | `13889fbe693cbea4bebd9522999a719007f62e4b64a0e9fd1221aab26868e982` |
| `app/Domain/Admin/Actions/Khotab/KhotabCreationMirrors.php` (D36) | `1d50b69cb61d849fa8cfc526d449784329a6e3e808933f5a11e2d47327637b24` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabAuthorItemAction.php` (D36) | `e25f721a13f6f23054ffae2bb7735dd774c4f9af4f2ee073de71dc5cf574b07c` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabItemAction.php` (D36) | `a4bbcf986d0ed71142f7bae699150e17c529c46ae6900bab01d47442042b16bf` |
| `app/Domain/Admin/Actions/Khotab/InsertKhotabSeriesItemAction.php` (D36) | `3a6c252153bd4d8d5bffab579f9b37a9981c4f5e24d3640948891bd44f9bec44` |
| `app/Domain/Admin/Http/Requests/Mirrors/StorableMirrorLink.php` (new, D36) | `691ce2f014db438a729d2940ab51cc4f3fe8f935b91a321108bea2adc0e97d0d` |
| `app/Domain/Admin/Http/Requests/Mirrors/StoreKhotabMirrorRequest.php` (D36) | `d36918a2991c9b642e973e5b460e62a403e415dd1ea50844ef01ec9d4e898a32` |
| `app/Domain/Admin/Actions/Khotab/KhotabItemDeletion.php` (new, 6B) | `b72ca3d1671db24d0a2d368620d315eba878fec24a5678665e4044779bdcfeeb` |
| `app/Domain/Admin/Actions/Khotab/DeleteKhotabItemAction.php` (6B, parity) | `c048dcfa2d00f0fa919bfbc80eda5d94340f31236c337e3a1dd40fb48569047f` |
| `app/Domain/Admin/Actions/Khotab/DeleteKhotabFamilyItemsAction.php` (new, 6B) | `7f2fbceb9fdc5aa63d3b0f9d297fc4a8341b9f3776db6803b5cf1099efbaa00d` |
| `app/Domain/Admin/Actions/Khotab/KhotabFamilyDeletionReview.php` (new, 6B) | `c1f9f4b54d66b29d259a25c6a5fc077b1c07fa754a1b46a7f4d317c5f3943cf5` |
| `app/Domain/Admin/Actions/Khotab/KhotabBulkDeleteConfirmation.php` (new, 6B) | `ba589c6a60fb98dd65f6b283d5268455970a0f1c2390dcf86d1f96dc4ddac376` |
| `app/Domain/Admin/Actions/Khotab/KhotabBulkDeletionStale.php` (new, 6B) | `fde987367af3be4a77d9f801472b2f9e9c5cfd953ac5bb59fc4cccf889039600` |
| `app/Domain/Admin/Actions/Khotab/KhotabFamilyPanel.php` (6B) | `901d06d27c18d0694bda86d46ae4c0a441688a2fd5cbd06fa6ddac9d32ca3242` |
| `app/Domain/Admin/Actions/Khotab/KhotabFamilyMemberView.php` (6B) | `fc81bbb51b21075aef953bcd934fe7401d72aff5d6c90048e0304f025dca529d` |
| `app/Domain/Admin/Support/KhotabFamilyAccess.php` (6B) | `915a47d1975fae707545a5787a4b2dc289a5bbe3141a4b9b8d6fd2e627610885` |
| `app/Domain/Admin/Http/Requests/Khotab/ReviewKhotabFamilyDeletionRequest.php` (new, 6B) | `afbc03fd97c0a9b99dd2ad4f07d1b6db7d5c57c5f274d25cc310ef43641e34aa` |
| `app/Domain/Admin/Http/Requests/Khotab/DestroyKhotabFamilyItemsRequest.php` (new, 6B) | `03271c794fd568b8ead73c92cd3a4bacb85a99c335c3314de394916e9f98cbc8` |
| `app/Domain/Admin/Http/Controllers/KhotabItemAdminController.php` (6B) | `99dbd1ee8dc0c0acd9485ade4b4a70a7a85a86bb90a1b572203077b97e4a8d7e` |
| `resources/views/admin/khotab/items/delete.blade.php` (6B) | `b309dbabf436f5ee9778c5c8b4ca65a77475b7f39a391ee446195348f7ddb230` |
| `resources/views/admin/khotab/items/delete-family-review.blade.php` (new, 6B) | `54980e148db2cf31a30ebb411360a6a6c9f1bf283d416d822acb89daf5283208` |
| `resources/views/admin/khotab/_family-panel.blade.php` (6B entry link) | `d2e0db230f761b6a221706e7680c384371515d56ffc370a861be391a03ee787e` |
| `app/Domain/Admin/Actions/Khotab/KhotabRepairSweepRun.php` (new, 6C) | `2c7cb675edf533b35b4b38209f6e5a7471871405b0c00df3454fdf064565f6dc` |
| `app/Domain/Admin/Http/Controllers/KhotabMainAdminController.php` (6C) | `2c41bfec2b320ea96cb8fd815932b3a199af4cde39ba6fa6b836daef8f18b8f5` |
| `resources/views/admin/khotab/main/repair-counts.blade.php` (new, 6C) | `409a08785fd3433da5262016de8747cfe7e971c70002e447c817a951a977572b` |
| `routes/admin.php` (6B, 6C routes) | `b07430172cc1eb6b26053eb96206d9bc0b9b6b8f7749f74e4ccc6a497464b864` |
| `tests/Feature/Admin/KhotabMirrorLinkValidationTest.php` (new, 6 tests) | `ce426fbd9ffd7fe2d2ed34d2d34e4ae1c3b6ad4cf71024830a51d66e23d97c1f` |
| `tests/Feature/Admin/KhotabFamilyBulkDeletionTest.php` (new, 27 tests) | `501c85919a331fa0ec9420d2a291cde311bd0b665ce692854433bc4259506ad4` |
| `tests/Feature/Admin/KhotabRepairSweepRunTest.php` (new, 11 tests) | `8633fc6d95d27402e15ff3be26d8bb162e8601bba775d3f892b927f8581fdee1` |
| `tests/Feature/Admin/KhotabLockProtocolPhase1cTest.php` (sweep tests via the run) | `5f9db139d6cc5b94d43dbfa617d910c7260b7403f8658ef9d3a2d44bd2ff677e` |
| `tests/Feature/Admin/KhotabMainPanelParityTest.php` (sweep test via the run) | `e77bf8e31fbb440417e6fedcc7301c2686fd4fb131d335c09d96db99c1c3d35b` |
| `tests/Support/RepairSweepDriver.php` (new) | `c92a181ee343c5b04a41ce977a5ad566c66d0d9ec4c28dcdaa6494d3fc83c257` |

| Harness file (`tests/Concurrency/`) | SHA-256 |
|---|---|
| `bin/dump-structure.sh` | `8cb6a2868c2dcdc29b1ee2b094a11b892d51bca460d581ee9a5ad315b3038d0e` |
| `bin/env-down.sh` | `8d81d70b5ead5b77c7de8cf021ea4d58c757b1d13f184345a3bd39347677ac6d` |
| `bin/env-up.sh` | `d3fb668d84e859c32c1a41952f25278181037c674a25e01e9a8a1e82a6df969f` |
| `bin/snapshot-isolation.sh` | `3a6f77fd8129478a98141b83ef4d067a59a0741a0c17d341c02bef36765717d3` |
| `browser/phase4.mjs` | `68ba77100ae096e26480e1cc9b7ef68c3f10c06b273f27632da68eb04ec9a4cb` |
| `browser/phase5.mjs` | `60947e3b7f9dd3126243abbdd8e85466b0027c24febf6a692e5144a1cfeb11d5` |
| `browser/phase6b.mjs` | `dbded29e63739c4209ddb0de298e981f2f78a4bc211d578c4b71cb9e65856794` |
| `browser/phase6c.mjs` | `a7e71b5aa562adbe8d74d59b02cdfe0903f5b92a976026d03cc52fb121f34399` |
| `browser/README.md` | `e59957da349d54774b7b98c0bb3f74b18148344916ea6275cdc2996827785766` |
| `browser/router.php` | `a3ded5dc41731f0cde502bbcf64e9c5f7c13500232b41b3a9fc41207049b0062` |
| `browser/seed.php` | `030fe19b3161e39ea453939a658aee5c8537f59330416941795124f07abe2571` |
| `browser/serve.sh` | `c34ecd3b967916888af3e7fbdf030fe4ad107fbdf6a76b18e4de6bcc1b55edc5` |
| `fixtures/legacy-structure.sql` | `153222e5a26d6f2e8a4929d5f1e8beec3e5949172340281f9573fa49eac03a14` |
| `.gitignore` | `4e8ae014fdd9f8e802177bbcdfa28c3ddde6301f26ff71989963e4cfbc380331` |
| `lib/boot.php` | `d256b13d9c3557aca2abff527df74c24a293d168421ea756b66c238d66296792` |
| `lib/conc.py` | `7c2f0e9a664c3d9b4e0e274b9047a010ed8f3af5598d5e12dece61ade08e5e0b` |
| `lib/env.php` | `4301bf11879d6828085db1fd0ad7602c937ab007acb538be42888ef4a36261c9` |
| `lib/mig.php` | `df9fe47390a47ef8f038e2992ddcfdeb65bbe5f7d9141177a9b1c2c6d8c5edf4` |
| `lib/sql.php` | `370df5051f7c3431110c85892a325f0d6bff3fce18eacaa96b0536908b8bb8e3` |
| `lib/worker.php` | `03bb70d48ab6c27b7637ecada0096315d4a1e0bf98609d5a5ee859124a75b54f` |
| `perf.py` | `8b039ea2de7d72ff58b62162d6eb76f129016f86f7770d1b39e524f912b58a11` |
| `README.md` | `82fb22818aeb591a3b8979595ac252510b2286271b6dbdce56c127b83abcb6b9` |
| `RESTORATION.md` | `4f55bc5f871b6be220775c4257aa887bb3460ed5fe67c907221a2244295ab824` |
| `run.py` | `eb2a18117525befbeaa8f0fcd60283b943a30bf1f1f0a44fbe4ea935c491bf0c` |
| `scenarios/corrections.py` | `498a06d5dc54e437d3ef22bfb681cdadb4da496f1defbb97e095af5aff197a66` |
| `scenarios/phase4.py` | `13058c1ceab8e7305489f6c92f6806a6ce94f3d3147be9aea9fb53e1b80cb345` |
| `scenarios/phase5.py` | `0d174a306d044015f9afa9ebb2d0856f7d61abd2d80b39c7dd65c11bd47c2aef` |
| `scenarios/phase6a.py` | `5f783201701b4799e72641f98170cc4aac0b330aab73e102e1e25a0698575b8f` |
| `scenarios/phase6b.py` | `7898f88457ee5a68e7927855cb7d13a4a97acf0f914aac8125f7769338b7c7ee` |
| `scenarios/phase6c.py` | `c2fed10c3dbea3465ee7bf1e2bf07e6239a15e30ec62afb5324a687773d548d8` |

The screenshots and results are in `docs/reports/khotab-material-family-phase6-browser/` and `tests/Concurrency/results/phase6/`.

**Untouched:**
- `KhotabLockProtocol`, `KhotabMaterialFamilies` and `RepairAllKhotabAuthorCountersAction`;
- no migration;
- GRX and Anasheed files.

### 26.5 Tests (SQLite, through the routes)

- **`KhotabMirrorLinkValidationTest`** (D36): 6 / 6.
- **`KhotabFamilyBulkDeletionTest`:** 27 tests, 36 cases with datasets, covering the owner's list 1–36:
  - parity and separation;
  - historical material;
  - no default selection;
  - one / subset / all / without current / primary;
  - singleton; last-member removal; preservation;
  - orphaned membership kept (D13);
  - hidden; unauthorized (absent, refused); whole family refused;
  - forged / unrelated / repeated / empty;
  - checkbox; count; expiry; other admin / material / session; tampered nonce;
  - GET never deletes; replay; written-back session copy; claim atomicity;
  - deleted / reassigned / edited / hidden / mirror added / section changed / family changed since review;
  - permission revoked (403);
  - forced failures on the final material, an author counter, the group counter, the bulk audit row;
  - audit correlation;
  - the 11-member family.

  **Mutation:** without the fingerprint check, 5 tests fail.
- **`KhotabRepairSweepRunTest`:** 11 / 11 —
  - one-click run over 13 authors and both phases with exact progress per step;
  - final state and audit identical to the approved one-call sweep;
  - partial failure reported;
  - interrupted response replayed, not re-executed;
  - busy / conflict / no restart on a second start;
  - reload offers continue and runs nothing;
  - expired session / state, and a new session told the run is lost;
  - authorization on every endpoint, another admin's run refused, CSRF (`web`) middleware;
  - nothing in the background.
- **Updated:** the existing sweep tests (`KhotabLockProtocolPhase1cTest`, `KhotabMainPanelParityTest`), now through the run.

### 26.6 Real concurrency (disposable databases; `tests/Concurrency/`)

**Final regression on the final code — every suite, every configuration** (`results/phase6/final/`):

| Suite | MySQL 5.7.44 | MariaDB 10.11.19, snapshot isolation OFF | MariaDB 10.11.19, snapshot isolation ON |
|---|---|---|---|
| phase4 (13) | 13 / 13 | 13 / 13 | 13 / 13 |
| corrections (5) | 5 / 5 | 5 / 5 | 5 / 5 |
| phase5 (17) | 17 / 17 | 17 / 17 | 17 / 17 |
| phase6a (4) | 4 / 4 | 4 / 4 | 4 / 4 |
| phase6b (18) | 18 / 18 | 18 / 18 | 18 / 18 |
| phase6c (3) | 3 / 3 | 3 / 3 | 3 / 3 |

**Phase 6B (X1–X11, 18 scenarios), each in both orders where meaningful:**
- overlapping bulk deletions;
- against the single delete;
- against the ordinary mirror insert;
- against the family mirror insert;
- against reassignment;
- against a material edit (hidden);
- against a creation in the target's series (counts exact);
- the same confirmation submitted twice — atomic claim, exactly one deletion — and, without the token layer, the second run waits and refuses;
- the last members deleted concurrently by bulk + single delete — the family removed exactly once, `del_family` once;
- a forced deadlock, retried as a whole — one `del_item` per target, one `bulk_del_item`;
- the 11-member family deleted while a new family is created — the creation never waits (34 ms).

Every concurrent scenario observed a LOCK WAIT, except the atomic-claim case, which is decided by the claim. The invariants after every scenario add series and group counts and bulk-audit correlation.

**Phase 6C (C1–C3):**
- the step-by-step run (18 steps) ends byte-identical — every author, group, series, material and audit row — to one uninterrupted sweep;
- unrelated creation, mirror add and delete during a step take 25–100 ms;
- a creation for the author being repaired waits for that author's transaction; counters exact.

### 26.7 Browser verification (headless Chrome; local server; disposable MySQL)

- **Bulk deletion** — `docs/reports/khotab-material-family-phase6-browser/bulk-deletion/`, 10 screenshots, **21 / 21** checks:
  - RTL;
  - single / bulk separation; nothing selected;
  - disabled non-deletable member (demo restriction); select-all-available;
  - empty selection blocked; whole family refused, nothing deleted;
  - review page contents; missing checkbox; wrong count; cancel;
  - stale review refused, and the consumed confirmation cannot be shown again;
  - «جارٍ الحذف…» double-submission protection; exact success message, one deletion;
  - narrow delete and review pages;
  - video-only admin sees no audio member.
- **Counter repair** — `…/counter-repair/`, 7 screenshots + `measurements.json`, **19 / 19** checks, 313 authors, test budget 1 s:
  - the control and confirmation open the page; progress while running; both phases complete with one click;
  - requests never overlap; counters exact; audit rows = changed authors + the phase-2 row;
  - reload offers continue and sends nothing;
  - three simultaneous requests for one step: exactly one executed;
  - lost connection (offline): retried and completed;
  - logout mid-run: stopped with the explanation;
  - after re-login: «لا يمكن متابعتها», only a new start, nothing ran meanwhile; a new start completes;
  - narrow screen.

### 26.8 Performance (local; median of 3; action call only unless stated)

| Operation | MySQL 5.7 | MariaDB 10.11.19 |
|---|---|---|
| single delete (family member) | 28 ms / lock 17 ms / 11 statements | 23 / 14 / 11 |
| bulk deletion, 1 target | 22 / 18 / 11 | 24 / 19 / 11 |
| bulk deletion, whole family of 3 | 44 / 39 / 30 | 44 / 40 / 30 |
| bulk deletion, whole family of 11 | 93 / 89 / 94 | 107 / 102 / 94 |

**While the maximum deletion holds its locks for 2 s:**
- unrelated mirror add, delete and multi-author creation: 21–62 ms;
- a mirror add on a held member waits (~1.6 s) and is refused as missing (D21).

**Counter repair, 313 authors:**

| Budget | MySQL 5.7 | MariaDB 10.11.19 |
|---|---|---|
| default 25 s | **one request**, 3.7 s | 3.2 s |
| test budget 1 s (browser) | 4–6 requests, 3.6–5.4 s in total, peak request 1.1 s | — |

Production timing with ~736 authors and the real material volume is **[P]**.

### 26.9 Persistent harness additions (D35)

- `scenarios/phase6a.py`, `phase6b.py`, `phase6c.py`;
- fixture `p6c`;
- worker operations `bulk-review`, `bulk-execute`, `sweep-step`;
- `perf.py phase6b`;
- `browser/phase6b.mjs`, `phase6c.mjs`;
- the seed for `phase6c`;
- results in `results/phase6/` (`final/` = the final regression on the final code);
- `README.md` updated.

The fail-closed contract is unchanged. `RESTORATION.md` is unchanged: the lost Phase 1 / 1B / 1C / 3 matrices remain for the final verification phase.

### 26.10 Regression

- **Full Pest suite:** 4,652 tests; **4,599 passed**, 52 skipped, **1 failed**: the acknowledged `DeploymentInstallerControllerTest` environment issue, unchanged and not suppressed.
- **PHPStan:** 0 errors. **Pint:** passed.

### 26.11 Remaining release requirements, risks and decisions

1. **Final verification phase:**
   - restore and re-run the lost matrices (`RESTORATION.md`);
   - re-run every suite on the release candidate;
   - the natural archive.org browser check;
   - the production checks **[P]**: snapshot isolation, external writers, indexes, timings, audit consumers, shared cache store.
2. **4-byte characters outside D36's scope (pre-existing, unchanged):**
   - the *main material link* at creation (its duplicate query compares the `utf8` `nuke_islamic_khotab.link`);
   - free-text fields such as the mirror comment.

   They still fail with a database error. **Owner decision:** whether to extend D36's validation to them.
3. **Session-bound confirmations and runs:** a new login invalidates a pending bulk-deletion confirmation, and a repair run cannot be resumed across sessions — explained on the page, never restarted silently.
4. **Cache store per host:** see §16.2.
5. **Category index:** the review page states that categories are removed with the material. That relies on production's `fk_khotab_category` CASCADE and trigger (§6.5) — no application code; verify on production **[P]**.
6. **Carried forward:**
   - migration before deployment (mandatory);
   - audit-consumer check, now also for `bulk_del_item` and the `bulk_id` / `scope` keys;
   - D28's resolution;
   - the installer test failure.

### 26.12 Historical data, GRX, Anasheed, environment

- **`olddb`:** only read (structure; final check). 292,592 materials, max id 298,784, checksum `1132539436`, 426,052 mirrors; no family or harness table. Unchanged.
- **GRX:** the five runtime files are identical (`7524f09c…`, `7acfeffa…`, `70a64a32…`, `0773e83e…`, `18e07723…`).
- **Anasheed:** no file changed.
- **Production:** not accessed.
- **Git:** nothing staged or committed.
- **Local SQLite database:** untouched.
- **Data:** no historical material or mirror modified, no family backfilled, no orphan membership cleaned up.
- **Locking work not reopened:** `KhotabLockProtocol`, `KhotabMaterialFamilies` and `RepairAllKhotabAuthorCountersAction` match their recorded checksums.
- **Disposable environments:** removed with `bin/env-down.sh` (database, user, MariaDB container), with every `var/` secret, cache, browser copy and Chrome profile.

### 26.13 Readiness for final verification

**Ready.** Phase 6A, 6B and 6C are implemented and verified on every configuration; nothing of the final verification phase has started.

---

## 27. Final verification record — feature freeze (2026-11-29)

### 27.1 Phase 6 acceptance and feature freeze
The owner accepted Phase 6A, 6B and 6C with the reported results (2026-11-29); D1–D36 remain binding. The project entered **FEATURE FREEZE — FINAL VERIFICATION**: only bounded corrections for correctness, security, data integrity, compatibility or release readiness. The two made are D37 and the D38 correction below. The complete evidence is in **`khotab-material-family-final-verification.md`**; the production read-only checks are in **`khotab-material-family-production-readonly-checks.md`**.

### 27.2 D37 — storage-compatible input validation
Confirmed on MySQL 5.7.44 and MariaDB 10.11.19: a 4-byte character in the material link (1267 in the duplicate lookup), title, description, `MoreInfo` / `notes`, meta keywords, meta description (1366) or the mirror comment (1366) was a 500. `KhotabStorableText` decides from the live column charset (`utf8mb4` accepts everything; verified with a disposable utf8mb4 column), refuses with field-specific Arabic messages in the form requests and again before any transaction in the actions; values preserved; nothing converted. Files: `app/Domain/Admin/Support/KhotabStorableText.php` (new); `StoreKhotabItemRequest`, `StoreKhotabMirrorRequest`, `KhotabCreationMirrors`, the three creation actions and both mirror insertion actions (guards). Tests: `KhotabStorableTextValidationTest` (5), suite `d37` (5).

### 27.3 D38 — cache locking and execution safety
File-store facts: `add()` is an `flock`-guarded check-and-write (atomic per host and local filesystem); lock release is check-then-delete (Laravel's window); per host only. **Correction:** a repair step now claims (run, sequence, attempt) with `Cache::add` before executing; a claimed step whose result was never saved stops the run as *uncertain* (never re-executed automatically); «متابعة الإصلاح بعد الانقطاع» (`recover`) repeats the slice explicitly under a new attempt; only the owning attempt writes the state. Correctness no longer depends on the lock lifetime (`budget + 300 s`). Not exactly-once: an uncertain slice runs again once, on request, idempotently (counters and audit written only where they differ). Files: `KhotabRepairSweepRun`, `KhotabMainAdminController::repairCounts`, `repair-counts.blade.php`. Evidence: three new feature tests; HTTP H7–H14 (kill after commit before the state write, lost response, cache loss, a step outliving its lock); browser.

### 27.4 D39 — category consequences
No application code writes `khotab_category_index`; `fk_khotab_category` (CASCADE) and `trg_khotab_after_delete` do, inside the deleting statement. Verified: removal on bulk and single deletion, full restoration when a bulk deletion fails part-way, either mechanism alone sufficient (suite `d39`). Production: the delete trigger is confirmed (2026-11-25); the cascade is not — §1.4 corrected; release gate (checklist 2.7). The harness now installs production's NULL-safe update triggers.

### 27.5 D28 — closed
Accepted fail-safe behaviour (owner, 2026-11-29): reject, roll back everything, keep the stale membership, never attach a new material to an old family, no automatic deletion or repair, explicit retry; investigate only if real cases recur. The `material_id + material_time` limitation (same-second id reuse) stays documented. No further identity infrastructure. Verified again by FC9 on all three configurations and by the rollback rehearsal.

### 27.6 Results (summary)
Restored matrices (Phase 1, 1B, 1C, 3 — 60 scenarios, `tests/Concurrency/RESTORED-SCENARIOS.md`) and every existing suite on MySQL 5.7.44 and MariaDB 10.11.19 with snapshot isolation OFF and ON, small and large fixtures; real HTTP through Apache + mod_fcgid / plain CGI; browser 113 / 113 including the natural archive.org workflow; large-data counter repair on the real-data copy; GRX corpus 86,631 exports identical to the approved baseline; migration and code-rollback rehearsal 9 / 9 steps; full Pest suite with the known environmental installer failure only. Figures: final report §4–§15.

### 27.7 Remaining production release gates
Backup verified; category cascade / delete trigger present; cache store, path, ownership, local filesystem and single web server; PHP handler, limits and timeouts; isolation, indexes, charsets, privileges and name conflicts; external writers; audit consumers; an atomic code switch after the migration (final report §19). Readiness: local implementation and verification complete; ready for the owner's production pre-checks; **not** ready for release packaging or deployment until those gates and the owner's review.
