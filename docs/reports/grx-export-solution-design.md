# GRX export — solution design (Phase 3)

**Date:** 2026-11-26 · **Baseline:** `main` at `8fc84f8` · **Status:** ADR-GRX-01 – ADR-GRX-04 decided; **implemented and verified locally 2026-11-28** (§17–§20); not deployed.
**Inputs:** `grx-export-encoding-investigation.md` (Phase 1 + Phase 2 reconciliation), the owner's read-only production evidence (2026-11-26), and new read-only local analysis (local `olddb`, scratch prototype; no runtime code, data, schema, logging or `robots.txt` change).
**Legend:** **[C-prod]** confirmed on production · **[C-local]** confirmed locally · **[H]** hypothesis · **[U]** unknown.


## Decision record

| ADR | Decision | Status |
|---|---|---|
| **ADR-GRX-01** | Keep Windows-1256 and the existing GRX file format (D1), and adopt the layered, field-specific GRX export representation of §7 as the solution architecture | **APPROVED by the owner, 2026-11-26** — subject to the conditions below |
| ADR-GRX-02 | Character normalization per group (D2) — `grx-adr-02-character-normalization-review.md` | **Phase A APPROVED at design level, 2026-11-26** — groups A–L decided (F, G1, B, A, C, D with context-aware spacing, E, G2 reviewed contexts only, H, I controls vs whitespace, J, K, L); empty-name fallback and collision resolution deferred to the structural-integrity review; implementation and verification pending |
| **ADR-GRX-03 (Phase B)** | URL handling (Group M, D6) — §15, §15.11 | **APPROVED by the owner, 2026-11-26** with conditions: P1 + P2 + P3 for valid URLs; P4 deferred; P5 existing behaviour preserved; existing `%XX` never re-encoded; signed-URL protection policy defined and tested before implementation (§15.11); schemes, hosts, fragments, reserved characters and destinations never modified; database values and individual downloads unchanged; the three unencodable free-text values pending the structural-integrity review |
| Phase A confirmations | Group D spacing rule, Group G2 context-specific conversions, Group I whitespace / formatting-control handling (ADR document §11) | **CONFIRMED by the owner, 2026-11-26** |
| **ADR-GRX-04 (Phase C)** | GRX structural integrity — §16 | **AUTHORIZED 2026-11-28** (comprehensive fix); **implemented locally** — §17 |
| **ADR-GRX-03 addendum** | Retired archive.org storage-node links (`ia{n}.us.archive.org/{n}/items/…`) written as `https://archive.org/download/{item}/{file}` in the GRX only, via the unchanged shared `ArchiveOrgLink::normalize()` — §20 | **APPROVED by the owner, 2026-11-28**; implemented locally (§20); stored data unchanged |
| 144 invalid stored links | Existing data-quality issue (`grx-download-link-data-quality.md` §5) | **CLOSED by the owner, 2026-11-28** — outside the current release scope |
| **GRX comprehensive fix** | ADR-GRX-01 – 04 implemented, verified and finally reviewed locally (§17, §18); C13 (RFC 6266) and P4 completed (§19); storage-node rule (§20) | **technically ready**; to be included in the owner's combined production release — not packaged, not deployed |
| D3–D12 | §13 | pending |

**Conditions attached to ADR-GRX-01 (owner):**
- strict backward compatibility and regression safety;
- the solution stays **isolated to the GRX export**: no unintended change to other platform functionality, **database content**, **individual downloads**, **public pages**, **search** or **AdminCP**.

**Scope of the ADR-GRX-02 approvals:** exclusively the generated Khotab GRX file-name and folder representation; database content, website display, individual downloads, media content, search, AdminCP and Anasheed remain unchanged.

**Owner's manual production verification (2026-11-26):** `https://way2allah.com/category-series-12242-38.htm` → `https://way2allah.com/khotab-series-12242-38.grx` → **HTTP 500 Server Error**.

ADR-GRX-01 approves no character transformation, fallback form, structural fix, logging change or crawler measure; each remains a separate decision. It does not authorize implementation.

---

## 1. Executive summary

- **Problem.** `/khotab-series-{id}[-{cat}].grx` must emit Windows-1256 (owner decision #53). Titles, series titles and some links contain characters Windows-1256 cannot hold; the controller fails closed (HTTP 500 + one `ERROR` line). Production: 4,062 lines, 208 series, Nov 20–26 [C-prod]; the earliest line is the start of the log file, not of the problem [C-prod].
- **Root cause.** The #53/#54 allowlist is incomplete by design. A full inventory finds **134 unsupported code points** in **12 handling groups** across three fields (item title 105, series title 53, link 8) [C-local]. The reported case is U+06DB, a Quranic pause mark [C-prod].
- **Hidden defects found while designing (pre-existing, legacy-identical):** titles with CR/LF break the file structure while returning 200 (4 items); 3,775 titles carry TAB characters, invalid in Windows names; 86 series titles carry Windows-invalid characters used unescaped as the folder; 2,624 items already share a local file name within their series (GetRight would write them to the same path); 161 links *(corrected from 170)* have whitespace, non-ASCII or are not URLs at all; the "extension" of a non-URL link can be arbitrary text [C-local].
- **Recommended solution (not selected until approved): keep Windows-1256 and the file format; add a field-specific, layered export representation.**
  - Layer 0 — the existing #53/#54 normalization, unchanged; any string it already makes representable is emitted byte-for-byte as today.
  - Layer 1 — only for strings still unrepresentable: canonical composition (NFC), a targeted compatibility mapping for Arabic presentation forms, and an explicit, owner-approved table per character group.
  - Layer 2 — a visible, deterministic fallback (`_` per remaining character, logged) instead of failing the whole series.
  - URLs are never text-normalized: trim; percent-encode only non-ASCII bytes, spaces and controls; existing `%XX` untouched. Extensions are validated.
  - Structural safety: control characters (CR/LF/TAB) never reach a GRX line.
- **Prototype result on the full local catalogue (14,115 series):** failing exports **213 → 0**; **12,436 (88 %) byte-identical** to today; all 539 escalated titles keep their exact Arabic letter sequence; 0 structural errors; 2 titles use the visible fallback (Hebrew letters, a private-use glyph) [C-local].
- **Not recommended now:** UTF-8 (with or without BOM) as the default — GetRight's UTF-8 support is **unknown** [U]; caching; a new index (production already has `idx_ser_id_hidden`) [C-prod]; IP blocking.
- **Owner decisions are required** for each character group touching religious text, the fallback form, the optional structural fixes (TAB, folder, collisions, URL trimming), logging de-duplication, and crawler policy — section 13.

---

## 2. Reconciled production evidence

| Topic | Evidence | Status |
|---|---|---|
| Log window | `laravel.log` 109 MB, first entry 2026-11-20 04:43:13, first GRX error 04:43:18; `LOG_STACK=single`, `LOG_LEVEL=debug`; log directory 840 MB | [C-prod] — the 20 Nov "start" is the log file's start |
| Error volume | 4,062 lines; 208 distinct series; 554 with `item_id: null`; 1,637 whole-series, 2,425 category variants; 406–781 lines per day | [C-prod] (line counts, not verified unique requests) |
| Top series | 11121, 10068, 7312, 7310, 10000, 10108, 7303, 7313, 15598, 12242 | [C-prod]; **all 10 are in the local failing set**; 7303/7310/7312/7313 are the presentation-form series titles that log `item_id: null` [C-local] |
| Root cause example | item 211486 contains U+06DB at byte 37, title 62 characters | [C-prod] = local |
| Index | production has `idx_ser_id_hidden (ser_id, hidden)`; `EXPLAIN` → `ref`, ≈ 14 rows | [C-prod] — **the local copy lacks this index**; the Phase 1 missing-index hypothesis is rejected for production |
| Table | ≈ 280,095 rows, 132 MB data, 145 MB index | [C-prod] |
| `robots.txt` | `User-agent: *` / `Disallow:` | [C-prod] |
| Access logs (≈ 4 h, 26 Nov) | 2,572 `.grx` requests (≈ 15,000/day if steady [H]); 2,427 × 200, 144 × 500, 1 × 404; khotab 2,459 (137 × 500), anasheed 87, other 26; all GET | [C-prod] |
| Clients | 1,782 distinct IPs for 2,595 requests; max 15 per IP; 144 failed requests from 144 distinct IPs; SemrushBot 176, Bingbot 109, ShapBot 39, CogBot 3; most traffic browser-like | [C-prod] — no single-IP abuse; nature of most traffic unverified |
| GetRight user agent | not among the top agents | [C-prod] — does not prove GetRight is unused (files may be downloaded by a browser and opened later) |

Not attributable without request-level correlation: whether every HTTP 500 is this error (7 "other" 500s exist), and whether HTTP 200 files are structurally valid (they are not always — §4.2).

---

## 3. Confirmed findings vs unresolved hypotheses

| Confirmed | Unresolved |
|---|---|
| Error path, response (500 HTML), one log line per request (GET/HEAD) — [C-local] | Whether GetRight reads UTF-8 / UTF-8 + BOM lists [U] |
| Root cause class and the reported character — [C-prod] | GetRight's behaviour on duplicate destinations, trailing spaces/dots, `_` in names [U] |
| Inherited from legacy (empty 200 files) — [C-local] | Who the browser-like traffic is (people, link checkers, disguised crawlers) [H] |
| Production index present; query plan `ref` — [C-prod] | Exact production failing set (208 vs local 213) and field breakdown [P — after deployment via logs] |
| 134 code points, 3 fields, 10 groups — [C-local] | Whether the private-use glyph U+F079 stands for an honorific [U] |
| Structural / filename / URL defects in successful exports — [C-local] | |

---

## 4. Root cause analysis

### 4.1 Encoding failure
`CategoryDownItemsController` builds one UTF-8 string, then `iconv('utf-8','windows-1256')` strictly. Any code point outside Windows-1256 fails the **whole** export; `normalizeForWindows1256Export()` covers 24 approved code points (#53, #54) and only titles. Data entry brings in characters from Quran-typesetting fonts (Uthmani marks, KFGQPC-style tanween variants, ornate brackets), PDFs (presentation forms), word processors (bidi embeddings, zero-width characters), and social media (emoji, decorative brackets). Links and extensions are not normalized at all.

### 4.2 Pre-existing defects in "successful" exports (legacy-identical)
| Defect | Local extent | Effect |
|---|---|---|
| CR/LF inside titles | 4 items (e.g. 17116 «013 جلود السباع \r\n») | the `File:` line is split; an orphan `.mp4.GetRight` line follows — structurally corrupt file served with 200 [C-local, bytes inspected] |
| TAB in titles | 3,775 items, 1,392 series (mostly trailing) | invalid Windows file-name character |
| Series title (folder) with `< > : " / \ | ? *` | 86 series | invalid folder path (`:` can even address an NTFS stream) |
| Series title with control characters or `"` | 24 series | folder and `Content-Disposition` header damaged |
| Duplicate local names within a series | 2,624 items, 487 series | GetRight writes two different downloads to one path [U: overwrite / rename / prompt] |
| Links with leading/trailing whitespace | 124 | URL line and extension (e.g. `"rmvb "`) damaged |
| Links with non-ASCII path / internal spaces | 13 / 3 | today the URL is written in Windows-1256 bytes or with raw spaces — not a valid URI |
| Link field not a URL (a title, or text inside the host) | 21 | the item can never download; its "extension" is free text (series 11731 fails because of it) |
| Extension missing / malformed | 74 / 48 | `title..GetRight` or a name with spaces/garbage |

---

## 5. Character classification and proposed handling

The complete inventory — all 134 code points with name, category, field, frequency, representative example, proposed handling, reason, semantic loss and approval need — is in **Appendix A**. Summary by group:

| Group | Code points | Occurrences | Items | Proposed handling | Approval |
|---|---|---|---|---|---|
| Arabic presentation forms (letters) | 67 | 214 | 143 | targeted compatibility mapping, per character, only when the result is plain Arabic letters (ﻻ → لا, ﺍ → ا) | class |
| Presentation-form ligatures ﷲ ﷻ | 2 | 7 | 7 | ﷲ → الله, ﷻ → جل جلاله (like the approved ﷺ) | yes |
| Quranic annotation / pause marks | 9 | 150 | 143 | remove (precedent #54) | **yes** |
| Arabic diacritic variants (U+0656/0657/065E/08F0/08F2) | 5 | 38 | 33 | remove (alt.: map open tanween to tanween) | **yes** |
| Hamza marks U+0654/0655 | 2 | 103 | 97 | NFC composition; residue → ء | yes (residue) |
| Arabic letter ڤ | 1 | 2 | 1 | ف (alt.: fallback) | yes |
| Invisible / directional controls | 12 | 117 | 108 | remove; hair space **not** turned into a space | class |
| Persian digits | 7 | 50 | 46 | ASCII digits (extends #53) | class |
| Decorative punctuation (﴿﴾ 《》 】 ：｜ ‼ ⁉ │ ┇ ▪) | 12 | 154 | 145 | nearest representable punctuation; ﴿ → `(`, ﴾ → `)` | yes (Quranic brackets), class |
| Emoji / symbols | 5 | 33 | 33 | remove | class |
| Other script / private use (Hebrew, U+F079) | 4 | 5 | 4 | **visible fallback** `_`, logged | yes (fallback form) |
| URL (Arabic-Indic digits etc. in links) | 8 | 23 | 18 | **never normalized**; percent-encode | no (technical) |

**Normalization analysis.**
- **NFC** (canonical) is semantically safe and resolves 87 of 95 hamza-mark items (ي+ٔ→ئ, و+ٔ→ؤ, ا+ِ+ٕ→إ+ِ). It may also reorder combining marks, so it is applied **only to strings that are otherwise unrepresentable** (Layer 1) — never to strings that already export, keeping their bytes identical.
- **Blanket NFKC is rejected.** It would turn the hair space used *inside* words (`السَّمَـوَ\u200a\u2060تِ`) into a real space, splitting «السموات»; it would rewrite many compatibility characters with no Windows-1256 problem; and it leaves ornate brackets, emoji and Quranic marks unresolved. Compatibility mapping is limited to the Arabic Presentation Forms blocks, per character, and only when the result is plain Arabic letters (marks-only forms U+FE70–U+FE7F and U+FC5E–U+FC63 excluded).
- **No transliteration** (no `//TRANSLIT`, no Latin conversion), **no category-wide removal**: every removal is an explicit code point in an approved group, as in #54.
- **Religious content.** Base letters are never removed or replaced, except the two documented substitutions (residual hamza mark → ء, ڤ → ف) and the existing #54 ones (ٱ → ا, ی → ي). Verified: all 539 escalated strings keep their exact Arabic letter sequence [C-local]. Removed items are annotation (pause, recitation, sajdah sign), vowel-mark variants, shapes, invisible formatting and decoration. The ornate Quranic brackets keep a quotation boundary as ASCII parentheses (logical order verified: ﴿ opens, ﴾ closes).
- **Database content is never changed**; all handling exists only in the export representation.

---

## 6. Alternative solutions

| # | Option | GetRight compatibility | URL compatibility | File / folder names | Arabic fidelity | Silent loss risk | Complexity | Operational impact | Rollback |
|---|---|---|---|---|---|---|---|---|---|
| 1 | Strict Windows-1256 + expanded approved normalization (no fallback) | unchanged (known to work) | unchanged | improved only where normalized | high | none, but any new character still fails the whole series | low | residual 500s and log lines continue for new data | trivial |
| **2** | **Windows-1256 + layered, field-specific representation + visible fallback (recommended)** | unchanged format and encoding | improved (valid URIs) | improved | high; letters preserved; visible `_` only for unrepresentable script/private use | none silent (fallback visible + logged) | medium (one support class + controller) | 500s eliminated; logs only for real anomalies | restore 2 files |
| 3 | UTF-8 without BOM | **unknown** — legacy consumers may show mojibake paths | needs the same URL fixes | Windows accepts all Unicode | full | none | low | none | trivial, but user-visible breakage if unsupported |
| 4 | UTF-8 with BOM | **unknown** — BOM may appear inside the first `URL:` | same | same | full | none | low | none | trivial |
| 5 | Parallel exports (`.grx` Windows-1256 + a second UTF-8 link/variant) | legacy file unchanged; modern file unknown | new URL family | both | full in the UTF-8 variant | none | medium–high (new route, UI, docs) | doubled crawl surface | remove route |
| 6 | `iconv //TRANSLIT` or `//IGNORE` | unchanged | unchanged | `?` (invalid in names) or silent gaps | low | **high, silent** | trivial | — | trivial |
| 7 | Clean the titles in the database | unchanged | could fix the 21 non-URL links | — | editorial | none | high (editorial review) | none | data restore |
| 8 | Item ID-based names when a title fails | unchanged | — | readable names lost for those items | low for those items | none (visible) | low | — | trivial |

Options 3–5 stay blocked until a real GetRight test (§10.3) gives evidence. Option 7 is a separate editorial initiative (the 21 non-URL links and the presentation-form series titles are good candidates) and is not required for the fix. Option 8 is an alternative fallback form (decision D4).

---

## 7. Recommended architecture

A small export-representation component next to the controller (e.g. `App\Domain\Content\Support\GrxExportText`), used only by `CategoryDownItemsController`:

| Field | Function | Rules (in order) |
|---|---|---|
| Series title → folder | `folder(string)` | control chars → space; Layer 0; if unrepresentable → Layer 1 → Layer 2; *(optional D7)* Windows-invalid characters cleaned like item titles |
| Item title → file name | `fileName(string)` | control chars → space; Layer 0; escalation as above; then the existing legacy clean-up (`\ /`→`-`, `* ? < > | "`→space, `:`→`_`) unchanged |
| Link → `URL:` | `url(string)` | trim; percent-encode bytes ≥ 0x80, space and controls; leave `%XX`, `?`, `&`, `#`, `=` and every other printable ASCII byte untouched (no double encoding; query strings and any signature preserved); never text-normalized |
| Extension | `extension(link)` | from the URL **path** (not the query); lower-case; accepted only if `^[a-z0-9]{1,5}$`, otherwise empty |
| `Content-Disposition` | unchanged by default | *(optional D9)* RFC 6266 `filename*` with an ASCII fallback; or only strip `"` and controls |

Layer details: **Layer 0** = `normalizeForWindows1256Export()` exactly as today. **Layer 1** (only when Layer 0's result is still unrepresentable) = NFC → presentation-form mapping → approved group table → collapse the double spaces a removal leaves (no trimming). **Layer 2** = each still-unrepresentable character → `_`, plus a warning. A strict `iconv()` still runs on the assembled body as a final guard.

**Why this design:** smallest change that removes the 500s while keeping every byte of unaffected exports (88 % locally), the Windows-1256 contract, the file format, the URLs, the item order and the headers; nothing is silently dropped (removals are explicit approved classes; anything else is visibly replaced and logged); each field is treated by its own semantics; no schema, cache, infrastructure or global configuration change.

---

## 8. Exact proposed behavioural changes

Measured with the scratch prototype on all 14,115 visible local series [C-local]:

| Change | Series affected | Class |
|---|---|---|
| Previously failing export now returns a complete file | 213 → **0 failing** | **mandatory** |
| Escalated titles (Layer 1) | 539 strings | mandatory (needs group approvals) |
| Visible fallback (Layer 2) | 2 strings (Hebrew letters; U+F079) | mandatory (form: D4) |
| Extension validation | 36 previously-working series change | mandatory (the non-URL link of series 11731 otherwise keeps failing) |
| URL: non-ASCII bytes percent-encoded | part of the 136 below | mandatory for the 8 failing links; recommended for the rest |
| URL: trim edge whitespace, encode internal spaces | 136 previously-working series (incl. the above) | recommended (D6) |
| Control characters → space (TAB, CR, LF) | 1,341 previously-working series (+22 folders) | CR/LF **mandatory** (4 items, corrupt structure); TAB recommended (D5) |
| Folder: Windows-invalid characters cleaned | 86 series | optional (D7) |
| Duplicate local names disambiguated (e.g. ` (item id)` on the 2nd+) | 4 new collisions from TAB replacement; 487 pre-existing | new ones: recommended; all: optional (D8) |
| Unchanged | 12,436 series byte-identical | — |
| Unchanged everywhere | Windows-1256 body, line format, headers, file name, URLs of normal links, item order (no ORDER BY, as legacy), 404 for missing series, anasheed `.grx` | — |

**Export still fails (controlled 500, `ERROR` log with series, category, item, field, reason) only when:**
1. a field contains **malformed UTF-8** (cannot be interpreted safely; 0 rows locally);
2. the final strict `iconv()` still fails after Layers 0–2 (impossible by construction; a defensive guard);
3. a database error occurs.
A missing series stays 404. Items are never omitted; a non-URL link is emitted encoded and logged as a data-quality warning (D6 alternative: fail the export).

Rejected: **partial export with an in-file warning** — the GRX format has no known comment syntax, so a warning line could be read as data [U].

---

## 9. Compatibility risks

| Risk | Mitigation |
|---|---|
| GetRight shows names differently after normalization | names only change where today's export fails or a field is broken; manual test §10.3 |
| `_` fallback or `( )` parentheses unusual in names | both valid Windows characters; owner approval D4 / D2 |
| Percent-encoded Arabic paths | standard IRI→URI mapping; archive.org decodes UTF-8 escapes [H — spot-check after deployment] |
| Bytes change for 1,466 previously-working series (control chars / URL / extension / folder) | each class separately approvable (D5–D7); unaffected series byte-identical |
| New data introduces new unsupported characters | Layer 2 keeps the export working and logs them for a future table update |
| Duplicate destinations | D8; GetRight behaviour unknown |

---

## 10. Test matrix and acceptance criteria

### 10.1 Automated (Pest, SQLite fixtures — `CategoryDownItemsControllerTest` + a unit test for the support class)
| Area | Cases |
|---|---|
| Character inventory | data-driven: all 134 code points (Appendix A), each in item title and series title; expected output and Windows-1256 round-trip |
| Groups | one mixed case per group; mixed supported + unsupported; Layer 0-representable strings byte-identical (no NFC/collapse applied) |
| Known case | series 12242 / item 211486 title verbatim, whole-series and category 38 → 200, `«سَنَةً يَتِيهُونَ»` without U+06DB, single space |
| Contexts | whole-series and category variants; audio and video series; hidden items excluded; missing series 404 |
| Fallback | Hebrew + U+F079 → `_`, warning logged once |
| URL | non-ASCII path; mixed `%20` + Arabic (no double encoding); query string kept; edge spaces; internal spaces; already-encoded URL unchanged; non-URL value encoded + data-quality warning |
| Extension | normal; uppercase; query string; missing; malformed / free text |
| Structure | every block matches `^URL: [^\r\n]*\r\nFile: C:\\Way2Allah\\[^\r\n]*\.GetRight$`; CR/LF/TAB titles; empty title; title of only removable characters |
| Windows names | reserved names (CON, NUL, COM1…), trailing dot/space, invalid characters in folder (if D7), collisions (if D8) |
| Failure | malformed UTF-8 → controlled 500 + `ERROR` with field; HEAD behaves like GET |
| Logging | context fields present; de-duplication window honoured (if D10) |
| Regression | the existing 18 controller tests; byte-for-byte golden files for representative healthy series; `AnasheedGroupController` `.grx` tests; Khotab and Content suites |

### 10.2 Dataset-wide validation (local, read-only, scratch harness already built)
Acceptance: across all 14,115 visible series — **0 failing exports**; byte-identical output for every series not touched by an approved change class; **0 structure violations**; **539/539 letter sequences preserved** (re-run after any table change); every change attributed to an approved class; the 213 previously failing series and their 928 URLs (213 whole + 715 category) return 200; fallback count reported.

### 10.3 Manual compatibility (trusted Windows environment — results must be recorded, not assumed)
1. The kit `way2allah-migration/grx-compat-test/` (Windows-1256, UTF-8, UTF-8 + BOM): import result, displayed names, names on disk; GetRight version and Windows system locale.
2. A post-fix export of series 12242, 7303 (presentation-form folder) and one TAB-title series: import and download.
3. Duplicate-destination behaviour (D8) and names ending in space/dot.
No GetRight result is claimed until this is run.

### 10.4 Production verification (after an approved deployment)
`laravel.log` GRX `ERROR` count drops to ≈ 0; the ten top series return 200; any Layer 2 / data-quality warnings reviewed.

---

## 11. Implementation phases (each needs approval)

| Phase | Content | Type |
|---|---|---|
| P0 | Owner decisions D1–D12; optional GetRight manual test | decision |
| P1 | Support class with Layers 0–2, extension validation, URL non-ASCII encoding, CR/LF removal, accurate failure context (field + code points; fixes `item_id: null`); tests; dataset validation | **mandatory** |
| P2 | Approved optional structural fixes: TAB → space, URL trimming/space encoding, folder clean-up, collision disambiguation, header hardening | recommended / optional |
| P3 | Logging de-duplication (D10) | recommended |
| P4 | Crawler measures (D11) — `X-Robots-Tag` in the response (app), `rel="nofollow"` on the panel links, `robots.txt` (`public_html`, owner) | optional, independent |
| P5 | Editorial data clean-up (21 non-URL links, presentation-form series titles) | optional, separate |
| — | UTF-8 variants (options 3–5) | only after §10.3 evidence |

---

## 12. Deployment and rollback strategy

- Runtime files: `CategoryDownItemsController.php` (modified) + one new support class; tests not deployed. No route, view, config, schema, cache or `.env` change (P4's `rel="nofollow"` would add one view).
- Same gated procedure as the 2026-11-26 release: baseline checksums of the controller, backup, staged install, `php -l`, route and class checks, `view:clear` not needed unless P4.
- Smoke tests: `/khotab-series-12242.grx`, `-12242-38.grx`, `-7303.grx`, `-11121.grx`, `-6329.grx` (previously fixed) and one untouched series — 200, `application/force-download`, Windows-1256, structure valid; compare an untouched series byte-for-byte with a pre-deployment download.
- Rollback: restore the controller, delete the support class, clear OPcache if needed. No data to revert.

---

## 13. Owner decision points

| ID | Decision | Recommendation |
|---|---|---|
| D1 | Keep Windows-1256 as the only format for now | yes (UTF-8 only after §10.3) |
| D2 | Approve each character group in §5 (especially Quranic marks, diacritic variants, hamza residue → ء, ڤ → ف, ﷲ/ﷻ expansion, ﴿﴾ → `()`) | approve as listed |
| D3 | Escalation only for strings that fail today (byte-identical guarantee) | yes |
| D4 | Fallback form for unrepresentable characters: `_` per character (recommended) or item-ID name | `_` |
| D5 | TAB → space in names (changes 1,341 series' bytes) | yes |
| D6 | URL handling: trim + percent-encode (vs only the failing 8); non-URL links: emit encoded + warn (vs fail) | full handling; emit + warn |
| D7 | Clean Windows-invalid characters in folder names (86 series) | yes |
| D8 | Collision disambiguation: none / only new (4) / all (487 series) | new ones now; all after the GetRight test |
| D9 | `Content-Disposition` hardening (RFC 6266) | optional, later |
| D10 | Log de-duplication via the existing cache store (e.g. errors once per series-category-reason per hour, warnings once per day) | yes, scoped to this controller |
| D11 | Crawler policy (`X-Robots-Tag`, `nofollow`, `robots.txt`) | optional, separate |
| D12 | Run the GetRight manual test before or after P1 | in parallel; P1 does not depend on it |

---

## 14. Remaining blockers

1. Owner approval of D2 (religious-text groups) — blocks P1.
2. GetRight UTF-8 and duplicate-destination behaviour [U] — blocks options 3–5 and full D8, not P1.
3. Production data may contain code points not in the local inventory — mitigated by Layer 2; verified after deployment by logs.
4. Local schema discrepancy (`idx_ser_id_hidden` missing locally) — affects only local timing; no action proposed.

**Deferred, unrelated:** `/home/w2acp/logs/php.error.log` is ≈ 1.2 GB (owner observation, 2026-11-26) — a separate operational investigation; not examined or modified in this phase.

---

## Appendix A — Complete character inventory (local `olddb`, after the current normalization)

Fields: occurrences per field (`item_title`, `series_title`, `link`). Items / Series: distinct records. Example: `s<series>/i<item>` (series-title rows use `i0`) with surrounding text. Approval: **yes** = explicit owner approval per code point; **class** = approval of the group rule.

| Code point | Name | Cat. | Group | Field(s): occurrences | Items | Series | Representative example | Proposed handling | Reason | Semantic loss | Owner approval |
|---|---|---|---|---|---|---|---|---|---|---|---|
| U+05D5 | Hebrew Letter Vav | Lo | Other script / private use | item_title:1 | 1 | 1 | s12854/i225174:  واسم طالوط טלוט الآرامي المز | visible fallback: "_" per character, logged | no faithful Windows-1256 form; meaning unknown (private use may be an honorific glyph) | the character is replaced visibly, never silently | yes (fallback form) |
| U+05D8 | Hebrew Letter Tet | Lo | Other script / private use | item_title:2 | 1 | 1 | s12854/i225174: .. واسم طالوط טלוט الآرامي ال | visible fallback: "_" per character, logged | no faithful Windows-1256 form; meaning unknown (private use may be an honorific glyph) | the character is replaced visibly, never silently | yes (fallback form) |
| U+05DC | Hebrew Letter Lamed | Lo | Other script / private use | item_title:1 | 1 | 1 | s12854/i225174: . واسم طالوط טלוט الآرامي الم | visible fallback: "_" per character, logged | no faithful Windows-1256 form; meaning unknown (private use may be an honorific glyph) | the character is replaced visibly, never silently | yes (fallback form) |
| U+0654 | Arabic Hamza Above | Mn | Arabic hamza mark | item_title:96,series_title:5 | 95 | 43 | s1278/i19712:  الأموية وأوائل العباسية (خط | NFC composition (ي+ٔ→ئ, و+ٔ→ؤ, ا+ٕ→إ); any remaining mark → ء (U+0621) | canonical equivalence for composed cases; residue (Uthmani seats e.g. سَيِّـَٔاتِ) keeps the hamza as a letter | none for NFC cases; residue: hamza seat spelling only | yes (residue mapping) |
| U+0655 | Arabic Hamza Below | Mn | Arabic hamza mark | item_title:2 | 2 | 2 | s15571/i259282:  إِنَّ زَلْزَلَةَ السَّاعَةِ | NFC composition (ي+ٔ→ئ, و+ٔ→ؤ, ا+ٕ→إ); any remaining mark → ء (U+0621) | canonical equivalence for composed cases; residue (Uthmani seats e.g. سَيِّـَٔاتِ) keeps the hamza as a letter | none for NFC cases; residue: hamza seat spelling only | yes (residue mapping) |
| U+0656 | Arabic Subscript Alef | Mn | Arabic diacritic (unsupported) | item_title:4 | 3 | 3 | s11721/i202278: قوله -وَلِكُلّٖ دَرَجَتٞ مِّم | remove | vowel-mark variants (used here as font-specific tanween/subscript alef); context-dependent mapping unsafe | a vowel mark only; letters intact | yes |
| U+0657 | Arabic Inverted Damma | Mn | Arabic diacritic (unsupported) | item_title:10 | 8 | 4 | s11721/i202274: مَن كَانَ مَيتٗا فَأَحيَينَه | remove | vowel-mark variants (used here as font-specific tanween/subscript alef); context-dependent mapping unsafe | a vowel mark only; letters intact | yes |
| U+065E | Arabic Fatha With Two Dots | Mn | Arabic diacritic (unsupported) | item_title:2 | 2 | 2 | s11721/i202278: ِكُلّٖ دَرَجَتٞ مِّمَّا... | remove | vowel-mark variants (used here as font-specific tanween/subscript alef); context-dependent mapping unsafe | a vowel mark only; letters intact | yes |
| U+0660 | Arabic-Indic Digit Zero | Nd | URL | link:1 | 1 | 1 | s11731/i275327: ١٢٠- مرقاة المفاتيح شرح مشكاة | percent-encode UTF-8 bytes (URL field only; never text-normalized) | URL path characters, not display text | none — same resource address | no (technical) |
| U+0661 | Arabic-Indic Digit One | Nd | URL | link:6 | 2 | 2 | s11022/i188936: هري رحمه الله ١_med.mp4" الشي | percent-encode UTF-8 bytes (URL field only; never text-normalized) | URL path characters, not display text | none — same resource address | no (technical) |
| U+0662 | Arabic-Indic Digit Two | Nd | URL | link:6 | 6 | 2 | s8446/i134918: twab_-_alhlka_٢٣_-__kef_nrg3_ | percent-encode UTF-8 bytes (URL field only; never text-normalized) | URL path characters, not display text | none — same resource address | no (technical) |
| U+0663 | Arabic-Indic Digit Three | Nd | URL | link:1 | 1 | 1 | s8446/i134918: wab_-_alhlka_٢٣_-__kef_nrg3_a | percent-encode UTF-8 bytes (URL field only; never text-normalized) | URL path characters, not display text | none — same resource address | no (technical) |
| U+0664 | Arabic-Indic Digit Four | Nd | URL | link:3 | 2 | 2 | s8446/i134919: wab_-_alhlka_٢٤_-_za_alnwn_me | percent-encode UTF-8 bytes (URL field only; never text-normalized) | URL path characters, not display text | none — same resource address | no (technical) |
| U+0665 | Arabic-Indic Digit Five | Nd | URL | link:2 | 2 | 2 | s8446/i134920: wab_-_alhlka_٢٥_-_ashab_alakh | percent-encode UTF-8 bytes (URL field only; never text-normalized) | URL path characters, not display text | none — same resource address | no (technical) |
| U+0666 | Arabic-Indic Digit Six | Nd | URL | link:2 | 2 | 2 | s8446/i134921: wab_-_alhlka_٢٦_-_twba_shra_f | percent-encode UTF-8 bytes (URL field only; never text-normalized) | URL path characters, not display text | none — same resource address | no (technical) |
| U+0667 | Arabic-Indic Digit Seven | Nd | URL | link:2 | 2 | 2 | s8446/i134922: wab_-_alhlka_٢٧_-_twba_ashab_ | percent-encode UTF-8 bytes (URL field only; never text-normalized) | URL path characters, not display text | none — same resource address | no (technical) |
| U+06A4 | Arabic Letter Veh | Lo | Arabic letter (not in 1256) | item_title:2 | 1 | 1 | s11644/i200560:  ميتاڤيرس Vs يونيڤيرس - .. در | map to ف (U+0641) (alt.: visible fallback) | ڤ for foreign /v/ (ميتاڤيرس); ف is the common Arabic spelling | letter variant | yes |
| U+06D6 | Arabic Small High Ligature Sad With Lam With Alef Maksura | Mn | Quranic annotation / pause | item_title:72 | 70 | 39 | s2710/i37223: نْ عِبَادِنَا ۖ فَمِنْهُمْ ظَ | remove | recitation / waqf annotation, no letter identity; same class as #54 (U+06DA, U+06E1, U+06E4–U+06E6) | pause / recitation guidance in the file name only | yes |
| U+06D7 | Arabic Small High Ligature Qaf With Lam With Alef Maksura | Mn | Quranic annotation / pause | item_title:15,series_title:1 | 15 | 9 | s6525/i101824:  كَانَ آمِنًا ۗ" | remove | recitation / waqf annotation, no letter identity; same class as #54 (U+06DA, U+06E1, U+06E4–U+06E6) | pause / recitation guidance in the file name only | yes |
| U+06D8 | Arabic Small High Meem Initial Form | Mn | Quranic annotation / pause | item_title:3 | 3 | 3 | s8718/i139266: ُ أَغْنِيَاءُ ۘ سَنَكْتُبُ مَ | remove | recitation / waqf annotation, no letter identity; same class as #54 (U+06DA, U+06E1, U+06E4–U+06E6) | pause / recitation guidance in the file name only | yes |
| U+06D9 | Arabic Small High Lam Alef | Mn | Quranic annotation / pause | item_title:2 | 2 | 2 | s5539/i127680: الطَّيِّبَاتُ ۙ وَمَا عَلَّمْ | remove | recitation / waqf annotation, no letter identity; same class as #54 (U+06DA, U+06E1, U+06E4–U+06E6) | pause / recitation guidance in the file name only | yes |
| U+06DB | Arabic Small High Three Dots | Mn | Quranic annotation / pause | item_title:5 | 4 | 4 | s8563/i133756: بُ لَا رَيْبَ ۛ فِيهِ ۛ هُدًى | remove | recitation / waqf annotation, no letter identity; same class as #54 (U+06DA, U+06E1, U+06E4–U+06E6) | pause / recitation guidance in the file name only | yes |
| U+06DF | Arabic Small High Rounded Zero | Mn | Quranic annotation / pause | item_title:37,series_title:1 | 36 | 10 | s5633/i98584: ِيلَ اذْكُرُوا۟ نِعْمَتِىَ( 1 | remove | recitation / waqf annotation, no letter identity; same class as #54 (U+06DA, U+06E1, U+06E4–U+06E6) | pause / recitation guidance in the file name only | yes |
| U+06E2 | Arabic Small High Meem Isolated Form | Mn | Quranic annotation / pause | item_title:8 | 8 | 6 | s11043/i204211: اتِ يَوْمَئِذٍۢ فَقَدْ رَحِمْ | remove | recitation / waqf annotation, no letter identity; same class as #54 (U+06DA, U+06E1, U+06E4–U+06E6) | pause / recitation guidance in the file name only | yes |
| U+06E9 | Arabic Place Of Sajdah | So | Quranic annotation / pause | item_title:1 | 1 | 1 | s6077/i96287: عًا وَأَنَابَ ۩ (24)" - مشروع | remove | place-of-sajdah sign (symbol), no letter identity | sajdah marker in the file name only | yes |
| U+06ED | Arabic Small Low Meem | Mn | Quranic annotation / pause | item_title:5 | 4 | 1 | s15598/i259156: سَّهُمْ طَئِفٌۭ مِّنَ الشَّيْ | remove | recitation / waqf annotation, no letter identity; same class as #54 (U+06DA, U+06E1, U+06E4–U+06E6) | pause / recitation guidance in the file name only | yes |
| U+06F0 | Extended Arabic-Indic Digit Zero | Nd | Persian digit | item_title:2 | 2 | 1 | s15961/i266728:  ذو الجلال  ح۲۰ | map to ASCII digit | same value; extends the approved Arabic-Indic rule (#53) | none | class approval |
| U+06F1 | Extended Arabic-Indic Digit One | Nd | Persian digit | item_title:19 | 17 | 3 | s9450/i157835: لبخاري \| حلقة ۱2 - جولة في ال | map to ASCII digit | same value; extends the approved Arabic-Indic rule (#53) | none | class approval |
| U+06F2 | Extended Arabic-Indic Digit Two | Nd | Persian digit | item_title:14 | 13 | 4 | s14375/i251325: ۲۳- الجدال بغير علم - مكارم   | map to ASCII digit | same value; extends the approved Arabic-Indic rule (#53) | none | class approval |
| U+06F3 | Extended Arabic-Indic Digit Three | Nd | Persian digit | item_title:7 | 6 | 4 | s14375/i251325: ۲۳- الجدال بغير علم - مكارم   | map to ASCII digit | same value; extends the approved Arabic-Indic rule (#53) | none | class approval |
| U+06F7 | Extended Arabic-Indic Digit Seven | Nd | Persian digit | item_title:1 | 1 | 1 | s7255/i261384: دث الدموع - (۱۷) - النبي يقبل | map to ASCII digit | same value; extends the approved Arabic-Indic rule (#53) | none | class approval |
| U+06F8 | Extended Arabic-Indic Digit Eight | Nd | Persian digit | item_title:4 | 4 | 2 | s15961/i266724:  الجلال -   ح۲۸  | map to ASCII digit | same value; extends the approved Arabic-Indic rule (#53) | none | class approval |
| U+06F9 | Extended Arabic-Indic Digit Nine | Nd | Persian digit | item_title:3 | 3 | 2 | s15961/i266731:  _ ذو الجلال ح۹  | map to ASCII digit | same value; extends the approved Arabic-Indic rule (#53) | none | class approval |
| U+08F0 | Arabic Open Fathatan | Mn | Arabic diacritic (unsupported) | item_title:16 | 14 | 7 | s12111/i208725: آنية -تَضَرُّعࣰا وَخِيفَة | remove (alt.: map to U+064B / U+064D) | open tanween; #54 removed U+08F1 — kept consistent | tanween style mark only; letters intact | yes |
| U+08F2 | Arabic Open Kasratan | Mn | Arabic diacritic (unsupported) | item_title:6 | 6 | 6 | s12111/i208116: وَجَاءَ بِقَلبࣲ مُّنِيب  | remove (alt.: map to U+064B / U+064D) | open tanween; #54 removed U+08F1 — kept consistent | tanween style mark only; letters intact | yes |
| U+200A | Hair Space | Zs | Invisible / directional control | item_title:5 | 5 | 3 | s9703/i185180: ورُ السَّمَـوَ ⁠تِ وَالأَرضِ  | remove (hair space is used inside words with U+2060 — NOT mapped to a space) | formatting only; bidi controls in file names are also a spoofing risk | none visible | class approval |
| U+200B | Zero Width Space | Cf | Invisible / directional control | item_title:13 | 7 | 3 | s8731/i137815: ر سورة النساء)​​​​​​​ | remove | formatting only; bidi controls in file names are also a spoofing risk | none visible | class approval |
| U+202A | Left-To-Right Embedding | Cf | Invisible / directional control | item_title:1 | 1 | 1 | s16619/i290805: ‪ابن حزم الأندلسي أئمة الهدى  | remove | formatting only; bidi controls in file names are also a spoofing risk | none visible | class approval |
| U+202B | Right-To-Left Embedding | Cf | Invisible / directional control | item_title:44,series_title:2 | 45 | 15 | s9102/i143906: "  قرآنا عجبا⁧‫ | remove | formatting only; bidi controls in file names are also a spoofing risk | none visible | class approval |
| U+202C | Pop Directional Formatting | Cf | Invisible / directional control | item_title:17 | 17 | 9 | s5103/i96677: حد(2013/ 20-9)‬‎ خطبة الجمعة  | remove | formatting only; bidi controls in file names are also a spoofing risk | none visible | class approval |
| U+203C | Double Exclamation Mark | Po | Decorative punctuation | item_title:1 | 1 | 1 | s10757/i204136: ا يعذب حبيبه  ‼️ حلقة 21  - و | map to !! | decorative or full-width punctuation → nearest representable punctuation | decorative style only | class approval |
| U+2049 | Exclamation Question Mark | Po | Decorative punctuation | item_title:5 | 5 | 4 | s10000/i165112: ياتك يا صديقي ⁉  | map to !? (? then space by the existing rule) | decorative or full-width punctuation → nearest representable punctuation | decorative style only | class approval |
| U+2060 | Word Joiner | Cf | Invisible / directional control | item_title:9 | 9 | 6 | s9703/i185180: رُ السَّمَـوَ ⁠تِ وَالأَرضِ - | remove | formatting only; bidi controls in file names are also a spoofing risk | none visible | class approval |
| U+2067 | Right-To-Left Isolate | Cf | Invisible / directional control | item_title:4 | 4 | 2 | s9102/i143906: ر"  قرآنا عجبا⁧‫ | remove | formatting only; bidi controls in file names are also a spoofing risk | none visible | class approval |
| U+2068 | First Strong Isolate | Cf | Invisible / directional control | item_title:1 | 1 | 1 | s15923/i278481: ‎⁨الدرس الثالث \| تَفَرّد القر | remove | formatting only; bidi controls in file names are also a spoofing risk | none visible | class approval |
| U+2069 | Pop Directional Isolate | Cf | Invisible / directional control | item_title:3 | 3 | 3 | s8442/i133257: لله عليه وسلم‬⁩ لتدخل الجنة ( | remove | formatting only; bidi controls in file names are also a spoofing risk | none visible | class approval |
| U+20E3 | Combining Enclosing Keycap | Me | Invisible / directional control | item_title:3 | 2 | 2 | s12002/i206494: كان الصيام  1️⃣ النية وأحكامه | remove | formatting only; bidi controls in file names are also a spoofing risk | none visible | class approval |
| U+231B | Hourglass | So | Emoji / symbol | item_title:4 | 4 | 1 | s10000/i165104: ن الزمن 28يوما⌛ الغنيمة من كل | remove | pictograph without textual equivalent | decoration only | class approval |
| U+2502 | Box Drawings Light Vertical | So | Decorative punctuation | item_title:3 | 3 | 1 | s7706/i198988: طي الصحابة (1)│ خطبة الجمعة | map to - | decorative or full-width punctuation → nearest representable punctuation | decorative style only | class approval |
| U+2507 | Box Drawings Heavy Triple Dash Vertical | So | Decorative punctuation | item_title:6 | 6 | 1 | s11671/i201298: درس1┇ شرح نزهة النظر  | map to - | decorative or full-width punctuation → nearest representable punctuation | decorative style only | class approval |
| U+25AA | Black Small Square | So | Decorative punctuation | item_title:2 | 2 | 1 | s10068/i243121: 》 خطبة الجمعة ▪︎ الشيخ توفيق | map to - | decorative or full-width punctuation → nearest representable punctuation | decorative style only | class approval |
| U+26BD | Soccer Ball | So | Emoji / symbol | item_title:18 | 18 | 1 | s9042/i143367:  هجمة مرتدة ⚽ - ريمونتادا  | remove | pictograph without textual equivalent | decoration only | class approval |
| U+2753 | Black Question Mark Ornament | So | Emoji / symbol | item_title:1 | 1 | 1 | s13312/i233930: ت رأس الشيطان ❓ - إليك ما هو  | remove | pictograph without textual equivalent | decoration only | class approval |
| U+2757 | Heavy Exclamation Mark Symbol | So | Emoji / symbol | item_title:1 | 1 | 1 | s10000/i165113: .. اقترب أكثر ❗  | remove | pictograph without textual equivalent | decoration only | class approval |
| U+2764 | Heavy Black Heart | So | Emoji / symbol | item_title:9 | 9 | 4 | s10000/i165102: م نفسك لرمضان ❤اترك نفسك  | remove | pictograph without textual equivalent | decoration only | class approval |
| U+300A | Left Double Angle Bracket | Ps | Decorative punctuation | item_title:21 | 21 | 6 | s8750/i138095: ير سورة النمل 《من الآية 1إلى  | map to « | decorative or full-width punctuation → nearest representable punctuation | decorative style only | class approval |
| U+300B | Right Double Angle Bracket | Pe | Decorative punctuation | item_title:21 | 21 | 6 | s8750/i138095:  1إلى الآية 14》الإبريز فى تفس | map to » | decorative or full-width punctuation → nearest representable punctuation | decorative style only | class approval |
| U+3011 | Right Black Lenticular Bracket | Pe | Decorative punctuation | item_title:1 | 1 | 1 | s15768/i275312: لحياة الزوجية 】الإبريز في تفس | map to ] | decorative or full-width punctuation → nearest representable punctuation | decorative style only | class approval |
| U+F079 | (Private Use) | Co | Other script / private use | item_title:1 | 1 | 1 | s12049/i206469: ه "ولحديث انس  فيهما لو تعلم | visible fallback: "_" per character, logged | no faithful Windows-1256 form; meaning unknown (private use may be an honorific glyph) | the character is replaced visibly, never silently | yes (fallback form) |
| U+FD3E | Ornate Left Parenthesis | Pe | Decorative punctuation | item_title:41,series_title:1 | 39 | 11 | s6214/i99609: بَةٍ خَاطِئَةٍ﴾( 16/7/2014 )ح | map to ) | closing Quranic verse bracket → ASCII parenthesis | the ornate (Quranic) style of the bracket | yes |
| U+FD3F | Ornate Right Parenthesis | Ps | Decorative punctuation | item_title:43,series_title:1 | 39 | 12 | s6214/i99609: عجاز العلمى فى﴿نَاصِيَةٍ كَاذ | map to ( | opening Quranic verse bracket (logical order verified) → ASCII parenthesis | the ornate (Quranic) style of the bracket | yes |
| U+FDF2 | Arabic Ligature Allah Isolated Form | Lo | Arabic presentation form (ligature) | item_title:1 | 1 | 1 | s16411/i287251: من مسجد رسول ﷲ - صَلُّوا عَلَ | compatibility expansion: ﷲ→الله, ﷻ→جل جلاله | same treatment as the approved ﷺ expansion (#53) | none — the same words | yes |
| U+FDFB | Arabic Ligature Jallajalalouhou | Lo | Arabic presentation form (ligature) | item_title:6 | 6 | 6 | s9688/i158902: صدقت على الله ﷻ- ألفاظ مشهورة | compatibility expansion: ﷲ→الله, ﷻ→جل جلاله | same treatment as the approved ﷺ expansion (#53) | none — the same words | yes |
| U+FE0E | Variation Selector-15 | Mn | Invisible / directional control | item_title:2 | 2 | 1 | s10068/i243121:  خطبة الجمعة ▪︎ الشيخ توفيق | remove | formatting only; bidi controls in file names are also a spoofing risk | none visible | class approval |
| U+FE0F | Variation Selector-16 | Mn | Invisible / directional control | item_title:13 | 12 | 8 | s10000/i165106: ن يوما واحدا ⌛️  | remove | formatting only; bidi controls in file names are also a spoofing risk | none visible | class approval |
| U+FE80 | Arabic Letter Hamza Isolated Form | Lo | Arabic presentation form | series_title:2 | 1 | 2 | s7305/i0: ﺳﻮﺍﻋﺪ ﺍﻹﺧﺎﺀ 3 | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE81 | Arabic Letter Alef With Madda Above Isolated Form | Lo | Arabic presentation form | series_title:1 | 1 | 1 | s7313/i0: ﺣﻴﺎﺗﻰ ﺑﺎﻟﻘﺮﺁﻥ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE83 | Arabic Letter Alef With Hamza Above Isolated Form | Lo | Arabic presentation form | item_title:1,series_title:2 | 2 | 3 | s10390/i172489: السادسه - ملة ﺃﺑﻴﻨﺎ ﺇﺑﺮﺍﻫﻴﻢ . | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE86 | Arabic Letter Waw With Hamza Above Final Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s8969/i142575: ﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE87 | Arabic Letter Alef With Hamza Below Isolated Form | Lo | Arabic presentation form | item_title:1,series_title:1 | 2 | 2 | s10390/i172489: ه - ملة ﺃﺑﻴﻨﺎ ﺇﺑﺮﺍﻫﻴﻢ .... شر | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE8B | Arabic Letter Yeh With Hamza Above Initial Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s8969/i142576: 1)  كتاب اﻟﺠﻨﺎﺋﺰ « 2 » - صحيح | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE8D | Arabic Letter Alef Isolated Form | Lo | Arabic presentation form | item_title:5,series_title:11 | 6 | 10 | s9778/i161855: ﺍﻟدﺭﺱ الخامس: ﺑﺎﺏ الصلاة ( ال | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE8E | Arabic Letter Alef Final Form | Lo | Arabic presentation form | item_title:6,series_title:5 | 7 | 7 | s8969/i142575: ﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح  | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE8F | Arabic Letter Beh Isolated Form | Lo | Arabic presentation form | item_title:2 | 2 | 1 | s9778/i161855: دﺭﺱ الخامس: ﺑﺎﺏ الصلاة ( الآذ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE91 | Arabic Letter Beh Initial Form | Lo | Arabic presentation form | item_title:4,series_title:1 | 4 | 3 | s9778/i161855: ﺍﻟدﺭﺱ الخامس: ﺑﺎﺏ الصلاة ( ال | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE92 | Arabic Letter Beh Medial Form | Lo | Arabic presentation form | item_title:2,series_title:1 | 2 | 2 | s8969/i142575: ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE93 | Arabic Letter Teh Marbuta Isolated Form | Lo | Arabic presentation form | series_title:2 | 1 | 2 | s7311/i0: ﺃﺳﺮﺍﺭ ﺍﻟﺼﻼﺓ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE94 | Arabic Letter Teh Marbuta Final Form | Lo | Arabic presentation form | item_title:1,series_title:1 | 2 | 2 | s8969/i142575:  اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح الت | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE96 | Arabic Letter Teh Final Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s10390/i172488: يء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ  | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE97 | Arabic Letter Teh Initial Form | Lo | Arabic presentation form | series_title:1 | 1 | 1 | s7313/i0: ﺣﻴﺎﺗﻰ ﺑﺎﻟﻘﺮﺁﻥ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE98 | Arabic Letter Teh Medial Form | Lo | Arabic presentation form | item_title:1,series_title:1 | 2 | 2 | s10390/i172488:  شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE9E | Arabic Letter Jeem Final Form | Lo | Arabic presentation form | series_title:1 | 1 | 1 | s7310/i0: ﻣﻨﻬﺞ ﺍﻟﻨﺒﻲ ﻓﻲ ﺩﻋﻮﺓ ﺍﻵﺧﺮ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FE9F | Arabic Letter Jeem Initial Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s10390/i172488: الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEA0 | Arabic Letter Jeem Medial Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s8969/i142576: ( 21)  كتاب اﻟﺠﻨﺎﺋﺰ « 2 » - ص | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEA3 | Arabic Letter Hah Initial Form | Lo | Arabic presentation form | series_title:3 | 1 | 3 | s7299/i0: ﺃﺣﺴﻦ ﺍﻟﻘﺼﺺ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEA4 | Arabic Letter Hah Medial Form | Lo | Arabic presentation form | series_title:2 | 1 | 2 | s7304/i0: ﺇﻧﺴﺎﻧﻴﺔ ﻣﺤﻤﺪ  | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEA7 | Arabic Letter Khah Initial Form | Lo | Arabic presentation form | series_title:4 | 1 | 4 | s7303/i0: ﺍﻷﺧﻼﻕ  | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEA9 | Arabic Letter Dal Isolated Form | Lo | Arabic presentation form | series_title:1 | 1 | 1 | s7310/i0: ﻣﻨﻬﺞ ﺍﻟﻨﺒﻲ ﻓﻲ ﺩﻋﻮﺓ ﺍﻵﺧﺮ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEAA | Arabic Letter Dal Final Form | Lo | Arabic presentation form | series_title:4 | 1 | 4 | s7304/i0: ﺇﻧﺴﺎﻧﻴﺔ ﻣﺤﻤﺪ  | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEAB | Arabic Letter Thal Isolated Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s10390/i172488: ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح ا | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEAD | Arabic Letter Reh Isolated Form | Lo | Arabic presentation form | item_title:3,series_title:1 | 4 | 3 | s9778/i161855: ﺍﻟدﺭﺱ الخامس: ﺑﺎﺏ الصلاة ( ال | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEAE | Arabic Letter Reh Final Form | Lo | Arabic presentation form | item_title:3,series_title:4 | 3 | 6 | s8969/i142575: ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEB0 | Arabic Letter Zain Final Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s8969/i142576: )  كتاب اﻟﺠﻨﺎﺋﺰ « 2 » - صحيح  | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEB1 | Arabic Letter Seen Isolated Form | Lo | Arabic presentation form | item_title:2,series_title:1 | 3 | 2 | s9778/i161855: ﺍﻟدﺭﺱ الخامس: ﺑﺎﺏ الصلاة ( ال | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEB3 | Arabic Letter Seen Initial Form | Lo | Arabic presentation form | item_title:1,series_title:3 | 2 | 4 | s8969/i142575: اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEB4 | Arabic Letter Seen Medial Form | Lo | Arabic presentation form | series_title:2 | 1 | 2 | s7304/i0: ﺇﻧﺴﺎﻧﻴﺔ ﻣﺤﻤﺪ  | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEBA | Arabic Letter Sad Final Form | Lo | Arabic presentation form | series_title:1 | 1 | 1 | s7299/i0: ﺃﺣﺴﻦ ﺍﻟﻘﺼﺺ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEBC | Arabic Letter Sad Medial Form | Lo | Arabic presentation form | item_title:1,series_title:2 | 2 | 3 | s8969/i142575: ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEBD | Arabic Letter Dad Isolated Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s8969/i142575: ﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEC0 | Arabic Letter Dad Medial Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s8969/i142575: 0)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FECB | Arabic Letter Ain Initial Form | Lo | Arabic presentation form | series_title:4 | 1 | 4 | s7305/i0: ﺳﻮﺍﻋﺪ ﺍﻹﺧﺎﺀ 3 | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FECC | Arabic Letter Ain Medial Form | Lo | Arabic presentation form | item_title:2 | 1 | 1 | s8969/i142575: اﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FED3 | Arabic Letter Feh Initial Form | Lo | Arabic presentation form | item_title:3,series_title:1 | 3 | 3 | s8969/i142575: 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FED4 | Arabic Letter Feh Medial Form | Lo | Arabic presentation form | item_title:2 | 2 | 2 | s8969/i142575: ﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ     | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FED5 | Arabic Letter Qaf Isolated Form | Lo | Arabic presentation form | series_title:1 | 1 | 1 | s7303/i0: ﺍﻷﺧﻼﻕ  | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FED8 | Arabic Letter Qaf Medial Form | Lo | Arabic presentation form | series_title:2 | 1 | 2 | s7299/i0: ﺃﺣﺴﻦ ﺍﻟﻘﺼﺺ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEDB | Arabic Letter Kaf Initial Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s10390/i172488: ﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح ال | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEDD | Arabic Letter Lam Isolated Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s8969/i142575: ﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEDE | Arabic Letter Lam Final Form | Lo | Arabic presentation form | item_title:2 | 2 | 2 | s8969/i142575: )    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ  | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEDF | Arabic Letter Lam Initial Form | Lo | Arabic presentation form | item_title:9,series_title:4 | 6 | 7 | s8969/i142575: ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEE0 | Arabic Letter Lam Medial Form | Lo | Arabic presentation form | item_title:1,series_title:1 | 2 | 2 | s10390/i172488: - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEE2 | Arabic Letter Meem Final Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s10390/i172489: ة ﺃﺑﻴﻨﺎ ﺇﺑﺮﺍﻫﻴﻢ .... شرح الأذ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEE3 | Arabic Letter Meem Initial Form | Lo | Arabic presentation form | series_title:3 | 1 | 3 | s7304/i0: ﺇﻧﺴﺎﻧﻴﺔ ﻣﺤﻤﺪ  | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEE4 | Arabic Letter Meem Medial Form | Lo | Arabic presentation form | item_title:2,series_title:3 | 3 | 4 | s8969/i142575: ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEE5 | Arabic Letter Noon Isolated Form | Lo | Arabic presentation form | series_title:1 | 1 | 1 | s7313/i0: ﺣﻴﺎﺗﻰ ﺑﺎﻟﻘﺮﺁﻥ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEE6 | Arabic Letter Noon Final Form | Lo | Arabic presentation form | series_title:1 | 1 | 1 | s7299/i0: ﺃﺣﺴﻦ ﺍﻟﻘﺼﺺ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEE7 | Arabic Letter Noon Initial Form | Lo | Arabic presentation form | item_title:1,series_title:2 | 2 | 2 | s10390/i172488:  - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEE8 | Arabic Letter Noon Medial Form | Lo | Arabic presentation form | item_title:2,series_title:3 | 3 | 4 | s8969/i142576:  21)  كتاب اﻟﺠﻨﺎﺋﺰ « 2 » - صح | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEE9 | Arabic Letter Heh Isolated Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s13441/i240396: ُمْ فَاعْبُدُوﻩُ  الكلمة المق | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEEA | Arabic Letter Heh Final Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s10390/i172488: ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ ... | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEEB | Arabic Letter Heh Initial Form | Lo | Arabic presentation form | item_title:1 | 1 | 1 | s10390/i172489: ملة ﺃﺑﻴﻨﺎ ﺇﺑﺮﺍﻫﻴﻢ .... شرح ال | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEEC | Arabic Letter Heh Medial Form | Lo | Arabic presentation form | series_title:1 | 1 | 1 | s7310/i0: ﻣﻨﻬﺞ ﺍﻟﻨﺒﻲ ﻓﻲ ﺩﻋﻮﺓ ﺍﻵﺧﺮ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEED | Arabic Letter Waw Isolated Form | Lo | Arabic presentation form | item_title:3 | 1 | 1 | s8969/i142575:  20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEEE | Arabic Letter Waw Final Form | Lo | Arabic presentation form | item_title:1,series_title:3 | 2 | 4 | s8969/i142575: ﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEF0 | Arabic Letter Alef Maksura Final Form | Lo | Arabic presentation form | series_title:2 | 1 | 2 | s7313/i0: ﺣﻴﺎﺗﻰ ﺑﺎﻟﻘﺮﺁﻥ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEF2 | Arabic Letter Yeh Final Form | Lo | Arabic presentation form | item_title:1,series_title:2 | 2 | 2 | s10390/i172488: ﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... ش | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEF4 | Arabic Letter Yeh Medial Form | Lo | Arabic presentation form | item_title:4,series_title:2 | 4 | 4 | s8969/i142575: ﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح ال | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEF5 | Arabic Ligature Lam With Alef With Madda Above Isolated Form | Lo | Arabic presentation form | series_title:1 | 1 | 1 | s7310/i0: ﻟﻨﺒﻲ ﻓﻲ ﺩﻋﻮﺓ ﺍﻵﺧﺮ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEF7 | Arabic Ligature Lam With Alef With Hamza Above Isolated Form | Lo | Arabic presentation form | item_title:4,series_title:1 | 5 | 5 | s10161/i170894: تربية اﻷبناء على صلة الرحم (2 | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEF9 | Arabic Ligature Lam With Alef With Hamza Below Isolated Form | Lo | Arabic presentation form | item_title:4,series_title:2 | 5 | 5 | s8845/i139657: اة الجماعة ، اﻹمامة ، صلاة ال | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEFB | Arabic Ligature Lam With Alef Isolated Form | Lo | Arabic presentation form | item_title:23,series_title:1 | 19 | 5 | s6692/i104704: الخطوبة -أسس اﻻختيار - فترة م | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FEFC | Arabic Ligature Lam With Alef Final Form | Lo | Arabic presentation form | item_title:1,series_title:2 | 2 | 3 | s8969/i142575: اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ | compatibility mapping to the base letter(s) (targeted, per character) | display shape (isolated/initial/medial/final) of an ordinary letter; ﻻ = لا | none — shape only | class approval |
| U+FF1A | Fullwidth Colon | Po | Decorative punctuation | item_title:4 | 4 | 1 | s15851/i276351: ني 4 - من قوله： بسم الله الرح | map to : (then _ by the existing rule) | decorative or full-width punctuation → nearest representable punctuation | decorative style only | class approval |
| U+FF5C | Fullwidth Vertical Line | Sm | Decorative punctuation | item_title:4 | 3 | 3 | s15861/i276549: ا وقبل كل شيء ｜ العقيدة الطحا | map to | (then space by the existing rule) | decorative or full-width punctuation → nearest representable punctuation | decorative style only | class approval |

---

## 15. Phase B — Group M / URL handling review (ADR-GRX-03, under review)

**Status:** investigation and recommendation only; nothing approved. Evidence: read-only scan of every exported link (visible items in visible series, local `olddb`), and read-only public requests to archive.org (item file listings via the metadata API plus `HEAD` requests). HTTP 200 alone is not treated as proof: a URL counts as valid only when the file appears in the item's listing **and** the `HEAD` response has the listed byte size.

### 15.1 The eight unencodable links (the only URL-caused export failures)

| Material | Series | Code points not in Windows-1256 | Stored link | Class | Resource |
|---|---|---|---|---|---|
| 134918 | 8446 | U+0662 U+0663 | `https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_٢٣_-__kef_nrg3_ale_allh_med.mp4` | valid URL, Arabic-Indic digits in path | in listing (22,563,616 B) |
| 134919 | 8446 | U+0662 U+0664 | `…/altwab_-_alhlka_٢٤_-_za_alnwn_med.mp4` | same | in listing (27,782,837 B) |
| 134920 | 8446 | U+0662 U+0665 | `…/altwab_-_alhlka_٢٥_-_ashab_alakhdwd_med.mp4` | same | in listing (26,593,521 B) |
| 134921 | 8446 | U+0662 U+0666 | `…/altwab_-_alhlka_٢٦_-_twba_shra_fr3wn_med.mp4` | same | in listing (26,065,840 B) |
| 134922 | 8446 | U+0662 U+0667 | `…/altwab_-_alhlka_٢٧_-_twba_ashab_al3gl_med.mp4` | same | in listing (26,673,322 B) |
| 167049 | 10117 | U+0665 | `تفسير جزء تبارك (٥)` | **not a URL** (a title in the link field) | none |
| 188936 | 11022 | U+0661 | ≈ 3 KB of text pasted from an archive.org page («Topics way2allah … Terms of Service …») | **not a URL** | none |
| 275327 | 11731 | U+0660 U+0661 U+0662 U+0664 U+0666 U+0667 | `١٢٠- مرقاة المفاتيح شرح مشكاة المصابيح « الفتن - أشراط الساعة »…` | **not a URL** (a title) | none |

**Same resource?** For the five valid links, the UTF-8 percent-encoded form (`…alhlka_%D9%A2%D9%A3_…`) returns HTTP 200 with exactly the listed byte size and `video/mp4` — the same file. The three non-URL values identify no resource in any encoding.

### 15.2 Links that export today but are already wrong (non-ASCII, written as Windows-1256 bytes)

17 links contain non-ASCII characters that Windows-1256 *can* represent, so today they are silently written as Windows-1256 bytes. Checked against archive.org:

| Materials | Listing | UTF-8 percent-encoded | Windows-1256 bytes percent-encoded (today's file) |
|---|---|---|---|
| 116040, 119798, 119967 | file exists | **200, same size** | **404** — today's GRX points to a dead address |
| 133553, 133556, 134288, 141280 | **not in listing** | 404 | 404 — the stored link is wrong whatever the encoding |
| 12317, 13298, 14054, 156937, 164732, 206138, 206352, 221945, 250418, 260069 | not archive.org download URLs (malformed host or free text) | — | — |

### 15.3 Classification of every exported link (260,658 links)

| Class | Links | Encoding failure? | Note |
|---|---|---|---|
| Absolute `http(s)` URL, ASCII host | 260,514 | 5 (the Arabic-Indic digits above) | hosts: archive.org 181,721; www.archive.org 75,028; old `ia*.us.archive.org`, way2allah.com, others |
| · with leading/trailing whitespace | 124 | no | evidence below |
| · with internal space | 3 | no | none of the three is in its item's listing |
| · with non-ASCII in path | 13 | 5 | above |
| · already percent-encoded (`%XX`) | 22,425 | no | must never be re-encoded |
| · malformed `%` | 1 (#158763, truncated value) | no | returns 400 |
| · literal `[` `]` in path | 67 | no | work raw today (e.g. #125080 → 200, listed size) |
| · query string | 19 | no | old `modules.php?…` links of the OLD site |
| · fragment `#` | 3 | no | `archive.org/details/…` pages, not files |
| · signature-like query parameters | **0** | — | none in the data |
| Relative path, no scheme / host | 83 | no | e.g. `/download/way2allah-islamoma-1927/…mp4` |
| Free text (not a URL) | 34 | 3 | incl. «لمن العزة», «.........» |
| Empty | 23 | no | |
| Malformed or non-ASCII host | 3 | no | «archive.orgموقعة…», `https:https://`, `archiv_e.org` |
| Doubled scheme `httpshttps://` | 1 | no | |

**The "161 problematic links"** (*corrected from 170*: spaces and non-ASCII had been double-counted) = 124 edge whitespace + 13 non-ASCII path + 3 internal space + 21 unusable values. Only **8** links cause export failures; the rest are data-quality problems that today's export passes through unchanged.

### 15.4 URL components

| Component | Rule | Why |
|---|---|---|
| Path | non-ASCII → UTF-8 bytes as `%XX` (RFC 3986 / RFC 3987 §3.1) | verified: archive.org resolves the UTF-8 form to the listed file; the Windows-1256 form is 404 |
| Query | same byte rule; no form-encoding (`+`) | none of the 19 query URLs contains non-ASCII; servers may differ, so nothing beyond non-ASCII bytes is touched |
| Fragment | never changed | not sent to the server; 3 occurrences, all non-file pages |
| Host | **never changed** — no percent-encoding, no punycode, no repair | a non-ASCII host needs IDNA, not percent-encoding; the only non-ASCII host is a data error |
| Scheme | never changed or repaired | `httpshttps://`, `https:https://` are data errors |

### 15.5 Risks

| Risk | Finding | Mitigation |
|---|---|---|
| Signed URLs | none in the data | printable ASCII is never touched, so any signature over the ASCII form is unaffected |
| Existing `%XX` | 22,425 links | `%` is never re-encoded (no double encoding); e.g. #291719 (`…%D9%A5%D9%A1…`) keeps working |
| Reserved / unsafe ASCII (`[ ] ? # & = @ !`) | 67 with `[ ]`, working raw | left exactly as stored |
| Literal spaces — leading/trailing | 124 | all 4 sampled `archive.org/download` links begin with a space: trimmed → 200, listed size; untrimmed (`%20https://…`) → not a URL. Trimming **restores** the intended destination |
| Literal spaces — internal | 3 valid-syntax URLs | `%20` makes them syntactically valid but none exists in its listing — encoding neither fixes nor breaks them |
| Malformed `%` | 1 | left as is (400 either way) |

### 15.6 Scope options and byte-level impact on exports that succeed today

| Option | Rule | Items | Currently successful series whose bytes change | Effect |
|---|---|---|---|---|
| **P1** | encode non-ASCII only in links Windows-1256 cannot hold | 8 | **0** | removes the URL-caused 500s; 5 working links, 3 non-URL values made encodable |
| **P2** | + encode non-ASCII in all links | 17 | 16 | 3 currently dead links start working (verified); 14 remain dead (wrong data) but valid syntax |
| **P3** | + trim leading/trailing whitespace | 126 | 110 | restores the intended destination (verified 4/4 samples); also fixes the extension (`"rmvb "`) — see the structural review |
| P4 | + internal spaces → `%20` | 10 | 10 | syntax only; no verified benefit |
| P5 | + encode `[ ]` and other ASCII | 67 | 19 | **not recommended** — today they work |

Only the `URL:` line (and, with P3, the extension) of the affected materials changes; titles, folders, order, CRLF format and Windows-1256 encoding are untouched.

### 15.7 Malformed or unsupported values — safe policy

Never: repair or guess a destination (no scheme/host fixing, no prefixing relative paths, no substitution with way2allah.com URLs), omit a material, or fail the whole export.
- **Stored value representable in Windows-1256** → emitted **byte-identical to today**, plus a structured data-quality diagnostic (`grx_link_invalid`: series, category, material, class).
- **Not representable** (today: 167049, 188936, 275327 — all free text) → non-ASCII bytes percent-escaped (reversible; the line stays visibly non-working, no new destination) + the same diagnostic. Alternative: visible `_` for the unrepresentable characters (lossy).
- A separate editorial list of the 144 non-URL / relative / empty / malformed links can be produced for data correction (outside the export).

### 15.8 Recommended GRX-specific URL strategy

1. URLs are a separate field: no title normalization, no Unicode normalization, no transliteration.
2. Trim leading/trailing ASCII whitespace (P3).
3. Percent-encode only bytes ≥ 0x80 (as UTF-8) and U+0020 inside the value (P1 + P2; P4 at the owner's choice); every other printable ASCII byte, including `%`, `[`, `]`, `?`, `#`, `&`, `=`, unchanged — idempotent, no double encoding.
4. Host and scheme never altered; invalid values handled per §15.7 with diagnostics.
5. A strict Windows-1256 conversion remains the final guard.

### 15.9 Regression test matrix (automated unless marked)

| Case | Expected |
|---|---|
| ASCII URL, plain / with `%XX` / with `[ ]` / with query / with `#` | byte-identical to today |
| Arabic-Indic digits in path (series 8446 shape) | `%D9%A2…`; export 200 |
| Arabic letters in path, mixed with existing `%20` | only the Arabic bytes encoded; `%20` unchanged |
| Leading / trailing space; tab | trimmed |
| Internal space | per P4 decision |
| Free text, empty, relative path, malformed host, doubled scheme | emitted unchanged when representable; escaped otherwise; diagnostic logged; material kept; order kept |
| Encoding applied twice | identical result (idempotent) |
| Non-ASCII host (synthetic) | host unchanged |
| Whole-series and category exports; audio and video | as above |
| Unaffected series (golden files) | byte-identical |
| Dataset run (local, all series) | 0 URL-caused failures; every changed URL line attributable to P1–P3 |
| Manual (trusted environment) | GetRight import of a fixed series 8446 export downloads the five files; listed sizes match |

### 15.10 Decisions (ADR-GRX-03) — approved 2026-11-26, see the decision record

| # | Decision | Recommendation |
|---|---|---|
| 03-1 | Scope: P1 only, P1+P2, P1+P2+P3 | **P1 + P2 + P3** (each verified to reach or restore the listed file) |
| 03-2 | Internal spaces (P4) | optional — no verified benefit |
| 03-3 | `[ ]` and other ASCII (P5) | leave unchanged |
| 03-4 | Unrepresentable non-URL values: percent-escape or visible `_` | percent-escape (reversible) + diagnostic |
| 03-5 | Editorial list of the 144 invalid links | yes, as a separate data task |

### 15.11 Signed-URL protection policy (required by ADR-GRX-03 before implementation)

The local data contains **no** signed URLs; the policy protects future data.

**Detection** — a valid URL is *signature-sensitive* when its query contains any of these parameter names (case-insensitive): `X-Amz-Signature`, `X-Amz-Credential`, `X-Amz-Security-Token`, `X-Goog-Signature`, `X-Goog-Credential`, `GoogleAccessId`, `Signature`, `Policy`, `Key-Pair-Id`, `sig`, `signature`, `token`, `hdnts`, `__token__`, `hmac`, `se` together with `sp` or `sv` (Azure SAS).

**Rule** — for a signature-sensitive URL: only P3 (leading/trailing whitespace is never part of a signed string) is applied; **no percent-encoding at all** (P2 disabled for the whole URL, path included, because some schemes sign the canonical path). If the trimmed value is not representable in Windows-1256 it is handled as an invalid value (pending §16 decision) with a `grx_link_signed_unencodable` diagnostic — never altered.

| Test | Input | Expected |
|---|---|---|
| S3 presigned, ASCII | `https://b.s3.amazonaws.com/a/b.mp4?X-Amz-Signature=…&X-Amz-Credential=…` | byte-identical |
| S3 presigned, non-ASCII path | `https://b.s3.amazonaws.com/درس.mp4?X-Amz-Signature=…` | not encoded; unrepresentable → invalid-value path + diagnostic |
| CloudFront | `…?Expires=…&Signature=…&Key-Pair-Id=…` | byte-identical |
| Azure SAS | `…?sv=…&se=…&sp=r&sig=…` | byte-identical |
| Leading/trailing space on a signed URL | `" https://…?sig=… "` | trimmed only |
| Unsigned URL with a look-alike word in the path (`/signature/…`) | not sensitive (query only) | normal P1–P3 |
| Existing `%XX` in a signed URL | `…%D9%A5…?sig=…` | byte-identical |

---

## 16. Phase C — GRX structural integrity review (ADR-GRX-04, under review)

**Status:** investigation and recommendation only. Evidence: read-only scan of every exported field (visible items in visible series, local `olddb`); prototype of the approved Phase A/B rules. Counts of "currently successful series" exclude the 213 series that fail today.

### 16.1 Exact GRX structure (unchanged by this project)

- **Response headers:** `Content-Type: application/force-download`; `Content-Disposition: attachment; filename="Way2Allah-{series title}.grx"`; `Content-Transfer-Encoding: binary`; `Pragma: public`; `Expires: 0`; `Cache-Control: must-revalidate, post-check=0, pre-check=0, private`.
- **Body:** Windows-1256; no file header, no comments, no other directives; one record per visible material, in query order (no `ORDER BY`, as Gen 2):

```
URL: {link}\r\n
File: C:\Way2Allah\{series title}\{material title}.{extension}.GetRight\r\n
\r\n
```

- **Delimiters:** CR LF ends a line; an empty line ends a record; `URL: ` and `File: ` start the two lines. GetRight's own parser rules (case, tolerance, line length) are not documented in any source available (§10.3; getright.com currently unreachable) [U].
- **Fields carrying database content:** link (`URL:`), series title (folder in `File:` and the `Content-Disposition` header), material title (file name), extension (derived from the link).

### 16.2 Parser safety

| Content | Item title | Series title | Link | Effect today |
|---|---|---|---|---|
| CR / LF | **4** (trailing `\r\n`, e.g. #17116 «013 جلود السباع \r\n») | 0 | 0 | the `File:` line is split; an orphan `.mp4.GetRight` line follows — structurally corrupt file served with 200 |
| TAB | 3,775 (1,392 series) | 24 | 0 | invalid in Windows names; in the header (allowed by HTTP) |
| NUL, other C0, DEL, NEL, U+2028/U+2029 | 0 | 0 | 0 | — |
| A line starting with `URL:` / `File:` inside a value | 0 | 0 | 0 | — |
| `"` in the series title (header parameter) | — | 24 (23 currently successful) | — | `filename="…"` parameter broken |

**Injection:** only CR/LF can start a new line; with CR/LF neutralized in every field no value can create an extra record or directive. None of the three unencodable free-text links contains CR, LF, any control character, `URL:` or `File:`.

### 16.3 The three unencodable free-text link values (pending since ADR-GRX-03)

| Material | Series | Value | Bytes | Options — resulting `URL:` value length |
|---|---|---|---|---|
| 167049 | 10117 | «تفسير جزء تبارك (٥)» (the material's own title) | 33 | (a) escape all non-ASCII 95 · (b) escape only unrepresentable 23 · (c) visible `_` 19 |
| 188936 | 11022 | ≈ 3,477 characters pasted from an archive.org page («Topics way2allah … Terms of Service …») | 4,081 | (a) 7,165 · (b) 3,489 · (c) 3,477 |
| 275327 | 11731 | «١٢٠- مرقاة المفاتيح شرح مشكاة المصابيح …» (the title) | 179 | (a) 527 · (b) 136 · (c) 100 |

Further options: (d) empty `URL:` value + diagnostic (record kept, value not written); (e) omit the record (**rejected** — silent loss); (f) keep the 500 (status quo — whole series unavailable). No option invents a destination; none affects order. **Parser-safety conflict:** none for record injection. **Open compatibility question:** GetRight's maximum line length and its handling of a `URL:` line that is not a URL are unknown [U] — #188936 produces a ≈ 3.5 KB line under (b)/(c).

### 16.4 File and folder names

| Problem | Existing (today) | Introduced by approved Phase A/B rules |
|---|---|---|
| Empty material title | **11** materials (e.g. #22794, #60039, #70186) → `File: …\.mp4.GetRight` | 0 |
| Windows-invalid characters `< > : " \| ? *` in the **folder** | 50 series (48 currently successful) — item titles are already cleaned by the legacy rule | 0 |
| `/` or `\` in the folder | 37 series (all currently successful) — creates unintended sub-folders (e.g. #848 «دروس التفسير - الشيخ/ محمد بسيوني») | 0 |
| Directory traversal (`..` segment) | 0 | 0 |
| Reserved device names (CON, PRN, AUX, NUL, COM1–9, LPT1–9) | 0 | 0 |
| Trailing space / dot | 66,138 items (7,817 series); 2,068 folders — Windows drops them silently | 3 (an emoji removed at the very end) |
| Path longer than 259 characters | 4 items (#106662, #126605, #127683, #176093) | 0 |
| Component longer than 255 | 0 | 0 |
| Extension | from the raw link: 74 empty, 48 malformed (e.g. `"rmvb "`); proposed: from the trimmed URL path, lower-case, `^[a-z0-9]{1,5}$`, else omitted — changes 36 currently successful series | — |

### 16.5 Collisions (Windows-equivalent names: case-insensitive, trailing spaces/dots ignored, same extension)

| Source | Groups / items / series |
|---|---|
| Existing today | 770 groups · 2,279 items · 425 series (412 currently successful) |
| Introduced by approved Phase A/B rules | **0** |
| Introduced by mapping control characters (TAB/CR/LF) to a space | 34 items · 17 series (titles that differ only by a trailing TAB) |

Deterministic options: append ` ({material id})` to **every** member of a colliding group (order-independent — the query has no `ORDER BY`), either for new collisions only or for all. GetRight's behaviour on a duplicate destination (overwrite / rename / prompt) is **unknown** [U] — not assumed.

### 16.6 Consolidated decision table (ADR-GRX-04)

| # | Confirmed problem | Affected | Real example | Proposed solution | Compatibility risk | Currently successful series changed | Class | Recommendation | Owner decision |
|---|---|---|---|---|---|---|---|---|---|
| C1 | CR/LF in titles split records | 4 items / 4 series | #17116 «013 جلود السباع \r\n» | every CR/LF in any field → one space | none (repairs corrupt files) | 4 | **mandatory (parser safety)** | approve | yes |
| C2 | Other control characters (NUL, C0, DEL, NEL, U+2028/9) | 0 | — | same rule, defensive | none | 0 | **mandatory (parser safety)** | approve | yes |
| C3 | TAB in material titles | 3,775 items / 1,392 series | #191747 «… 17 3 20211\t» | TAB → space | creates 34 collision items in 17 series (→ C11) | 1,338 | optional (Windows validity) | approve together with C11 | yes |
| C4 | TAB in series titles (folder) | 24 series | #6047 « \tكيف أتوب …» | TAB → space | header bytes also change | 22 | optional | approve | yes |
| C5 | Unencodable free-text links | 3 items / 3 series (fail today) | #188936 (4 KB pasted text) | (b) escape only the unrepresentable characters + diagnostic; alternatives (a), (c), (d) §16.3 | GetRight line length / non-URL line [U] | 0 (all fail today) | required to remove the remaining 500s | (b) | **yes — choose (a)–(d)** |
| C6 | Empty material titles | 11 items / 10 series | #22794 «» → `….mp4.GetRight` | file name = material ID (`22794.mp4.GetRight`) + diagnostic | none known | 10 | optional | approve | yes |
| C7 | Windows-invalid characters and `/` `\` in folders | 50 + 37 series | #848 «الشيخ/ محمد بسيوني» | apply the existing item-title clean-up to the folder | folder names change | ≈ 85 (48 + 37) | optional (Windows validity) | approve | yes |
| C8 | Reserved device names | 0 | — | append `_` (e.g. `CON_`) — defensive | none | 0 | optional | approve | yes |
| C9 | Trailing spaces / dots | 66,138 items; 2,068 folders | most titles end with a space | **leave unchanged** (Windows strips them); treat as equivalent in C11 | changing them would alter thousands of exports | 0 | — | leave | confirm |
| C10 | Extension extraction | 74 empty, 48 malformed | #2941 `"rmvb "` | from the trimmed URL path, `^[a-z0-9]{1,5}$`, else omitted | none | 36 | recommended (also completes the P3 trim) | approve | yes |
| C11 | Collisions | existing 2,279 items / 425 series; new 34 / 17 (from C3) | #276488 / #276490 «شرح كتاب تنبيه …» (two different files) | ` ({material id})` on every member — (a) new only · (b) all | GetRight duplicate behaviour [U] | (a) 17 · (b) 412 | recommended | (a) now; (b) after the GetRight test | **yes** |
| C12 | Path > 259 characters | 4 items | #106662 | leave + diagnostic (truncation could create collisions) | Windows MAX_PATH [U] | 0 | — | leave | confirm |
| C13 | `"` in the `Content-Disposition` file name | 24 series (23 successful) | #285 | RFC 6266 `filename*` (UTF-8) + ASCII fallback, or replace `"` in the header only | browser download-name handling | 23 (header only) | optional | later (separate) | yes |
| C14 | Material order | all | — | unchanged (query order, as Gen 2) | none | 0 | — | keep | — |

### 16.7 Validation and regression tests

| Kind | Tests |
|---|---|
| Structural (automated) | every block matches `^URL: [^\r\n]*\r\nFile: C:\\Way2Allah\\[^\r\n]*\.GetRight$`; record count = visible material count; record order = query order; body ends with `\r\n\r\n`; no byte < 0x20 except CR LF in their positions; Windows-1256 round-trip |
| Field cases | CR/LF/TAB/NUL in title, series title and link; `URL:` text inside a title; empty title; title of only removable characters; reserved names; `/` `\` `..` in folders; 300-character titles; extensions (none, upper-case, query, trailing space, free text) |
| Collisions | two titles differing only by case, trailing space/dot, TAB; ID suffix on all members; idempotence |
| Byte-level regression | golden files of representative unaffected series — byte-identical; a full local dataset run classifying every changed series by approved rule (C1–C13) |
| Manual (trusted Windows + GetRight) | import of: a C1 series, a C11 series, series 11022 (long `URL:` line), a C7 folder; record GetRight version, Windows locale, results |

### 16.8 GetRight compatibility blockers (unresolved; no results are assumed)

1. Maximum line length and handling of a `URL:` value that is not a URL (C5).
2. Behaviour on duplicate destinations (C11 option b).
3. Treatment of trailing spaces/dots and path lengths > 259 (C9, C12).
4. UTF-8 support (Phase A kept Windows-1256 — not needed for these decisions).

---

## 17. Implementation and verification (2026-11-28)

Authorized by the owner on 2026-11-28 (single comprehensive GRX release). Local only: no production access, no database or schema change, no commit / push / deployment.

### 17.1 Runtime files (Khotab GRX export only)

| File | Status | SHA-256 |
|---|---|---|
| `app/Domain/Content/Http/Controllers/CategoryDownItemsController.php` | modified (baseline `66284ee498b8d7a0fc8fea23b097a6ca7e8948c4b9a5fe5e3884b959376b32b2` = `main` 8fc84f8) | `7524f09c6414286f2f7f6797c9e4e4af90efaaeddef9df50196bccb53ee162c3` *(after §19)* |
| `app/Domain/Content/Support/Grx/KhotabGrxExport.php` | new — record assembly, Windows name safety, collisions, path length | `70a64a326026f7d3a52ab0fcad27f85c04eeb8e9df5bddfda9e383e4ff2211d0` *(after the final review, §18)* |
| `app/Domain/Content/Support/Grx/KhotabGrxText.php` | new — #53/#54 step (moved verbatim), control characters, Phase A rules, visible fallback | `18e07723c73d8262a23281e7c9ca4a55d61f03d22b60bdefa42a8d68081187b3` |
| `app/Domain/Content/Support/Grx/KhotabGrxLink.php` | new — URL line (ADR-GRX-03), storage-node rule (§20), signed-URL protection, C5, extension (C10) | `0773e83e40bc66829c33b9874323077318f6289ffe3ca1fa4fe356d07907064d` *(after §20; §19 state was `9bac172e…`)* |
| `app/Domain/Content/Support/Grx/KhotabGrxDiagnostics.php` | new — structured, de-duplicated diagnostics | `7acfeffa7da8003bf31ccab0655a374d6c236cce118dc78be10d8bb6e1df7c54` |

Tests (not deployed): `tests/Feature/Content/KhotabGrxExportTest.php` (new, 93 tests), `tests/Feature/Content/CategoryDownItemsControllerTest.php` (1 test updated to the approved Group L behaviour: an unknown character now becomes a visible `_` with a diagnostic instead of a 500). No route, view, config, migration, `.env`, `public_html` or dependency change. Runtime requirements: PHP 8.3; `Normalizer` (ext-intl or the already-installed runtime dependency `symfony/polyfill-intl-normalizer`; NFC / NFKC results are fixed by the Unicode stability policy); the existing cache store (diagnostic de-duplication).

### 17.2 Decisions implemented

| Decision | Implementation |
|---|---|
| ADR-GRX-01 | Windows-1256 body, headers, record template, material order (query order) unchanged |
| ADR-GRX-02 (Phase A, A–L) | #53/#54 step first and unchanged; escalation only for still-unencodable strings: NFC → Group B sequences S1–S7 → presentation forms / ﷲ ﷻ with context-aware spacing → tables E, F, G1, H, I (formatting controls), J; G2 and I-whitespace by reviewed context; emoji blocks removed (K); a removal merges only the two spaces it leaves; anything else → `_` + diagnostic (L) |
| ADR-GRX-03 | valid URLs: trim (P3), non-ASCII bytes of path and query → UTF-8 `%XX` (P1/P2), control characters → `%XX`; existing `%XX`, reserved characters (P5), internal spaces (P4 deferred), scheme, host, fragment untouched; signed URLs (best-effort detection) trimmed only |
| C1–C4 | CR, LF, TAB, NUL, other C0, DEL, NEL, LS, PS → one space in titles and folder; in links encoded (valid URL) or spaced (other values) |
| C5 | **option (c)**: a value that is not a usable URL is written as stored; only characters Windows-1256 cannot hold become a visible `_`, plus a diagnostic. Never repaired, never dropped, order kept. Chosen because it treats the 3 values exactly like the 141 other invalid values (written as stored) and like the approved title fallback; percent-escaping a non-URL would make it look like a URL. **Remaining conflict:** #188936 stays a ≈ 3.5 KB `URL:` line — GetRight's line-length handling is unverified |
| C6 | empty / dots-only name → material id; empty folder → series id (also fixes the series with an empty title, which produced `C:\Way2Allah\\` before) |
| C7, C8 | legacy clean-up now also applied to the folder (removes separators, hence traversal); reserved device names get `_` |
| C9 | material names keep trailing spaces (always followed by `.{extension}.GetRight`); **folder names lose trailing dots / spaces** (final review, §18 — Windows strips them only from the last path segment). Collision comparison uses the final file name with trailing dots / spaces ignored |
| C10 | extension from the trimmed link path (`?` / `#` removed), lower-case, `^[a-z0-9]{1,5}$`, else none; template `{name}.{extension}.GetRight` unchanged |
| C11 | Windows-equal final names (case-insensitive) → ` ({material id})` on every member — independent of row order; existing and new collisions |
| C12 | paths > 259 characters shortened at a character boundary, ending ` ({material id})` |
| C13 | **superseded by §19**: RFC 6266 / RFC 8187 header (`filename*` UTF-8 + ASCII `filename` fallback) via Symfony `HeaderUtils::makeDisposition()` |
| Logging | one structured warning per export with anomalies (ids, event types, counts, code points — never titles or links), de-duplicated per fingerprint for 24 h (errors 1 h) via the existing cache; no global logging change |

### 17.3 Deferred

| Item | Reason |
|---|---|
| P4 internal spaces in URLs | **implemented in §19** (owner authorization 2026-11-28) |
| C13 full RFC 6266 `filename*` | **implemented in §19** |
| Editorial correction of the 144 links | separate data task (`grx-download-link-data-quality.md`) |
| GetRight behaviour (line length, non-URL `URL:` lines, duplicate destinations, long paths) | no GetRight environment; nothing claimed |

### 17.4 Corpus verification (local `olddb`, every visible series) — *first run; final figures in §18.3*

Baseline = a verbatim copy of the original controller body; new = the implemented builder; same rows, same order.

| Measure | Whole-series | Category-specific |
|---|---|---|
| Exports tested | **14,115** | **72,516** |
| Failing before → after | **213 → 0** | **715 → 0** |
| Previously failing, now valid | 213 | 715 |
| Previously working, byte-identical | 12,103 | 66,393 |
| Previously working, intentionally changed | 1,799 | 5,408 |
| Unexplained differences | **0** | **0** |
| Structural errors | **0** | **0** |

Records checked: 803,024. Every new body: one block per visible material, Windows-1256, no control byte outside the CR LF delimiters, no empty / reserved / Windows-invalid / duplicate name, longest path 259, deterministic (built twice, identical).

Changed previously-working whole-series exports by cause (an export can have several): control characters in names 1,341 · Windows-equal names given the id 356 · whitespace-trimmed URLs 108 · folder clean-up 84 · extension 36 · folder control characters 22 · empty title → id 10 · non-ASCII URL encoded 7. Long-path shortening (C12) occurs only in exports that failed before (series 5539, 6858). Diagnostics over all 86,631 exports: empty-name fallback 38 · link value altered 11 · long path 8 · character fallback 5 · whitespace context 2 (event counts, not log lines).

### 17.5 HTTP verification (real kernel, routing, listing query order, headers, logs)

1,534 requests (all 928 previously failing exports, 604 sampled working exports, the 2 incident URLs): **all 200**; body identical to the builder's output for the listing query's own row order in **1,534 / 1,534** (material order preserved); headers correct in 1,534 / 1,534. Production incident: `/khotab-series-12242-38.grx` and `/khotab-series-12242.grx` → 200, Windows-1256, 3,594 bytes, 14 records, «سَنَةً يَتِيهُونَ» without U+06DB. Logs: 26 warning lines for the 928 previously failing exports, **0** added by an identical repeat pass, 0 errors, longest line 258 bytes.

### 17.6 Regression

| Suite | Result |
|---|---|
| `KhotabGrxExportTest` + `CategoryDownItemsControllerTest` | 111 / 111 |
| `tests/Feature/Content` | 1,765 passed, 1 skipped |
| `tests/Feature/Anasheed` | 39 passed |
| `tests/Feature/Admin` | 1,530 passed, 13 skipped |
| `tests/Feature/Engagement`, `Ads`, `Identity`, `Pages`, `Support`, `tests/Unit`, `tests/Architecture` | 28 · 100 · 185 · 48 · 538 (+38 skipped) · 89 · 7 — all passed |
| `tests/Feature/DeploymentInstallerControllerTest.php` | 7 / 8 — the failing test is **unrelated and environmental**: `RoleSeeder` gives super-admin to vBulletin user 16715 when it exists, and the test reads the real local vBulletin database where it does; no GRX code is involved |
| PHPStan | 0 errors |
| Pint | passed (whole project) |

Isolation: individual downloads, public pages, search, AdminCP and Anasheed exports are covered by the suites above and share no code with the GRX classes; no database value is read differently or written.

### 17.7 Readiness and manual deployment

**Assessment: READY FOR OWNER-MANAGED PRODUCTION DEPLOYMENT** on the evidence above. Remaining limitation: GetRight itself is untested (§17.3).

Procedure (WHM root terminal; `APP=/home/w2acp/laravel-app`, `PHP=/usr/local/bin/ea-php83`):
1. **Gate:** `cd "$APP" && sha256sum app/Domain/Content/Http/Controllers/CategoryDownItemsController.php` must print `66284ee498b8d7a0fc8fea23b097a6ca7e8948c4b9a5fe5e3884b959376b32b2`; `ls app/Domain/Content/Support/Grx 2>/dev/null` must print nothing; `$PHP -r 'require "vendor/autoload.php"; echo class_exists("Normalizer") ? "ok\n" : "missing\n";'` → `ok`.
2. **Backup:** `BK=/home/w2acp/deploy-backups/grx-fix-$(date +%Y%m%d-%H%M%S); mkdir -p "$BK" && cp -p app/Domain/Content/Http/Controllers/CategoryDownItemsController.php "$BK/" && sha256sum "$BK/CategoryDownItemsController.php"`.
3. **Install** (as w2acp, or `install -o w2acp -g w2acp` as root): `mkdir -p app/Domain/Content/Support/Grx`; copy the four new files first, then the controller; `sha256sum` each against §17.1; mode 0644.
4. **Checks:** `$PHP -l` on the five files; `$PHP artisan route:list --path=grx` (routes unchanged); `curl -s -o /dev/null -w '%{http_code}\n' https://way2allah.com/khotab-series-12242-38.grx` → 200 (and the whole-series URL); one previously working series downloads unchanged.
5. **Monitor:** the error line `iconv to windows-1256 failed after normalization` must stop; new warnings read `data-quality diagnostics` (de-duplicated).
6. **Rollback:** `cp -p "$BK/CategoryDownItemsController.php" app/Domain/Content/Http/Controllers/` and `rm -r app/Domain/Content/Support/Grx`; no cache, route or data step needed (OPcache revalidates; restart PHP-FPM only if it does not).

---

## 18. Final review (2026-11-28)

Focused review of the implementation against the code; no investigation reopened, no unrelated change.

### 18.1 Findings

| # | Point | Result |
|---|---|---|
| 1 | Logging de-duplication, cache growth / availability, failure handling | **No defect.** `Cache::add()` on the file store is atomic under an exclusive lock and returns `false` only when the key exists or a concurrent request holds the lock (that request logs). An unwritable store throws → caught → the diagnostic is logged anyway. One cache entry (≈ 100 bytes) per **distinct** fingerprint per window (24 h warnings, 1 h errors); identical repeats reuse the same entry; locally ≈ 26 distinct fingerprints cover all 928 previously failing exports. Entries for fingerprints never seen again stay until the store is cleared (file store) — negligible. Unrelated errors are untouched (only this export's events are logged). |
| 2 | Trailing dots / spaces | **Defect fixed (folders).** Windows strips trailing dots / spaces only from the **last** path segment: a folder created as `title ` becomes `title`, while `C:\Way2Allah\title \file` keeps the space in a middle segment. Folder names now lose trailing dots / spaces (2,050 series end with one). Material names are unaffected (always followed by `.{extension}.GetRight`); for an empty extension the final name `name.` is compared as `name` in collision detection. |
| 3 | Long paths | **No defect; limitations documented.** Limit 259 characters (MAX_PATH 260 incl. the terminator) on the full `File:` value; folder capped at 205 characters, so the folder path stays ≤ 218 (CreateDirectory's 248 limit); components ≤ 244 (< 255). All remaining characters are in the Windows-1256 repertoire (BMP), so characters = UTF-16 units. **Limitations:** the check assumes the absolute root `C:\Way2Allah\` written in the file; if GetRight or the user relocates downloads, the real path length differs; Windows long-path opt-in is not relied on. |
| 4 | Malformed URLs and parser safety | **No defect.** Adversarial cases — signed URL with CR/LF, fragment with CR/LF, U+2028 / U+0085 in free text, a 4 KB free-text value, folder and title carrying `URL:` / `File:` lines — produce exactly one well-formed record per material and exactly two line-start markers per record. A 4 KB free-text value remains one long `URL:` line (GetRight's limit unverified). |
| 5 | Deployment-installer test failure | **Reproduced on the pre-GRX baseline** (`git archive` of `main` 8fc84f8 with its own vendor / autoload, local `.env`): same 7 / 8, same failing assertion (`VbUser` 16715 super-admin membership from `RoleSeeder` reading the real local vBulletin database). Pre-existing, environmental, unrelated to GRX. The temporary tree (and its `.env` copy) was deleted. |
| 6 | Uniqueness after truncation and all transformations | **Hardened.** A shortened name ending ` ({id})` could in theory equal another material's literal title; a final pass after every transformation now gives any remaining Windows-equal record its id (ids are unique → settles in one pass). Test: titles `A`, `a`, `A (1)` → `A (1)`, `a (2)`, `A (1) (3)`. |
| 7 | Isolation | **Confirmed.** Runtime changes: exactly the five files of §17.1; no route, view, config, migration, dependency, `.env` or `public_html` change. |

### 18.2 Tests after the fixes

`KhotabGrxExportTest` + `CategoryDownItemsControllerTest` 113 / 113 (2 tests added: folder trailing dots / spaces; final uniqueness) · `tests/Feature/Content` 1,767 passed, 1 skipped · `tests/Feature/Anasheed` 39 · PHPStan 0 errors · Pint passed. Earlier full-suite results (§17.6) are unaffected by the change (GRX-only files).

### 18.3 Corpus and HTTP verification (final code)

| Measure | Whole-series | Category-specific |
|---|---|---|
| Exports tested | 14,115 | 72,516 |
| Failing before → after | 213 → **0** | 715 → **0** |
| Previously working, byte-identical | 10,385 | 57,260 |
| Previously working, intentionally changed | 3,517 | 14,541 |
| Unexplained differences | **0** | **0** |
| Structural errors (incl. folder ending in dot / space, duplicate names) | **0** | **0** |

Changed previously-working whole-series exports by cause: folder trailing dots / spaces (C9) 2,050 · control characters in names 1,341 · Windows-equal names given the id 356 · whitespace-trimmed URLs 108 · folder clean-up 62 (+27 with control characters, +17 control characters only) · extension 36 · empty title → id 10 · non-ASCII URL encoded 7. Longest path 259.
HTTP (real kernel): 1,534 requests — all 200, body = builder output for the listing query order in 1,534 / 1,534, headers correct; incident URLs `/khotab-series-12242-38.grx` and `/khotab-series-12242.grx` → 200, 14 records, Windows-1256; logs: 26 warning lines, 0 added by an identical repeat, 0 errors, longest line 258 bytes.

### 18.4 GetRight compatibility — not verified

No GetRight environment was available; **no GetRight compatibility is claimed**. Unverified: import of Windows-1256 lists on current GetRight versions; maximum line length (one `URL:` line of ≈ 3.5 KB, #188936); handling of `URL:` values that are not URLs (144 stored values, unchanged as before); duplicate destinations (now prevented by unique names); paths near 259 characters; the visible `_` and ` ({id})` in names. All encoding, structural and regression properties above are verified independently of GetRight.

### 18.5 Status

**Technically ready** for inclusion in the owner's combined production release. No deployment package was prepared (owner instruction); the deployment and rollback steps in §17.7 remain valid with the updated checksum of `KhotabGrxExport.php` (§17.1). Not staged, committed, pushed or deployed.

---

## 19. Final technical improvements: C13 (RFC 6266 / RFC 8187) and P4 (2026-11-28)

Authorized by the owner on 2026-11-28; GRX-only; no database, routing, Anasheed or individual-download change.

### 19.1 Content-Disposition (C13)

`CategoryDownItemsController::disposition()` builds the header with Symfony's `HeaderUtils::makeDisposition()` (no manual header string):

- `filename*=utf-8''…` — `Way2Allah-{series title}.grx`, the title prepared like a GRX name: control characters → space (no header injection possible), the legacy Windows clean-up (removes `/ \ : * ? < > | "`), trailing dots / spaces dropped, at most 150 characters; `rawurlencode` (RFC 8187) by Symfony;
- `filename=` ASCII fallback — the same name when the title is plain printable ASCII without `%` (then Symfony emits only `filename`, exactly as before, e.g. `attachment; filename="Way2Allah-My Series.grx"`); otherwise `Way2Allah-{series id}.grx` (OLD's own naming);
- empty title → `attachment; filename=Way2Allah-{series id}.grx`;
- the body remains Windows-1256; only the header changed.

Verification: all 14,115 visible series produce a header matching the RFC 6266 / 8187 form, without control characters, `.grx` preserved in both names (14,104 with `filename*` and the id fallback; 11 ASCII titles with `filename` only; longest header 611 bytes). Feature tests: Arabic, ASCII, `%`, quote / TAB / slash / colon, CR/LF injection attempt, 300-character title (150 kept), trailing dots / spaces, empty, null. **Real browser (headless Chrome, real application on a local port):** series 12242 (Arabic), 1050 «Reflections» (ASCII), 285, 6047 (TAB in the title) and 11479 (longest title, 99 characters) — each saved under exactly the decoded `filename*` name (ASCII: `filename`), body Windows-1256 (`URL: …`). Other browsers were not tested.

### 19.2 Internal URL spaces (P4)

In a valid, non-signature-sensitive URL, each literal space in the path or query → `%20` (a space is not a legal URI character; `%20` is its only meaning-preserving form; the host, validated as letters / digits / dots / hyphens, cannot contain one). Unchanged: existing `%XX` (`%` is never encoded — no double encoding), reserved delimiters, scheme, host, fragment, signature-sensitive URLs (trimmed only) and every value that is not a usable URL (stays text — e.g. `18ramadan 1.21 MB ` is not turned into an apparent URL). Stored values unchanged.
Affected data: 3 materials — #126252, #158763 (also keeps its truncated `%D`), #240955. Their links point to files that are not in their archive.org items' listings (§15.2), so the stored links stay broken either way; the encoding makes them syntactically valid without changing their meaning.

### 19.3 Output differences

| Comparison | Result |
|---|---|
| Against the **latest reviewed implementation** (frozen copy), all 14,115 + 72,516 exports | **3 + 4 exports changed**, all in the `URL:` lines of #126252, #158763, #240955 (P4) — 0 unexpected; every other export byte-identical |
| Against the **pre-GRX baseline** | failing 213 + 715 → **0**; byte-identical 10,383 + 57,258; intentionally changed 3,519 + 14,543 (new cause: internal spaces encoded (P4) 3 + 4); **0** unexplained |
| Structure (all exports) | **0** errors — record count, Windows-1256, no control bytes, unique Windows-equal names, no empty / reserved / invalid names, folders without trailing dots / spaces, longest path 259 |

### 19.4 Tests

`KhotabGrxExportTest` + `CategoryDownItemsControllerTest` 127 / 127 (14 new cases) · `tests/Feature/Content` 1,781 passed, 1 skipped · `tests/Feature/Anasheed` 39 · PHPStan 0 errors · Pint passed. HTTP-level verification (real kernel): 1,534 requests — all 200, body = builder output in 1,534 / 1,534, RFC 6266 / 8187 header valid in 1,534 / 1,534; incident URLs `/khotab-series-12242-38.grx` and `/khotab-series-12242.grx` → 200, 14 records; 26 warning lines, 0 added by an identical repeat, 0 errors.

### 19.5 Remaining limitations

- GetRight itself remains untested (§18.4); no compatibility is claimed.
- Browser download naming verified in Chrome only.
- ASCII fallback for non-ASCII titles is the series id (by design; no transliteration).
- The 144 invalid stored links are unchanged; **closed by the owner on 2026-11-28 as an existing data-quality issue outside the current release scope** (`grx-download-link-data-quality.md` §5).

### 19.6 Status

Superseded by §20.7. Runtime files and checksums: §17.1. **Technically ready** for the owner's combined production release; not packaged, staged, committed, pushed or deployed.

## 20. Retired archive.org storage nodes — targeted GRX normalization (ADR-GRX-03 addendum, 2026-11-28)

Approved by the owner on 2026-11-28 for local implementation. It applies to the GRX export only and runs in memory. **Stored data is unchanged:** no database, schema, migration or SQL change, and no stored-URL correction. The shared `ArchiveOrgLink` helper and its 12 call sites are unchanged, and so are individual downloads, Anasheed, Telawah, Variety, the player, public pages and AdminCP. GRX encoding, structure, file names and headers are also unchanged.

### 20.1 Decision

- **Rule:** a retired storage-node link `http(s)://ia{n}.us.archive.org/{n}/items/{item}/{file…}` is written in the `URL:` line as `https://archive.org/download/{item}/{file…}`.
- **Why:** this is the address archive.org resolves to a live node. OLD's GRX (through `khotab-download-{id}.htm` → `fix_archive_links()`) and Laravel's individual download (F05-1) already send these links there. Gen 2's GRX wrote them raw (`grx-download-link-data-quality.md` §5.4).
- **Not applied:** the broader `normalize()` behaviour (84,030 links) was not adopted.
- **Destination:** downloads still go straight to archive.org. There is no Way2Allah URL and no proxy.

### 20.2 Eligibility (all conditions required; not broadened)

1. passes `isUsableUrl()` (http/https, ASCII host);
2. not signature-sensitive (the new step runs after the signed-URL branch);
3. host matches `^ia\d+\.us\.archive\.org$` (case-insensitive);
4. path matches `^/\d+/items/{item}/{file…}` (item = one segment, file = at least one byte);
5. no query, fragment, explicit port or user information, not even an empty `?` or `#`.

**Identity guard:** `KhotabGrxLink::storageNodeDownload()` accepts the result of the unchanged `ArchiveOrgLink::normalize()` only when it equals `https://archive.org/download/` + the stored item and file bytes. Any other result keeps the stored link. That includes the empty or trailing segments the helper would collapse.

After the rule, the existing P1–P4 encoding runs unchanged. Existing `%XX` sequences are kept byte for byte, and the file extension (C10) is still taken from the stored link.

### 20.3 External verification (2026-11-28; read-only; representative sample, not exhaustive)

**Sample:** 40 of the 3,362 eligible links, chosen with a fixed seed: one from each of the 20 most common hosts, 6 with percent-encoding and 14 random. They cover 37 items and 34 hosts.

**Method:** ranged GET requests (bytes 0–65,535) for the original and the rewritten URL, plus archive.org's metadata API for each item.

| Check | Result |
|---|---|
| Original link | 16 / 40 work (206). 24 fail: 15 × HTTP 500, 8 × DNS failure or time-out, 1 × redirect then time-out |
| Rewritten link | **40 / 40** work (206) |
| Item exists and file is in the item's listing | 40 / 40 |
| Rewritten total size = listing size | 40 / 40 |
| archive.org's first redirect keeps `/items/{item}/{file}` | 40 / 40 |
| Both links working: same total size and same first 64 KB (SHA-256) | 16 / 16 |
| Final host | archive.org data nodes (`dn*.ca.archive.org`, one `ia*.us.archive.org`). No Way2Allah host |

**Confirmed:**
- Media identity is preserved (item and file are unchanged; archive.org item identifiers are unique).
- In the sample, the rewrite made every failing link work and did not break any working one.
- No wrong or proxied destination appeared.

**Not established:**
- Not all 3,362 destinations were individually tested. The sample is weighted toward the most common hosts and does not measure a population failure rate.
- GetRight itself was not tested (§18.4), including its TLS support for `https://`. Many GRX links were already `https://archive.org`, so this rule adds no new kind of URL.
- These results reflect archive.org's behaviour on 2026-11-28.

### 20.4 Implementation

- **`KhotabGrxLink`:** adds `storageNodeDownload()` and one call in `url()`, after the signed-URL branch and before fragment handling and P1–P4 encoding. The class docblock is updated.
- **Diagnostics:** no counter and no log entry. A successful rewrite is an approved routine transformation, consistent with the diagnostics policy, so there are no new events, cache entries or log lines.
- **Runtime checksums (SHA-256):**
  - `KhotabGrxLink.php` `0773e83e40bc66829c33b9874323077318f6289ffe3ca1fa4fe356d07907064d`;
  - unchanged: `CategoryDownItemsController.php` `7524f09c…`, `KhotabGrxExport.php` `70a64a32…`, `KhotabGrxText.php` `18e07723…`, `KhotabGrxDiagnostics.php` `7acfeffa…`;
  - shared helper `app/Support/Media/ArchiveOrgLink.php` `bbbe1ee867416e56c7450e03fb0d1a1bed6ac817d20f093ef18938e69a94d99a`, unchanged since `a31fda7`.
- **Comparison baseline:** the latest reviewed version (§19 state). The reconstructed pre-change `KhotabGrxLink` reproduces its recorded checksum `9bac172e…` exactly.

### 20.5 Verification

| Check | Result |
|---|---|
| Eligible records (all 260,658 visible records, counted independently) | **3,362** (859 archive.org items) |
| Against the latest reviewed implementation, 14,115 whole + 72,516 category exports | **783 + 1,576 exports changed**: 3,362 + 4,433 records, all `URL:` lines, every one attributed to the rule (canonical address = node item and file; `File:` line unchanged). 0 unexpected; 0 eligible records left unchanged; all other exports byte-identical (13,332 + 70,940) |
| Failures / structure | 0 Windows-1256 failures; 0 structural errors (record count, control bytes, names, reserved names, folders, Windows-equal uniqueness); longest path 259 |
| Determinism | every export built twice: identical (0 differences) |
| Diagnostics | the 783 affected series produce identical events with the rule and without it (0 differ) |
| HTTP (real kernel) | 1,730 requests (928 previously failing, 604 working samples, 196 exports with node links, 2 incident URLs): all 200; body = builder output and RFC 6266 / 8187 header valid in 1,730 / 1,730; 0 node URLs left; 1,115 canonical URLs written in the node exports; 0 `way2allah.com/khotab-download` URLs |
| Incident URLs | `/khotab-series-12242-38.grx` and `/khotab-series-12242.grx` → 200, 14 records |
| Logs | 28 warning lines (26 earlier plus 2 pre-existing anomalies in the added node series), 0 added by an identical repeat, 0 errors |

### 20.6 Tests

- **New cases in `KhotabGrxExportTest`:**
  - positive: real #4864 and #20388 shapes, https, upper-case host, existing `%XX`, nested path, whitespace, P4 and P1 after the rule;
  - negative: canonical http/https/www, archive.org `/items/` without a node host, `dn*` node, `ia*` without `.us`, look-alike host, other host, query, empty query, fragment, empty fragment, port, user information, node `/download/` and `/details/`, non-numeric directory, item without a file, trailing slash, and the identity-guard cases;
  - a signed node link;
  - pinning of the shared helper's output;
  - an end-to-end record (name and extension kept, no diagnostics, no warning).
- **Results:**
  - `KhotabGrxExportTest` + `CategoryDownItemsControllerTest` 162 / 162, plus `tests/Unit/Support/ArchiveOrgLinkTest` (182 together);
  - `tests/Feature/Content` + `tests/Unit` 1,905 passed, 1 skipped;
  - `tests/Feature/Anasheed` 39 / 39;
  - PHPStan 0 errors; Pint passed.

### 20.7 Remaining limitations and status

- GetRight compatibility is still untested; it is claimed for neither the rule nor the export (§18.4).
- The external evidence is a 40-link sample from one date. archive.org may change how it serves files.
- `dn*.ca.archive.org` and other archive.org hosts are outside the reviewed rule and written as stored.
- The 144 invalid stored links are **closed** (owner, 2026-11-28) as an existing data-quality issue outside the current release scope. They are unchanged.

**Status:** the runtime file table is in §17.1. **Technically ready** for the owner's combined production release. Not packaged, staged, committed, pushed or deployed.
