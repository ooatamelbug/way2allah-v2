# GRX export encoding — investigation report

**Status:** Phase 1 + Phase 2 reconciliation (§13). The solution design is in `grx-export-solution-design.md`.
**Date:** 2026-11-26 · **Baseline:** `main` at `8fc84f8ad465b74afe3cdcc2bddd2c48576c029a`, clean working tree · **Phase:** 1 — investigation only.
No runtime code, data, encoding, logging or configuration was changed; production was not accessed. Local evidence comes from the local `olddb` copy (MySQL 5.7) and in-process requests through the real Laravel HTTP kernel, with logging redirected to a scratch file.
**Legend:** **[C]** confirmed locally · **[P]** needs production evidence (section 10) · **[H]** hypothesis.

---

## 1. Executive summary

- **The production error is the intended "unknown character" path of an earlier, deliberate repair — not a new defect and not related to the 2026-11-26 deployment.** `CategoryDownItemsController` normalizes a fixed allowlist of characters (decision-log #53, #54), keeps `iconv()` strict on purpose, and on any remaining unconvertible character logs one `ERROR` line and returns a controlled **HTTP 500** (an HTML error page, no file). **[C]**
- **Root cause of the reported example — confirmed.** Item **211486** (series **12242**, «الخروج من التيه») has the title «أَرْبَعِينَ سَنَةً **ۛ** يَتِيهُونَ فِي الْأَرْضِ- الخروج من التيه». The «ۛ» is **U+06DB ARABIC SMALL HIGH THREE DOTS**, a Quranic pause mark (waqf al-muʿānaqa). Windows-1256 has no code for it and it is not in the #54 allowlist (which has its neighbours U+06DA and U+06E1–U+06E6). Reproduced locally: both `/khotab-series-12242.grx` and `/khotab-series-12242-38.grx` return 500 and log exactly the production line. **[C]**
- **The problem is inherited from legacy, and legacy was worse.** Gen 2 (`7amlat/functions.php` `DownItems()`) and OLD (`modules/Khotab/index.php` `DownSeries()`) run the same bare `iconv('utf-8', 'windows-1256', …)` after the download headers are sent; on failure they served **HTTP 200 with an empty body** — a silently useless file — and wrote only a PHP notice. On a 291-series sample, legacy would have served empty files for **49** series; Laravel serves 40 of them correctly (the #53/#54 repairs) and fails visibly for 9. **[C]**
- **Scale (local data).** **213** of the 14,267 series with visible items (≈ 1.5 %) still fail: **928** failing `.grx` URLs (213 whole-series + 715 of the 72,961 series-category variants). The causes are not one character but **106 distinct codepoints** in seven classes — Quranic marks, Arabic presentation forms (text pasted from PDFs), invisible bidi controls, Persian digits, emoji/symbols, ornate brackets, and non-ASCII characters inside 8 **links**. **[C]** Production data may differ. **[P]**
- **Diagnostics gap.** For 15 of the 213 series the log line says `"item_id": null` — the cause is in the series title or in a link, which the diagnostic loop does not examine. **[C]**
- **Why ~4,020 lines.** Each failing request (GET or HEAD) writes exactly one line. The `.grx` links are plain, followable links on tens of thousands of category-series pages; `robots.txt` (local copy) disallows nothing; each request also scans the whole items table locally (no `ser_id` index). Crawler traffic is the most likely multiplier. **[H]** — access logs needed. **[P]**
- **No solution is selected.** Section 9 compares options; the recommended next phase is a short production read-only evidence pass, then an owner decision on the normalization policy and the fallback for characters that cannot be represented.

---

## 2. Production evidence (as reported by the owner)

| Item | Value |
|---|---|
| Message | `production.ERROR: khotab-series .grx export: iconv to windows-1256 failed after normalization` |
| Example | `series_id` 12242, `item_id` 211486 |
| Earliest line in the available log | 2026-11-20 |
| Matching lines | ≈ 4,020 (lines, not requests or users) |
| Relation to the Multi-Author deployment (2026-11-26) | predates it; no shared code (`CategoryDownItemsController` was not part of that release) **[C]** |

---

## 3. Legacy implementations **[C]**

| | Gen 2 (owner's "Legacy", primary visitor reference) | OLD (PHP-Nuke) |
|---|---|---|
| URLs (`.htaccess`) | `khotab-series-{id}.grx`, `khotab-series-{id}-{cat}.grx` → `categories/downitems.php` (lines 226–227) | `khotab-series-{id}.grx` → `new_modules.php?name=Khotab&op=DownSeries` (line 346); no category variant |
| Code | `categories/downitems.php` → `functions.php:713-747` `DownItems()` | `modules/Khotab/index.php:741` `DownSeries()` |
| Query | `ser_id = id AND hidden = '0'`, optional `khotab_category_index` join, **no ORDER BY** | `ser_id = id AND hidden = '0' ORDER BY weight ASC` |
| `URL:` line | the item's raw `link` (archive.org) | `https://way2allah.com/khotab-download-{id}.htm` |
| `File:` line | `C:\Way2Allah\{series title}\{title}.{ext}.GetRight` | `C:\Way2Allah\{author}\{series}\{title}.{ext}.GetRight` |
| Title clean-up | `\` `/` → `-`; `* ? < > | "` → space; `:` → `_` (series title not cleaned) | same |
| Encoding | `echo iconv('utf-8', 'windows-1256', $Content)` | same |
| File name | `Way2Allah-{series title}.grx` | `Way2Allah-{series id}.grx` |
| On an unconvertible character | headers already sent → **200, empty body**; `iconv(): Detected an illegal character` notice (Gen 2 sets `display_errors` off at runtime — the notice goes to the PHP error log) | same |
| Audio / video | no `vedio` filter — one list for the series | same |

**Format and consumer.** A `.grx` file is a **GetRight** download-manager list: `URL:` / `File:` pairs, blank-line separated, CRLF. `File:` is a Windows path ending in `.GetRight` (GetRight's partial-download suffix). The pages tell visitors to install GetRight first (`categories/series.php:94-99`, Laravel's `series-download-panel`).

**Why Windows-1256.** The code and comments target a Windows program that reads list files in the system ANSI code page; Windows-1256 is the Arabic ANSI code page. The project kept this as a contract (decision-log #53: "the single most important behavior to not silently 'fix' to UTF-8"). Whether current GetRight versions would read UTF-8 correctly has **not** been verified (section 11).

**Other GetRight exports (context).** `var-series-{id}.grx` (anasheed) is a separate generator that sends **UTF-8 without conversion** in both Gen 2 and Laravel — it never fails, but it is inconsistent with the khotab contract. `cds-series-{id}.grx` was not reproduced in Laravel. Neither is part of this error.

---

## 4. Laravel implementation **[C]**

**Flow.**
`GET|HEAD /khotab-series-{series}[-{category}].grx` (`routes/content.php:247-252`)
→ `CategoryDownItemsController::show()`
→ `Series::findOrFail()` (404 for a missing series)
→ `ContentListingService::khotabLinksForSeriesDownload()` (Gen 2 query, no ORDER BY)
→ per item: `normalizeForWindows1256Export()` on the title, then Gen 2's clean-up; the series title (folder) is normalized too
→ `@iconv('utf-8', 'windows-1256', $content)`.

**Normalization (allowlist, #53/#54).** Recompose ا + U+0654/U+0655/U+0653 → أ إ آ; ٱ → ا, ی → ي; remove U+0670, U+06E1, U+0653, U+06DA, U+06E6, U+06E5, U+06E4, U+08F1 and U+200F; Arabic-Indic digits → ASCII; ﷺ → «صلى الله عليه وسلم». Applied to **titles only** — never to links.

**After `iconv()` fails** (`CategoryDownItemsController.php:166-197`):
1. re-encode each item **title** separately to find the first failing item;
2. `Log::error(…, ['series_id', 'category_id', 'item_id'])` — one line;
3. `abort(500)` → Laravel's HTML 500 page (6,592 bytes locally, `text/html`, no `Content-Disposition`). `HttpException` is not reported again by the exception handler, so there is no second log entry.

**Response.** Never a partial or corrupt file: either the complete Windows-1256 file (200) or the 500 page.

**Tests.** `tests/Feature/Content/CategoryDownItemsControllerTest.php` — 18 tests: format, headers, category filter, Windows-1256 round-trip, clean-up, hidden items, 404, each normalization class, real previously failing items, and "an unknown character still gives a controlled 500".

### Reproduction (local, read-only)

| Request | Result |
|---|---|
| `GET /khotab-series-12242.grx` | 500, 6,592 B HTML, ≈ 430–550 ms; log: `{"series_id":12242,"category_id":null,"item_id":211486}` |
| `GET /khotab-series-12242-38.grx` (category of item 211486) | 500; log: `{"series_id":12242,"category_id":38,"item_id":211486}` |
| `HEAD /khotab-series-12242.grx` | 500, empty body; **one log line**, full query executed |
| `GET /khotab-series-7299.grx` (series title in presentation forms) | 500; log `"item_id": null` |
| `GET /khotab-series-8446.grx` (item 134918's link contains «٢٣») | 500; log `"item_id": null` |
| `GET /khotab-series-6329.grx` (repaired in #54) | 200, 6,148 B Windows-1256 file — control |

Steps: (1) the item title from `nuke_islamic_khotab` id 211486; (2) apply the controller's own `normalizeForWindows1256Export()` (via reflection); (3) `iconv()` each character → only U+06DB fails; (4) request the URL through the HTTP kernel. The local title equals the production example's behaviour; that it is byte-identical to production is **[P]** (query in section 10).

---

## 5. Legacy-to-Laravel parity **[C]**

Byte comparison of the real controller against a line-for-line replica of Gen 2 `DownItems()` on the same rows (every 50th series with visible items plus 7 known cases; 293 series):

| Outcome | Series |
|---|---|
| Identical bytes | 242 |
| Legacy: empty file · Laravel: correct file (#53/#54 normalization) | 40 |
| Legacy: empty file · Laravel: 500 + log | 9 |
| Orphan series id (no series row): legacy builds a file without a folder · Laravel 404 (pre-existing, `findOrFail`) | 2 |
| Unexplained differences | 0 |

| Difference | Kind |
|---|---|
| Unconvertible text: legacy 200 + empty body → Laravel 500 + `ERROR` log | intentional (owner decision #53: no silent empty file) |
| Allowlisted characters normalized instead of failing | intentional (#53, #54) |
| Missing series → 404 instead of a file with an empty folder | intentional (`findOrFail`) |
| Two `Cache-Control` header lines merged into one | intentional, equivalent |
| URL scheme (Gen 2 raw links vs OLD `khotab-download-{id}.htm`), order, file name | Laravel follows Gen 2 (primary reference); OLD differs |

**Conclusion:** the condition is **inherited**. Laravel did not introduce it; it narrowed it (fewer failing series) and made the remainder visible.

---

## 6. Data investigation (local `olddb`) **[C]**

Scan of all 262,841 visible items in a series and all series titles, using the controller's own normalization:

| Measure | Value |
|---|---|
| Series with visible items | 14,267 |
| Failing series | **213** (198 video, 15 audio) |
| … through an item title | 198 |
| … through the series title only | 11 |
| … that would log `item_id: null` (series title or link only) | 15 (e.g. 7299, 7303–7313, 7919, 8446, 12423) |
| Failing items | 526 (8 of them through the **link**) |
| Failing URLs | 928 = 213 `-{id}.grx` + 715 of 72,961 `-{id}-{cat}.grx` |
| Malformed UTF-8 titles | 0 |

**Unconvertible characters — 106 codepoints in 7 classes:**

| Class | Codepoints | Occurrences | Examples |
|---|---|---|---|
| Arabic / Quranic combining marks | 15 | 283 | U+0654 HAMZA ABOVE standalone (96 — e.g. on ى/و, not after ا), U+06D6, U+06DF, U+08F0, U+06D7, U+0657, U+06E2, U+08F2, **U+06DB** (the reported case, 4 items), U+06ED, U+0656, U+06D8, U+06D9, U+065E, U+0655 standalone |
| Arabic presentation forms + ornate parentheses | 50 | 204 | U+FD3E/U+FD3F ﴾﴿, U+FEFB ﻻ, U+FEDF, U+FDFB ﷻ, U+FDF2 ﷲ, U+FE8D…U+FEFC (letters typed or pasted as display shapes — often whole series titles, 7299–7313) |
| Invisible formatting / bidi controls | 8 | 92 | U+202B RLE, U+202C PDF, U+200B ZWSP, U+2060 WJ, U+2067/U+2068/U+2069 isolates, U+202A |
| Other punctuation / symbols | 13 | 70 | U+300A/U+300B 《》, U+2049, U+FF1A, U+FF5C, U+203C, U+3011, U+200A HAIR SPACE, box-drawing |
| Emoji / symbols | 11 | 60 | U+26BD ⚽, U+2764 ❤, U+FE0F/U+FE0E variation selectors, U+231B, U+20E3 keycap |
| Persian (extended Arabic-Indic) digits | 7 | 50 | U+06F0–U+06F9 |
| Other scripts / private use | 3 + 1 | 6 | Hebrew U+05D5/U+05D8/U+05DC, U+06A4 ڤ, U+F079 (private use) |

Arabic harakat (U+064B–U+0652) are **not** a problem: Windows-1256 encodes them.

**Item 211486 in detail.** Title valid UTF-8; the only unconvertible character is U+06DB at position 19 («سَنَةً ۛ يَتِيهُونَ»); the link is ASCII (percent-encoded); the series title converts. 1 of the series' 14 visible items fails, but the whole file is refused.

---

## 7. Operational impact

| Topic | Finding |
|---|---|
| Log lines per request | exactly 1, for GET and HEAD **[C]** |
| Several lines from one export | only if the URL is requested again (retries, crawlers, HEAD + GET) **[C]** |
| Crawlers | `.grx` links are ordinary `<a href>` on every `category-series-{s}-{c}.htm` page (two per page) and on anasheed group pages, without `rel="nofollow"`; the local `robots.txt` disallows nothing; no sitemap lists them **[C]**. 4,020 lines over ≥ 7 days against ≤ 928 failing URLs (local count) suggests repeated automated fetching **[H]**; the production `robots.txt` and access logs decide **[P]** |
| Cost per request *(corrected in §13: production has `idx_ser_id_hidden` — the full scan is local-only)* | full table scan of `nuke_islamic_khotab` (no index starting with `ser_id` locally: `EXPLAIN` type `ALL`, 289,891 rows) — ≈ 180 ms warm / ≈ 450 ms cold locally, paid by failing and succeeding requests alike; above the 200 ms slow-SQL threshold, so a failing hit probably also adds a `slow-sql` warning **[C locally / P]** |
| Log growth | one ≈ 180-byte `ERROR` line per failing hit in `laravel.log` (`LOG_STACK=single`, no rotation in `.env.production.example`) **[C]**; actual size and rotation **[P]** |
| "Earliest 2026-11-20" | with a single, non-rotating log file this more likely marks when the file was created or replaced (e.g. around the 2026-11-19 release) than when failures began; legacy has failed silently for years **[H]** |
| Visitors | clicking «تحميل السلسلة» on an affected series gives an error page instead of a list — about 1.5 % of series locally; under legacy they got an empty file instead **[C]** |
| File compatibility | successful files are byte-identical to legacy **[C]** |

---

## 8. Compatibility requirements

1. Keep the Windows-1256 body for `khotab-series` `.grx` unless the consumer is proven to accept UTF-8 (owner decision #53).
2. Keep the file format: CRLF, `URL:` / `File:` pairs, `C:\Way2Allah\{series}\{title}.{ext}.GetRight`, headers, file name.
3. No silent data loss: never serve an empty or truncated file without a trace (owner decision #53).
4. Preserve Arabic text: letters, word boundaries and meaning; marks may be dropped only where they carry no letter identity (the #54 evidence bar).
5. A list with one bad title should not cost the visitor the other items (today one item fails the whole series).
6. Valid Windows file names (existing clean-up rules; the series title is not cleaned today — pre-existing).
7. Logging: diagnosable (which field, which codepoint) and proportionate — one line per distinct problem, not per crawler hit — without suppressing real failures.
8. URLs must stay valid; a link with non-ASCII characters should be percent-encoded, not transliterated.

---

## 9. Possible solutions (not selected)

| # | Option | Benefits | Risks / costs |
|---|---|---|---|
| A | Extend the codepoint allowlist again (as #54) | Proven, low-risk per codepoint; keeps the strict contract | 106 codepoints in 7 classes; new data keeps adding more (emoji, pasted PDF text); slow to close; still fails the whole file for any unknown character |
| B | Class-based normalization before `iconv()`: NFKC for presentation forms (ﻻ → لا, ﷲ → الله), drop Arabic combining marks Windows-1256 cannot encode (keep harakat U+064B–U+0652), drop bidi / format controls and variation selectors, Persian digits → ASCII, map common punctuation (﴾﴿ → (), 《》 → «») | Covers most of the 213 series at once; letters and words preserved; deterministic, testable | Broader than the #54 evidence bar; needs owner approval per class; NFKC also changes other compatibility characters (needs a corpus diff) |
| C | Per-item fallback: when a normalized title still cannot be encoded, use a safe name for that item only (e.g. `{item id}` or the title without the unconvertible characters plus the id), log it once | No item lost; the rest of the list unaffected; no 500 | Some file names lose readability; must be distinguishable and logged |
| D | `iconv` with `//TRANSLIT` or `//IGNORE` | One-line change | Platform-dependent (glibc vs libiconv); `//IGNORE` is silent loss; `//TRANSLIT` may yield `?` (invalid in Windows paths) — conflicts with requirements 3 and 6 |
| E | Serve UTF-8 (with or without BOM) | No loss at all; matches the anasheed `.grx` | Unverified GetRight support; may produce mojibake paths for existing users; contradicts decision #53 unless tested |
| F | Clean the titles in the database | Fixes the source (presentation forms and bidi controls are data-entry artefacts) | Changes public content; large review; needs editorial approval; does not prevent new cases |
| G | Logging: include the field (series title / item title / link) and codepoints; de-duplicate (e.g. once per series per day) | Diagnosable; bounded log growth | Must not hide new failures — a counter or a daily summary keeps them visible |
| H | Reduce automated traffic: `rel="nofollow"` on the links, `Disallow` for `*.grx` in `robots.txt`, `X-Robots-Tag: noindex` | Fewer wasted scans and log lines | `robots.txt` lives under `public_html` (outside this repository's scope); crawlers may ignore it |
| I | Percent-encode non-ASCII characters in links before writing `URL:` | Fixes the 8 link cases correctly | Must not double-encode already-encoded links |
| J | Index on `nuke_islamic_khotab (ser_id, hidden)` | Removes the full scan for every `.grx` and other per-series queries | Schema change on a large production table; separate approval; first check whether production already has it |

A combination (B + C + G + I, with H as an operational measure) would meet requirements 1–8 without UTF-8 or data changes; choosing is the owner's decision.

---

## 10. Production evidence — read-only commands

Run from `/home/w2acp/laravel-app` unless stated. None of them writes anything.

| # | Command | Establishes |
|---|---|---|
| 1 | `grep -F 'khotab-series .grx export' storage/logs/laravel.log \| cut -c2-11 \| sort \| uniq -c` | lines per day; whether 2026-11-20 is the start of the file or of the problem |
| 2 | `head -c 200 storage/logs/laravel.log; ls -l --time-style=full-iso storage/logs/` | when the log file starts and whether it is rotated |
| 3 | `grep -F 'khotab-series .grx export' storage/logs/laravel.log \| grep -o '"series_id":[0-9]*' \| sort \| uniq -c \| sort -rn \| head -40` | distinct series and how often each is hit (crawler pattern) |
| 4 | `grep -F 'khotab-series .grx export' storage/logs/laravel.log \| grep -c '"item_id":null'` | how many lines have no item (series-title or link causes) |
| 5 | `grep -F 'khotab-series .grx export' storage/logs/laravel.log \| grep -o '"category_id":[0-9a-z]*' \| sort \| uniq -c \| sort -rn \| head` | whole-series vs category variants |
| 6 | `ls ~/access-logs/ ~/logs/ 2>/dev/null` then, for the site's log, `zgrep -h '\.grx' <access log files> \| awk -F'"' '{print $6}' \| sort \| uniq -c \| sort -rn \| head -20` | user agents requesting `.grx` (bots vs browsers) |
| 7 | `zgrep -h '\.grx' <access log files> \| awk '{print $6, $9}' \| sort \| uniq -c \| sort -rn \| head` | GET vs HEAD and status codes |
| 8 | `cat /home/w2acp/public_html/robots.txt` | whether crawlers are allowed to fetch `.grx` |
| 9 | `grep -c 'nuke_islamic_khotab. as .kh. where .kh.\..ser_id. = ? and .kh.\..hidden' storage/logs/slow-sql-*.log` | whether each `.grx` hit also logs a slow query |
| 10 | SQL: `SHOW INDEX FROM nuke_islamic_khotab;` | whether production has a `ser_id` index (the local copy does not) |
| 11 | SQL: `SELECT id, ser_id, hidden, HEX(title) LIKE '%DB9B%' AS has_u06db FROM nuke_islamic_khotab WHERE id = 211486;` | that production's title contains U+06DB (UTF-8 `DB 9B`) like the local copy |
| 12 | SQL: `SELECT COUNT(*) FROM nuke_islamic_khotab WHERE ser_id > 0 AND hidden = 0 AND title <> CONVERT(CONVERT(title USING cp1256) USING utf8mb4);` | rough count of production titles Windows-1256 cannot hold (before normalization — an upper bound; the exact figure needs the normalization, i.e. the next phase) |

---

## 11. Outstanding questions

1. Does the GetRight version visitors use read UTF-8 (with or without BOM) list files correctly? (Decides whether option E is viable; also whether the anasheed `.grx`, which is UTF-8, works today.)
2. Production data: same failing set as local? (commands 11–12)
3. Who requests the failing URLs — visitors or crawlers? (commands 3, 6, 7, 8)
4. Is a partial list (some items renamed or skipped) acceptable, or must a series be all-or-nothing?
5. Are presentation-form and bidi-control titles (e.g. series 7299–7313) worth cleaning in the database as editorial work, independently of the export?
6. Should the `.grx` links be `nofollow` / disallowed for crawlers?
7. Should the per-series full scan be addressed (index) — a schema change requiring its own approval?

---

## 12. Recommended next phase

1. **Production evidence pass (read-only, owner-run):** commands 1–12; record the results here.
2. **Owner decisions:** normalization policy (allowlist vs classes, option A/B), the fallback for what remains (C), logging shape (G), link encoding (I), crawler measures (H) — and whether UTF-8 should be tested with GetRight (E).
3. **Then an implementation phase** limited to `CategoryDownItemsController` (plus its tests), validated against the full catalogue scan used here (target: 0 failing series, byte-identical output for the 242/291-type unaffected series), with no change to the file format or headers.

---

## Appendix — evidence files and method

- Code read: `app/Domain/Content/Http/Controllers/CategoryDownItemsController.php`, `ContentListingService::khotabLinksForSeriesDownload()`, `routes/content.php:242-252, 393-403`, `resources/views/components/content/series-download-panel.blade.php`, `AnasheedGroupController::downloadGetright()`, `tests/Feature/Content/CategoryDownItemsControllerTest.php`, `docs/decision-log.md` #53–#54; Gen 2 `categories/downitems.php`, `functions.php:713-747`, `.htaccess:100, 226-227, 264, 438-450`, `w2a_config.php:2-3`; OLD `modules/Khotab/index.php:741-781`, `.htaccess:346, 482, 553`.
- Scripts (scratchpad, read-only, not in the repository): character test per codepoint with the controller's own normalization (reflection); full catalogue scan; URL-surface count; Gen 2 replica parity; in-process HTTP requests with logging redirected to a scratch file. The only local side effect: the application's own slow-SQL logger appended its normal warnings to the git-ignored `storage/logs/slow-sql-2026-11-26.log` during the reproduction.
- Environment: PHP 8.3 CLI locally (Gen 2 ran PHP 7.2 per its `.htaccess`; `iconv()` failure behaviour — notice + `false` — is the same in both).

---

## 13. Phase 2 — production evidence reconciliation (2026-11-26)

Read-only production checks run by the owner; full detail and the design consequences in `grx-export-solution-design.md` §2–§4.

| Phase 1 statement | Production result | Outcome |
|---|---|---|
| "Earliest 2026-11-20" may be the log's start [H] | first log entry 2026-11-20 04:43:13, first GRX error 04:43:18; `LOG_STACK=single` | **confirmed**: the date is the log file's start, not the incident's |
| Root cause U+06DB in item 211486 [C local] | U+06DB at byte 37, title 62 characters | **confirmed on production** |
| Scale: 213 failing series locally | 208 distinct series in 4,062 lines; all 10 most frequent are in the local failing set | **consistent** |
| `item_id: null` for series-title / link causes | 554 of 4,062 lines; top series 7303/7310/7312/7313 are presentation-form series titles | **consistent** |
| Full table scan per request (no `ser_id` index) [local] | `idx_ser_id_hidden (ser_id, hidden)` exists; `EXPLAIN` → `ref`, ≈ 14 rows; ≈ 280,095 rows, 145 MB index | **rejected for production**; local/production schema discrepancy documented; no index or migration proposed. Only the representative query was validated |
| Crawlers likely contribute [H] | `robots.txt` disallows nothing; ≈ 2,572 `.grx` requests in ≈ 4 h (2,427 × 200, 144 × 500); SemrushBot 176, Bingbot 109, ShapBot 39, CogBot 3; 1,782 IPs for 2,595 requests, max 15 per IP | **partly confirmed**: advertised crawlers present; most traffic browser-like and widely distributed; no single-IP abuse — IP blocking not indicated |
| GetRight consumers | no GetRight user agent among the top agents | **inconclusive** (files can be downloaded by a browser and opened later) |

**New findings from the design analysis (local, pre-existing, legacy-identical)** — see the design report §4.2: CR/LF titles produce structurally corrupt files served with 200 (4 items); TAB in 3,775 titles; Windows-invalid characters in 86 series titles; 2,624 items with duplicate local names; 161 problematic links *(corrected from 170, 2026-11-26: overlap of space and non-ASCII links had been double-counted)* (21 not URLs at all); malformed extensions. The full inventory now counts **134 code points** by field (Phase 1's 106 covered item titles and links only).

**Deferred, unrelated observation:** `/home/w2acp/logs/php.error.log` ≈ 1.2 GB — a separate operational investigation; not examined in this phase.

---

## 14. Where GRX links are exposed — legacy vs Laravel (2026-11-26, read-only)

**Trigger:** the owner found no `.grx` link on the production page `https://way2allah.com/khotab-series-12242.htm`. ADR-GRX-02 remains pending.

### 14.1 Legacy

| Generation | Page that shows the khotab `.grx` links | Evidence | Condition |
|---|---|---|---|
| **Gen 2** (owner's "Legacy", primary visitor reference) | **series-within-category page** `category-series-{ser}-{cat}.htm` → `categories/series.php`; sidebar block «تنزيل مواد السلسلة» with «تحميل مواد التصنيف» (`khotab-series-{ser}-{cat}.grx`) and «تحميل السلسلة بالكامل» (`khotab-series-{ser}.grx`) | `categories/series.php:76-101` (links at `:84`, `:89`) | none — every visitor |
| Gen 2 | series page `khotab-series-{id}.htm` → `khotab/series.php` (`.htaccess:214`) | no `.grx`, GetRight or download markup in the file (165 lines, searched) | — |
| Gen 2 | export endpoints | `.htaccess:226-227` → `categories/downitems.php` | none (public) |
| **OLD** | **series page** `khotab-series-{id}.htm` → `modules/Khotab/index.php` `Series()` (`:420`): block «تحميل سلسلة : …» with `https://way2allah.com/khotab-series-{id}.grx` | `modules/Khotab/index.php:470-472`, template `themes/way2allah/templates/Khotab/series_download.htm:2`; `.htaccess:338`, `:346` | none — only the separate series control panel above it is admin-only (`is_w2a_admin`, `:464`) |
| OLD | same block in other modules (Cat, Locations, Anasheed, w2acd) | `modules/Cat/index.php:210`, `modules/Locations/index.php:302`, … | none |

No legacy generation restricts the khotab `.grx` link or endpoint to logged-in users, moderators or administrators.

### 14.2 Laravel (current)

| Item | Evidence | Condition |
|---|---|---|
| Export routes `khotab-series-{series}-{category}.grx`, `khotab-series-{series}.grx` | `routes/content.php:247-252` | middleware: **`web` only** (`php artisan route:list --path=grx -v`) — no auth, permission or throttle; **public** |
| Links rendered | `resources/views/categories/series.blade.php:86-97` (sidebar «تنزيل مواد السلسلة») → `resources/views/components/content/series-download-panel.blade.php:7` (category variant) and `:16` (whole series) | unconditional inside the page (outside every `@if`, which close at `:83`) |
| Page that renders them | `/category-series-{series}-{category}.htm` → `CategorySeriesController::show()` (`routes/content.php:238`) | series visible (or admin viewer) and category exists — `CategorySeriesController.php:63`, `:69` |
| How visitors reach that page | category pages `/category-{id}.htm` list series cards → `resources/views/categories/show.blade.php:123` → `components/content/category-series-grid.blade.php:6`; legacy `/vars-category-series-*.htm` redirects there (`routes/content.php:295`) | public |
| Series page `khotab-series-{id}.htm` | `routes/content.php:171` → `KhotabSeriesController.php:84` → `khotab.series` view | **no `.grx` link** (follows Gen 2) |
| Material, sheikh pages; AdminCP | no `.grx` link in any view (searched `resources/views`) | — |
| Anasheed (separate export) | `/var-series-{group}.grx`, `routes/content.php:401`; button at `resources/views/anasheed/group.blade.php:86` | only for sub-groups (`@if ((int) $groupModel->parent_id > 0)`, `:70`) |
| Export endpoint vs series visibility | `CategoryDownItemsController.php:143` `Series::findOrFail()` does **not** check `series.hidden` (the page does) | a hidden series' visible items can be exported by direct URL — pre-existing, legacy-identical, noted only |

### 14.3 Local verification (anonymous requests through the real HTTP kernel)

| URL | Status | `.grx` links in the HTML |
|---|---|---|
| `/khotab-series-12242.htm` | 200 | **0** |
| `/category-series-12242-38.htm` | 200 | **2**: `/khotab-series-12242-38.grx`, `/khotab-series-12242.grx` |
| `/category-series-12242-296.htm` | 200 | 2 |
| `/khotab-item-211486.htm` | 200 | 0 |
| `/khotab-video-4.htm` (sheikh page) | 200 | 0 |
| `/category-38.htm` | 200 | 0 — but links to `/category-series-12242-38.htm` |

Screenshots (local, 1366 px; scratchpad): `khotab-series-12242.png` (no download panel) and `category-series-12242-38.png` (panel «تنزيل مواد السلسلة» with both download actions and the GetRight note).

**Exact URLs for series 12242** (from `routes/content.php:247-252`; series 12242 is in categories 38, 40, 60, 127, 296, 323):
- whole-series export: `https://way2allah.com/khotab-series-12242.grx`
- per-category export: `https://way2allah.com/khotab-series-12242-{38|40|60|127|296|323}.grx`
- public pages that show both links: `https://way2allah.com/category-series-12242-{38|40|60|127|296|323}.htm`

### 14.4 Answers

1. **Legacy:** Gen 2 — only on the series-within-category page (`categories/series.php:84,89`); OLD — on the series page itself (`modules/Khotab/index.php:470-472`).
2. **Laravel:** only on `/category-series-{s}-{c}.htm` (`categories/series.blade.php:95`).
3. **Audience:** public visitors (no authentication anywhere, in all three generations).
4. **Conditions:** export routes — `web` middleware only; panel — unconditional on the category-series page, which requires a visible series (or admin) and an existing category.
5. **Placement:** category-series pages only; not on series, material, sheikh pages or AdminCP.
6. **Series 12242 page:** **expected behaviour** under Gen 2 parity (the primary reference) — Gen 2's series page never had the link. It differs from OLD, whose series page did; restoring it would be an OLD-only behaviour, which needs an owner decision (not a defect).
7. **Direct URL:** `https://way2allah.com/khotab-series-12242.grx`.
8. **Pages with links:** `https://way2allah.com/category-series-12242-38.htm` (and the five other category variants); screenshots above.
9. **Traffic:** yes — two sources are plausible: (a) the **current** UI, ≈ 72,961 crawlable category-series pages each linking two `.grx` URLs; (b) **historic** URLs with identical paths in Gen 2 and OLD (`khotab-series-{id}.grx` existed in both). Production supports (a): 2,425 of 4,062 error lines (60 %) are category variants, which only category-series pages ever linked. Referrers can decide it — see 14.5.
10. **Status of the feature:** **actively exposed** to every visitor through the category-series pages (and reachable directly); not merely preserved for URL compatibility — although the URLs are also legacy-compatible.

### 14.4a Owner's manual production verification (2026-11-26)

| Page | GRX URL (linked from the page) | Result |
|---|---|---|
| `https://way2allah.com/category-series-12242-38.htm` | `https://way2allah.com/khotab-series-12242-38.grx` | **HTTP 500 Server Error** |

Confirms on production that the visible public link leads to the failure (item 211486, U+06DB).

### 14.5 Optional production check (read-only, same constraints as before)

Splits `.grx` requests in the current access logs by referrer — a referrer of `/category-series-…` means the link was followed from the current UI; empty means a direct, bookmarked or crawler request.

```bash
for f in $(find /usr/local/apache/domlogs/ -maxdepth 2 -type f -iname '*way2allah*' ! -name '*.gz' ! -name '*bytes_log*' ! -name '*.offset*'); do
  LC_ALL=C nice -n 19 ionice -c3 grep -F '/khotab-series-' "$f" | LC_ALL=C grep -F '.grx' \
  | LC_ALL=C awk -F'"' '{ ref=$4; if (ref=="-" || ref=="") k="(no referrer)"; else if (ref ~ /\/category-series-/) k="category-series page";
      else if (ref ~ /way2allah\.com/) k="other way2allah page"; else k="external site"; c[k]++ }
    END { for (k in c) print c[k], k }'
done
```

---

## 15. Decisions and Phase B status (2026-11-26)

- **Phase A — Character Normalization: APPROVED at design level** (all ADR-GRX-02 groups A–L, with the owner's conditions; empty-name fallback and collision resolution deferred to the structural-integrity review). Implementation and verification pending. Record: `grx-adr-02-character-normalization-review.md`.
- **Phase B — URL handling (Group M): under review** — `grx-export-solution-design.md` §15. Key evidence: only **8** links cause export failures (5 valid archive.org URLs with Arabic-Indic digits — their UTF-8 percent-encoded form returns the listed file with the listed size; 3 free-text values); 17 non-ASCII links already export as Windows-1256 bytes, 3 of which point to existing files that the current bytes cannot reach (404) while the UTF-8 form works; leading spaces make 124 links invalid and trimming restores them (4/4 verified); 0 signature-like URLs; 22,425 already-encoded links must not be re-encoded.
- **Correction:** the earlier "170 problematic links" is **161** (spaces and non-ASCII had been double-counted).

## 16. Phase B approval and Phase C status (2026-11-26)

- **ADR-GRX-03 (URL handling) APPROVED** with conditions (design report §15 decision record): P1 + P2 + P3 for valid URLs; P4 deferred; P5 unchanged; no double encoding; signed-URL protection defined and to be tested before implementation (§15.11); schemes, hosts, fragments, reserved characters and destinations never modified; the three unencodable free-text values moved to Phase C.
- **Phase A final confirmations** (Group D spacing, G2 contexts, Group I) recorded.
- **Data quality report:** `grx-download-link-data-quality.md` — 144 invalid links (62 archive.org paths without host, 61 of them verified recoverable; 21 bare values; 34 free text; 23 empty; 3 malformed hosts; 1 doubled scheme). The 83 relative paths are served by **no** current or legacy download mechanism (Laravel treats non-`http(s)` links as local files → 404; Gen 2 `fopen()`s them locally; none exists locally).
- **Phase C (ADR-GRX-04) under review** — design report §16. Key evidence: no field contains NUL / other control characters or line-start `URL:`/`File:` text; CR/LF occur only in 4 material titles (structurally corrupt files today); 3,775 TAB titles; 11 empty titles; 50 + 37 series titles with Windows-invalid characters or separators in the folder; 0 reserved names, 0 traversal; existing collisions 2,279 items in 425 series; the approved Phase A/B rules introduce **0** collisions, empty or reserved names; TAB → space would introduce 34 collision items in 17 series.

## 17. Resolution (2026-11-28)

Implemented locally under the owner's comprehensive authorization — details, evidence and the deployment procedure in `grx-export-solution-design.md` §17. Root cause (§1–§6) addressed without changing the Windows-1256 contract: across all 14,115 visible series and 72,516 category exports, failing exports **213 + 715 → 0**; 12,103 + 66,393 previously working exports byte-identical; every other difference attributed to an approved rule; the production incident URL `/khotab-series-12242-38.grx` returns a valid 14-record Windows-1256 file locally. The `iconv to windows-1256 failed after normalization` error is replaced by de-duplicated `data-quality diagnostics` warnings that carry ids and code points only. Not deployed.

### 17.1 Final review (2026-11-28)

Final code review (design report §18): two GRX-only hardenings — folder names lose trailing dots / spaces (Windows treats them differently when creating and when writing into a folder) and a final uniqueness pass after every transformation. Final verification: failing exports 213 + 715 → 0; 10,385 + 57,260 previously working exports byte-identical; 3,517 + 14,541 intentionally changed, every difference attributed to an approved rule; 0 structural errors; 1,534 / 1,534 HTTP checks pass. The deployment-installer test failure is reproduced on the pre-GRX baseline (unrelated). GetRight itself remains untested. Status: technically ready for the owner's combined release; not deployed.

### 17.2 Final technical improvements (2026-11-28)

RFC 6266 / RFC 8187 `Content-Disposition` (Arabic `filename*`, ASCII fallback, via Symfony `HeaderUtils`) and `%20` for internal spaces of valid, unsigned URLs (P4) — design report §19. Against the latest reviewed implementation only 3 + 4 exports changed (the three P4 materials); 0 failures, 0 structural errors; Chrome saves Arabic, ASCII, long and previously malformed-title downloads under the expected names. Status unchanged: technically ready for the combined release; not deployed.

### 17.3 Retired archive.org storage nodes and closure of the 144 links (2026-11-28)

- **144 invalid stored links:** the legacy parity review (`grx-download-link-data-quality.md` §5) found no migration regression. The owner **closed** them as an existing data-quality issue outside the current release scope. Stored values are unchanged.
- **Storage-node rule (ADR-GRX-03 addendum, approved 2026-11-28):** the GRX now writes the 3,362 valid links on retired `ia{n}.us.archive.org/{n}/items/…` nodes as `https://archive.org/download/{item}/{file}`, in memory only. This matches OLD's GRX and Laravel's individual download. Every other link is byte-identical.
- **Evidence:**
  - A 40-link external sample: 16 of the original links worked and 24 failed, while 40 of 40 rewritten links worked. The 16 that worked both ways served the same file. Not every one of the 3,362 was tested.
  - Corpus check: exactly the 3,362 eligible records changed, in 783 + 1,576 exports, with 0 unexpected differences.
- **Details:** design report §20. GetRight itself remains untested. Not deployed.
