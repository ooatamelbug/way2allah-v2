# ADR-GRX-02 — Character normalization review (GRX export only)

**Date:** 2026-11-26 · **Baseline:** `main` at `8fc84f8` · **Status:** **Phase A (Character Normalization) APPROVED at design level** (2026-11-26) — all groups A–L decided; implementation and verification pending. Group M (URLs) is reviewed separately as Phase B. Documentation and analysis only; no implementation.
**Scope:** decision D2 of `grx-export-solution-design.md` — how each character Windows-1256 cannot hold is represented in the `khotab-series` `.grx` export. ADR-GRX-01 (approved) does not approve anything in this document.

## Decision record (ADR-GRX-02)

| Item | Decision | Date |
|---|---|---|
| **02-F** — Group F: targeted removal of the identified unsupported Quranic pause and recitation marks (U+06D6, U+06D7, U+06D8, U+06D9, U+06DB, U+06DF, U+06E2, U+06ED, U+06E9) | **APPROVED by the owner** | 2026-11-26 |
| **02-G1** — Group G: unsupported open tanwīn mapped to the equivalent standard tanwīn where linguistic equivalence is confirmed (U+08F0 → U+064B, U+08F2 → U+064D; equivalence check in §8) | **APPROVED by the owner** | 2026-11-26 |
| 02-G2 — other vowel variants (U+0656, U+0657, U+065E) | pending | — |
| **02-B** — Group B: option (c) standard spelling for the eight reviewed residual hamza cases, implemented as explicit context-aware Unicode sequence mappings (not material IDs); unknown future residual hamza → visible fallback + structured log; existing successful normalization preserved; U+08F1 unchanged (§9) | **APPROVED by the owner** | 2026-11-26 |
| **02-A, 02-C, 02-E, 02-H, 02-J** — as reviewed in §10 | **APPROVED by the owner** | 2026-11-26 |
| **02-D** — ﷲ / ﷻ expansion with **context-aware spacing** that prevents word merging without introducing unnecessary spaces | **APPROVED by the owner** | 2026-11-26 |
| **02-G2** — U+0657 / U+065E / U+0656 **for the reviewed linguistic contexts only** (§10); unknown contexts → visible fallback + structured log, no speculative vowel conversion | **APPROVED by the owner** | 2026-11-26 |
| **02-I** — invisible formatting removal, **distinguishing formatting controls from whitespace characters**; word boundaries preserved; no unconditional removal of hair spaces in unknown contexts | **APPROVED by the owner** (specification details in §11) | 2026-11-26 |
| **02-K** — emoji removal | **APPROVED by the owner**; existing empty titles and file-name fallback policies **deferred to the structural-integrity review** | 2026-11-26 |
| **02-L** — readable title kept; unsupported characters → visible `_`; structured diagnostics | **APPROVED by the owner**; collision resolution **deferred** | 2026-11-26 |
| **Phase A — Character Normalization** | **APPROVED at design level**; implementation and verification **pending** | 2026-11-26 |
| Phase A final confirmations — Group D spacing rule, Group G2 context-specific conversions, Group I whitespace / formatting-control handling (§11) | **CONFIRMED by the owner** | 2026-11-26 |
| 02-M (URL handling) | pending — separate technical decision | — |

**Scope of the approvals (owner):** they apply **exclusively to the generated Khotab GRX file-name and folder representation**. Database content, website display, individual downloads, media content, search, AdminCP and Anasheed must remain unchanged. No implementation is approved.

### Owner's manual production verification (2026-11-26)

| Page | GRX URL | Result |
|---|---|---|
| `https://way2allah.com/category-series-12242-38.htm` | `https://way2allah.com/khotab-series-12242-38.grx` | **HTTP 500 Server Error** |

This confirms on production, from the public UI link, the failure reproduced locally (investigation report §4, §14): item 211486's U+06DB — a Group F character, now approved for removal in the GRX representation.

## 1. How to read this review

- **Inventory:** all 134 code points found after the current (#53/#54) normalization in visible series of the local `olddb` copy (Appendix A of the design report), grouped by the *kind* of transformation proposed.
- **Representative original title:** the shortest real title (or series title, or link) containing the character.
- **Expected title:** computed by the scratch prototype on the complete title: existing #53/#54 step unchanged → only if the title still cannot be encoded: canonical composition → presentation-form mapping → the group tables below → visible fallback. Other characters in the same title may therefore change too (e.g. ٱ → ا and ی → ي by the approved #54; the existing step also removes ٰ). The unchanged legacy file-name clean-up (`\ /` → `-`, `* ? < > | "` → space, `:` → `_`) is applied after this and is not shown.
- Invisible characters are written `⟦U+XXXX⟧`; combining marks are shown on a dotted circle (◌).
- **Prototype assumptions still pending decisions:** escalation only for titles that fail today (D3); a removal merges only the two spaces it leaves between words (refined during this review — the earlier prototype collapsed every double space in the title, which would have changed spacing unrelated to the removed character).
- **Dataset check after the refinement (all 14,115 visible series):** 0 failing exports (213 today); 12,436 byte-identical; 539/539 escalated titles keep their exact Arabic letter sequence (allowing only the documented substitutions); 0 structural errors.

## 2. Lossless vs lossy

| Kind | Groups | Text meaning | Original code points recoverable |
|---|---|---|---|
| **Lossless — canonical equivalence** | A | identical | yes (NFD) |
| **Lossless in text — compatibility equivalence** | C, D | identical words/letters; display shape or ligature form only | no |
| **Value-preserving** | E; G (U+08F0 / U+08F2, approved) | same number; same tanwīn vowel | no (digit style; open tanwīn form) |
| **Reversible encoding (URL field)** | M | same address | yes (percent-decoding) |
| **Lossy substitution** | B, H, J | close equivalent; information about seat / letter / style lost | no |
| **Lossy removal** | F (approved); G (U+0656 / U+0657 / U+065E, pending); I; K | annotation, vowel mark, invisible formatting or decoration lost | no |
| **Visible fallback** | L | unknown character replaced by `_` and logged | no — but visible |

Database content is never changed. Every transformation applies only to the bytes written into the downloaded `.grx` file.

## 3. Summary by group

| Group | Code points | Occurrences | Item hits |
|---|---|---|---|
| A. Lossless — canonical composition (NFC) of hamza marks | 2 | 103 | 97 |
| C. Compatibility-equivalent — Arabic presentation forms (letters) | 67 | 214 | 143 |
| D. Compatibility expansion — religious ligatures | 2 | 7 | 7 |
| E. Value-preserving substitution — Persian (extended Arabic-Indic) digits | 7 | 50 | 46 |
| B. Lossy substitution — residual hamza mark → ء (U+0621) | — (see A: U+0654) | 8 items | 8 |
| F. Lossy removal — Quranic annotation and pause marks | 9 | 150 | 143 |
| G. Lossy removal or mapping — vowel-mark variants | 5 | 38 | 33 |
| H. Lossy substitution — Arabic letter outside Windows-1256 | 1 | 2 | 1 |
| I. Lossy removal — invisible and directional formatting | 12 | 117 | 108 |
| J. Lossy substitution — decorative punctuation | 12 | 154 | 145 |
| K. Lossy removal — emoji and pictographs | 5 | 33 | 33 |
| L. Visible fallback — other scripts and private use | 4 | 5 | 4 |
| M. URL field — percent-encoding (not text normalization) | 8 | 23 | 18 |

## 4. Isolation — can each transformation be restricted to the GRX export?

**Yes, for every group, without touching any shared service.** Evidence and constraints:

- **Where the current logic lives:** `normalizeForWindows1256Export()` is a *private* method of `CategoryDownItemsController`; it has no caller outside that controller (verified by search). The proposed rules would live in a new GRX-only class (design §7) called only from `CategoryDownItemsController::show()`.
- **Shared code not used or changed:** `App\Domain\Admin\Support\ArabicSearchText` (AdminCP / author search folding) is a separate class with different rules and must not be reused or modified. The anasheed `.grx` (`AnasheedGroupController::downloadGetright`) performs no conversion and is not touched. No global helper, middleware, model accessor, Blade directive or configuration is involved.
- **Data:** the export only reads `nuke_islamic_series` / `nuke_islamic_khotab` (and the category index); nothing is written. Titles on public pages, search results, AdminCP and individual downloads (`khotab-download-*`, item pages) read the database directly and are unaffected.
- **Unicode tables:** locally `Normalizer` comes from `symfony/polyfill-intl-normalizer` (the `intl` extension is not loaded); production may load `ext-intl` with a different Unicode version. To keep the export deterministic and isolated, the implementation should use **explicit constant tables** for groups A, C and D (the 89 composition cases need only the four seat pairs listed in group A; groups C and D are fixed per-code-point maps), not a runtime `Normalizer` call.
- **Activation:** the new rules run only for a string the existing step cannot already encode (D3, pending) — every title that exports today keeps its exact bytes.

## 5. Inventory by group

### A. Lossless — canonical composition (NFC) of hamza marks

The hamza mark is stored as a separate combining character after its seat letter. Canonical composition produces the precomposed letter Windows-1256 already has. This is Unicode canonical equivalence: the text is the same text. Measured: 398 of 406 items with U+0654 are fully resolved this way; the 8 that are not are in group B.

| Code point | Char | Name | Cat. | Occurrences (field) | Items | Exact transformation | Semantic / religious impact | Reversibility |
|---|---|---|---|---|---|---|---|---|
| U+0654 | ◌ٔ | Arabic Hamza Above | Mn | 101 (item_title:96,series_title:5) | 95 | canonical composition with the seat: ي+ٔ → ئ (U+0626), و+ٔ → ؤ (U+0624), ا+ٔ → أ (U+0623), ا+ٕ → إ (U+0625); intervening harakat are kept | none — canonically equivalent text | Lossless; reversible (NFD restores the separate mark) |
| U+0655 | ◌ٕ | Arabic Hamza Below | Mn | 2 (item_title:2) | 2 | canonical composition with the seat: ي+ٔ → ئ (U+0626), و+ٔ → ؤ (U+0624), ا+ٔ → أ (U+0623), ا+ٕ → إ (U+0625); intervening harakat are kept | none — canonically equivalent text | Lossless; reversible (NFD restores the separate mark) |

| Code point | Reference | Original title (shortest real example) | Expected title after normalization |
|---|---|---|---|
| U+0654 | item 231611 | قلوب مطمئنة -5 | قلوب مطمئنة -5 |
| U+0655 | item 298512 | رفقة - وَإِبْرَاهِيمَ الَّذِي وَفَّىٰ - الطريق إالي عرفات | رفقة - وَإِبْرَاهِيمَ الَّذِي وَفَّى - الطريق إالي عرفات |

Approval: **pending**. GRX-only: **yes** (see §4).

### C. Compatibility-equivalent — Arabic presentation forms (letters)

Positional display shapes (isolated / initial / medial / final) and the lām-alif ligatures, typically pasted from PDFs. Each maps to the ordinary letter(s) it displays; the rendered text is identical because shaping is applied by the font. Applied per character, only when the result is plain Arabic letters.

| Code point | Char | Name | Cat. | Occurrences (field) | Items | Exact transformation | Semantic / religious impact | Reversibility |
|---|---|---|---|---|---|---|---|---|
| U+FE80 | ﺀ | Arabic Letter Hamza Isolated Form | Lo | 2 (series_title:2) | 1 | → ء (U+0621) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE81 | ﺁ | Arabic Letter Alef With Madda Above Isolated Form | Lo | 1 (series_title:1) | 1 | → آ (U+0622) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE83 | ﺃ | Arabic Letter Alef With Hamza Above Isolated Form | Lo | 3 (item_title:1,series_title:2) | 2 | → أ (U+0623) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE86 | ﺆ | Arabic Letter Waw With Hamza Above Final Form | Lo | 1 (item_title:1) | 1 | → ؤ (U+0624) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE87 | ﺇ | Arabic Letter Alef With Hamza Below Isolated Form | Lo | 2 (item_title:1,series_title:1) | 2 | → إ (U+0625) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE8B | ﺋ | Arabic Letter Yeh With Hamza Above Initial Form | Lo | 1 (item_title:1) | 1 | → ئ (U+0626) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE8D | ﺍ | Arabic Letter Alef Isolated Form | Lo | 16 (item_title:5,series_title:11) | 6 | → ا (U+0627) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE8E | ﺎ | Arabic Letter Alef Final Form | Lo | 11 (item_title:6,series_title:5) | 7 | → ا (U+0627) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE8F | ﺏ | Arabic Letter Beh Isolated Form | Lo | 2 (item_title:2) | 2 | → ب (U+0628) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE91 | ﺑ | Arabic Letter Beh Initial Form | Lo | 5 (item_title:4,series_title:1) | 4 | → ب (U+0628) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE92 | ﺒ | Arabic Letter Beh Medial Form | Lo | 3 (item_title:2,series_title:1) | 2 | → ب (U+0628) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE93 | ﺓ | Arabic Letter Teh Marbuta Isolated Form | Lo | 2 (series_title:2) | 1 | → ة (U+0629) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE94 | ﺔ | Arabic Letter Teh Marbuta Final Form | Lo | 2 (item_title:1,series_title:1) | 2 | → ة (U+0629) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE96 | ﺖ | Arabic Letter Teh Final Form | Lo | 1 (item_title:1) | 1 | → ت (U+062A) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE97 | ﺗ | Arabic Letter Teh Initial Form | Lo | 1 (series_title:1) | 1 | → ت (U+062A) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE98 | ﺘ | Arabic Letter Teh Medial Form | Lo | 2 (item_title:1,series_title:1) | 2 | → ت (U+062A) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE9E | ﺞ | Arabic Letter Jeem Final Form | Lo | 1 (series_title:1) | 1 | → ج (U+062C) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FE9F | ﺟ | Arabic Letter Jeem Initial Form | Lo | 1 (item_title:1) | 1 | → ج (U+062C) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEA0 | ﺠ | Arabic Letter Jeem Medial Form | Lo | 1 (item_title:1) | 1 | → ج (U+062C) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEA3 | ﺣ | Arabic Letter Hah Initial Form | Lo | 3 (series_title:3) | 1 | → ح (U+062D) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEA4 | ﺤ | Arabic Letter Hah Medial Form | Lo | 2 (series_title:2) | 1 | → ح (U+062D) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEA7 | ﺧ | Arabic Letter Khah Initial Form | Lo | 4 (series_title:4) | 1 | → خ (U+062E) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEA9 | ﺩ | Arabic Letter Dal Isolated Form | Lo | 1 (series_title:1) | 1 | → د (U+062F) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEAA | ﺪ | Arabic Letter Dal Final Form | Lo | 4 (series_title:4) | 1 | → د (U+062F) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEAB | ﺫ | Arabic Letter Thal Isolated Form | Lo | 1 (item_title:1) | 1 | → ذ (U+0630) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEAD | ﺭ | Arabic Letter Reh Isolated Form | Lo | 4 (item_title:3,series_title:1) | 4 | → ر (U+0631) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEAE | ﺮ | Arabic Letter Reh Final Form | Lo | 7 (item_title:3,series_title:4) | 3 | → ر (U+0631) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEB0 | ﺰ | Arabic Letter Zain Final Form | Lo | 1 (item_title:1) | 1 | → ز (U+0632) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEB1 | ﺱ | Arabic Letter Seen Isolated Form | Lo | 3 (item_title:2,series_title:1) | 3 | → س (U+0633) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEB3 | ﺳ | Arabic Letter Seen Initial Form | Lo | 4 (item_title:1,series_title:3) | 2 | → س (U+0633) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEB4 | ﺴ | Arabic Letter Seen Medial Form | Lo | 2 (series_title:2) | 1 | → س (U+0633) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEBA | ﺺ | Arabic Letter Sad Final Form | Lo | 1 (series_title:1) | 1 | → ص (U+0635) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEBC | ﺼ | Arabic Letter Sad Medial Form | Lo | 3 (item_title:1,series_title:2) | 2 | → ص (U+0635) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEBD | ﺽ | Arabic Letter Dad Isolated Form | Lo | 1 (item_title:1) | 1 | → ض (U+0636) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEC0 | ﻀ | Arabic Letter Dad Medial Form | Lo | 1 (item_title:1) | 1 | → ض (U+0636) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FECB | ﻋ | Arabic Letter Ain Initial Form | Lo | 4 (series_title:4) | 1 | → ع (U+0639) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FECC | ﻌ | Arabic Letter Ain Medial Form | Lo | 2 (item_title:2) | 1 | → ع (U+0639) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FED3 | ﻓ | Arabic Letter Feh Initial Form | Lo | 4 (item_title:3,series_title:1) | 3 | → ف (U+0641) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FED4 | ﻔ | Arabic Letter Feh Medial Form | Lo | 2 (item_title:2) | 2 | → ف (U+0641) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FED5 | ﻕ | Arabic Letter Qaf Isolated Form | Lo | 1 (series_title:1) | 1 | → ق (U+0642) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FED8 | ﻘ | Arabic Letter Qaf Medial Form | Lo | 2 (series_title:2) | 1 | → ق (U+0642) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEDB | ﻛ | Arabic Letter Kaf Initial Form | Lo | 1 (item_title:1) | 1 | → ك (U+0643) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEDD | ﻝ | Arabic Letter Lam Isolated Form | Lo | 1 (item_title:1) | 1 | → ل (U+0644) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEDE | ﻞ | Arabic Letter Lam Final Form | Lo | 2 (item_title:2) | 2 | → ل (U+0644) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEDF | ﻟ | Arabic Letter Lam Initial Form | Lo | 13 (item_title:9,series_title:4) | 6 | → ل (U+0644) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEE0 | ﻠ | Arabic Letter Lam Medial Form | Lo | 2 (item_title:1,series_title:1) | 2 | → ل (U+0644) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEE2 | ﻢ | Arabic Letter Meem Final Form | Lo | 1 (item_title:1) | 1 | → م (U+0645) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEE3 | ﻣ | Arabic Letter Meem Initial Form | Lo | 3 (series_title:3) | 1 | → م (U+0645) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEE4 | ﻤ | Arabic Letter Meem Medial Form | Lo | 5 (item_title:2,series_title:3) | 3 | → م (U+0645) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEE5 | ﻥ | Arabic Letter Noon Isolated Form | Lo | 1 (series_title:1) | 1 | → ن (U+0646) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEE6 | ﻦ | Arabic Letter Noon Final Form | Lo | 1 (series_title:1) | 1 | → ن (U+0646) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEE7 | ﻧ | Arabic Letter Noon Initial Form | Lo | 3 (item_title:1,series_title:2) | 2 | → ن (U+0646) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEE8 | ﻨ | Arabic Letter Noon Medial Form | Lo | 5 (item_title:2,series_title:3) | 3 | → ن (U+0646) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEE9 | ﻩ | Arabic Letter Heh Isolated Form | Lo | 1 (item_title:1) | 1 | → ه (U+0647) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEEA | ﻪ | Arabic Letter Heh Final Form | Lo | 1 (item_title:1) | 1 | → ه (U+0647) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEEB | ﻫ | Arabic Letter Heh Initial Form | Lo | 1 (item_title:1) | 1 | → ه (U+0647) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEEC | ﻬ | Arabic Letter Heh Medial Form | Lo | 1 (series_title:1) | 1 | → ه (U+0647) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEED | ﻭ | Arabic Letter Waw Isolated Form | Lo | 3 (item_title:3) | 1 | → و (U+0648) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEEE | ﻮ | Arabic Letter Waw Final Form | Lo | 4 (item_title:1,series_title:3) | 2 | → و (U+0648) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEF0 | ﻰ | Arabic Letter Alef Maksura Final Form | Lo | 2 (series_title:2) | 1 | → ى (U+0649) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEF2 | ﻲ | Arabic Letter Yeh Final Form | Lo | 3 (item_title:1,series_title:2) | 2 | → ي (U+064A) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEF4 | ﻴ | Arabic Letter Yeh Medial Form | Lo | 6 (item_title:4,series_title:2) | 4 | → ي (U+064A) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEF5 | ﻵ | Arabic Ligature Lam With Alef With Madda Above Isolated Form | Lo | 1 (series_title:1) | 1 | → لآ (U+0644 U+0622) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEF7 | ﻷ | Arabic Ligature Lam With Alef With Hamza Above Isolated Form | Lo | 5 (item_title:4,series_title:1) | 5 | → لأ (U+0644 U+0623) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEF9 | ﻹ | Arabic Ligature Lam With Alef With Hamza Below Isolated Form | Lo | 6 (item_title:4,series_title:2) | 5 | → لإ (U+0644 U+0625) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEFB | ﻻ | Arabic Ligature Lam With Alef Isolated Form | Lo | 24 (item_title:23,series_title:1) | 19 | → لا (U+0644 U+0627) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |
| U+FEFC | ﻼ | Arabic Ligature Lam With Alef Final Form | Lo | 3 (item_title:1,series_title:2) | 2 | → لا (U+0644 U+0627) | none — same letters; only the stored shape code changes | Lossless in text; the original shape code point is not recoverable |

| Code point | Reference | Original title (shortest real example) | Expected title after normalization |
|---|---|---|---|
| U+FE80 | series 7305 | ﺳﻮﺍﻋﺪ ﺍﻹﺧﺎﺀ 3 | سواعد الإخاء 3 |
| U+FE81 | series 7313 | ﺣﻴﺎﺗﻰ ﺑﺎﻟﻘﺮﺁﻥ | حياتى بالقرآن |
| U+FE83 | item 172489 | الحلقة السادسه - ملة ﺃﺑﻴﻨﺎ ﺇﺑﺮﺍﻫﻴﻢ .... شرح الأذكار | الحلقة السادسه - ملة أبينا إبراهيم .... شرح الأذكار |
| U+FE86 | item 142575 | ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح الترغيب والترهيب  | ( 20)    الصبر وفضل البلاء والمرض وسؤال العفو والعافية    - صحيح الترغيب والترهيب  |
| U+FE87 | item 172489 | الحلقة السادسه - ملة ﺃﺑﻴﻨﺎ ﺇﺑﺮﺍﻫﻴﻢ .... شرح الأذكار | الحلقة السادسه - ملة أبينا إبراهيم .... شرح الأذكار |
| U+FE8B | item 142576 | ( 21)  كتاب اﻟﺠﻨﺎﺋﺰ « ٢ » - صحيح الترغيب والترهيب | ( 21)  كتاب الجنائز « 2 » - صحيح الترغيب والترهيب |
| U+FE8D | item 238151 | تفسير سورة الأنعام من آية ٦٢ الى ﺍية ٧٠  | تفسير سورة الأنعام من آية 62 الى اية 70  |
| U+FE8E | item 161855 | ﺍﻟدﺭﺱ الخامس: ﺑﺎﺏ الصلاة ( الآذن_ الصلاة) | الدرس الخامس: باب الصلاة ( الآذن_ الصلاة) |
| U+FE8F | item 161855 | ﺍﻟدﺭﺱ الخامس: ﺑﺎﺏ الصلاة ( الآذن_ الصلاة) | الدرس الخامس: باب الصلاة ( الآذن_ الصلاة) |
| U+FE91 | item 161855 | ﺍﻟدﺭﺱ الخامس: ﺑﺎﺏ الصلاة ( الآذن_ الصلاة) | الدرس الخامس: باب الصلاة ( الآذن_ الصلاة) |
| U+FE92 | item 142575 | ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح الترغيب والترهيب  | ( 20)    الصبر وفضل البلاء والمرض وسؤال العفو والعافية    - صحيح الترغيب والترهيب  |
| U+FE93 | series 7311 | ﺃﺳﺮﺍﺭ ﺍﻟﺼﻼﺓ | أسرار الصلاة |
| U+FE94 | item 142575 | ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح الترغيب والترهيب  | ( 20)    الصبر وفضل البلاء والمرض وسؤال العفو والعافية    - صحيح الترغيب والترهيب  |
| U+FE96 | item 172488 | الحلقة الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح الأذكار | الحلقة الخامسه - شيء جميل لا نلتفت له في الاذكار .... شرح الأذكار |
| U+FE97 | series 7313 | ﺣﻴﺎﺗﻰ ﺑﺎﻟﻘﺮﺁﻥ | حياتى بالقرآن |
| U+FE98 | item 172488 | الحلقة الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح الأذكار | الحلقة الخامسه - شيء جميل لا نلتفت له في الاذكار .... شرح الأذكار |
| U+FE9E | series 7310 | ﻣﻨﻬﺞ ﺍﻟﻨﺒﻲ ﻓﻲ ﺩﻋﻮﺓ ﺍﻵﺧﺮ | منهج النبي في دعوة الآخر |
| U+FE9F | item 172488 | الحلقة الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح الأذكار | الحلقة الخامسه - شيء جميل لا نلتفت له في الاذكار .... شرح الأذكار |
| U+FEA0 | item 142576 | ( 21)  كتاب اﻟﺠﻨﺎﺋﺰ « ٢ » - صحيح الترغيب والترهيب | ( 21)  كتاب الجنائز « 2 » - صحيح الترغيب والترهيب |
| U+FEA3 | series 7312 | ﺍﺣﺘﺮﺱ  | احترس  |
| U+FEA4 | series 7309 | ﻋﻠﻤﻨﻰ ﻣﺤﻤﺪ 3 | علمنى محمد 3 |
| U+FEA7 | series 7303 | ﺍﻷﺧﻼﻕ  | الأخلاق  |
| U+FEA9 | series 7310 | ﻣﻨﻬﺞ ﺍﻟﻨﺒﻲ ﻓﻲ ﺩﻋﻮﺓ ﺍﻵﺧﺮ | منهج النبي في دعوة الآخر |
| U+FEAA | series 7309 | ﻋﻠﻤﻨﻰ ﻣﺤﻤﺪ 3 | علمنى محمد 3 |
| U+FEAB | item 172488 | الحلقة الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح الأذكار | الحلقة الخامسه - شيء جميل لا نلتفت له في الاذكار .... شرح الأذكار |
| U+FEAD | item 161855 | ﺍﻟدﺭﺱ الخامس: ﺑﺎﺏ الصلاة ( الآذن_ الصلاة) | الدرس الخامس: باب الصلاة ( الآذن_ الصلاة) |
| U+FEAE | item 172489 | الحلقة السادسه - ملة ﺃﺑﻴﻨﺎ ﺇﺑﺮﺍﻫﻴﻢ .... شرح الأذكار | الحلقة السادسه - ملة أبينا إبراهيم .... شرح الأذكار |
| U+FEB0 | item 142576 | ( 21)  كتاب اﻟﺠﻨﺎﺋﺰ « ٢ » - صحيح الترغيب والترهيب | ( 21)  كتاب الجنائز « 2 » - صحيح الترغيب والترهيب |
| U+FEB1 | item 161855 | ﺍﻟدﺭﺱ الخامس: ﺑﺎﺏ الصلاة ( الآذن_ الصلاة) | الدرس الخامس: باب الصلاة ( الآذن_ الصلاة) |
| U+FEB3 | item 142575 | ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح الترغيب والترهيب  | ( 20)    الصبر وفضل البلاء والمرض وسؤال العفو والعافية    - صحيح الترغيب والترهيب  |
| U+FEB4 | series 7299 | ﺃﺣﺴﻦ ﺍﻟﻘﺼﺺ | أحسن القصص |
| U+FEBA | series 7299 | ﺃﺣﺴﻦ ﺍﻟﻘﺼﺺ | أحسن القصص |
| U+FEBC | item 142575 | ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح الترغيب والترهيب  | ( 20)    الصبر وفضل البلاء والمرض وسؤال العفو والعافية    - صحيح الترغيب والترهيب  |
| U+FEBD | item 142575 | ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح الترغيب والترهيب  | ( 20)    الصبر وفضل البلاء والمرض وسؤال العفو والعافية    - صحيح الترغيب والترهيب  |
| U+FEC0 | item 142575 | ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح الترغيب والترهيب  | ( 20)    الصبر وفضل البلاء والمرض وسؤال العفو والعافية    - صحيح الترغيب والترهيب  |
| U+FECB | series 7309 | ﻋﻠﻤﻨﻰ ﻣﺤﻤﺪ 3 | علمنى محمد 3 |
| U+FECC | item 142575 | ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح الترغيب والترهيب  | ( 20)    الصبر وفضل البلاء والمرض وسؤال العفو والعافية    - صحيح الترغيب والترهيب  |
| U+FED3 | item 172488 | الحلقة الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح الأذكار | الحلقة الخامسه - شيء جميل لا نلتفت له في الاذكار .... شرح الأذكار |
| U+FED4 | item 172488 | الحلقة الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح الأذكار | الحلقة الخامسه - شيء جميل لا نلتفت له في الاذكار .... شرح الأذكار |
| U+FED5 | series 7303 | ﺍﻷﺧﻼﻕ  | الأخلاق  |
| U+FED8 | series 7299 | ﺃﺣﺴﻦ ﺍﻟﻘﺼﺺ | أحسن القصص |
| U+FEDB | item 172488 | الحلقة الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح الأذكار | الحلقة الخامسه - شيء جميل لا نلتفت له في الاذكار .... شرح الأذكار |
| U+FEDD | item 142575 | ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح الترغيب والترهيب  | ( 20)    الصبر وفضل البلاء والمرض وسؤال العفو والعافية    - صحيح الترغيب والترهيب  |
| U+FEDE | item 172488 | الحلقة الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح الأذكار | الحلقة الخامسه - شيء جميل لا نلتفت له في الاذكار .... شرح الأذكار |
| U+FEDF | item 161855 | ﺍﻟدﺭﺱ الخامس: ﺑﺎﺏ الصلاة ( الآذن_ الصلاة) | الدرس الخامس: باب الصلاة ( الآذن_ الصلاة) |
| U+FEE0 | item 172488 | الحلقة الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح الأذكار | الحلقة الخامسه - شيء جميل لا نلتفت له في الاذكار .... شرح الأذكار |
| U+FEE2 | item 172489 | الحلقة السادسه - ملة ﺃﺑﻴﻨﺎ ﺇﺑﺮﺍﻫﻴﻢ .... شرح الأذكار | الحلقة السادسه - ملة أبينا إبراهيم .... شرح الأذكار |
| U+FEE3 | series 7309 | ﻋﻠﻤﻨﻰ ﻣﺤﻤﺪ 3 | علمنى محمد 3 |
| U+FEE4 | item 172488 | الحلقة الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح الأذكار | الحلقة الخامسه - شيء جميل لا نلتفت له في الاذكار .... شرح الأذكار |
| U+FEE5 | series 7313 | ﺣﻴﺎﺗﻰ ﺑﺎﻟﻘﺮﺁﻥ | حياتى بالقرآن |
| U+FEE6 | series 7299 | ﺃﺣﺴﻦ ﺍﻟﻘﺼﺺ | أحسن القصص |
| U+FEE7 | item 172488 | الحلقة الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح الأذكار | الحلقة الخامسه - شيء جميل لا نلتفت له في الاذكار .... شرح الأذكار |
| U+FEE8 | item 142576 | ( 21)  كتاب اﻟﺠﻨﺎﺋﺰ « ٢ » - صحيح الترغيب والترهيب | ( 21)  كتاب الجنائز « 2 » - صحيح الترغيب والترهيب |
| U+FEE9 | item 240396 |  إِنَّ اللَّهَ رَبِّي وَرَبُّكُمْ فَاعْبُدُوﻩُ  الكلمة المقدسة   |  إِنَّ اللَّهَ رَبِّي وَرَبُّكُمْ فَاعْبُدُوهُ  الكلمة المقدسة   |
| U+FEEA | item 172488 | الحلقة الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح الأذكار | الحلقة الخامسه - شيء جميل لا نلتفت له في الاذكار .... شرح الأذكار |
| U+FEEB | item 172489 | الحلقة السادسه - ملة ﺃﺑﻴﻨﺎ ﺇﺑﺮﺍﻫﻴﻢ .... شرح الأذكار | الحلقة السادسه - ملة أبينا إبراهيم .... شرح الأذكار |
| U+FEEC | series 7310 | ﻣﻨﻬﺞ ﺍﻟﻨﺒﻲ ﻓﻲ ﺩﻋﻮﺓ ﺍﻵﺧﺮ | منهج النبي في دعوة الآخر |
| U+FEED | item 142575 | ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح الترغيب والترهيب  | ( 20)    الصبر وفضل البلاء والمرض وسؤال العفو والعافية    - صحيح الترغيب والترهيب  |
| U+FEEE | item 142575 | ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح الترغيب والترهيب  | ( 20)    الصبر وفضل البلاء والمرض وسؤال العفو والعافية    - صحيح الترغيب والترهيب  |
| U+FEF0 | series 7309 | ﻋﻠﻤﻨﻰ ﻣﺤﻤﺪ 3 | علمنى محمد 3 |
| U+FEF2 | item 172488 | الحلقة الخامسه - شيء ﺟﻤﻴﻞ ﻻ ﻧﻠﺘﻔﺖ ﻟﻪ ﻓﻲ ﺍﻻﺫﻛﺎﺭ .... شرح الأذكار | الحلقة الخامسه - شيء جميل لا نلتفت له في الاذكار .... شرح الأذكار |
| U+FEF4 | item 172489 | الحلقة السادسه - ملة ﺃﺑﻴﻨﺎ ﺇﺑﺮﺍﻫﻴﻢ .... شرح الأذكار | الحلقة السادسه - ملة أبينا إبراهيم .... شرح الأذكار |
| U+FEF5 | series 7310 | ﻣﻨﻬﺞ ﺍﻟﻨﺒﻲ ﻓﻲ ﺩﻋﻮﺓ ﺍﻵﺧﺮ | منهج النبي في دعوة الآخر |
| U+FEF7 | item 224631 | المجلس اﻷول - تفسير سورة التغابن | المجلس الأول - تفسير سورة التغابن |
| U+FEF9 | item 236532 | 27 من جوامع الكلم من أخلاق اﻹسلام | 27 من جوامع الكلم من أخلاق الإسلام |
| U+FEFB | item 162542 | (15) النظر لدﻻﻻت حروف المعاني | (15) النظر لدلالات حروف المعاني |
| U+FEFC | item 142575 | ( 20)    اﻟﺼﺒﺮ ﻭﻓﻀﻞ اﻟﺒﻼء ﻭاﻟﻤﺮﺽ وﺳﺆاﻝ اﻟﻌﻔﻮ ﻭاﻟﻌﺎﻓﻴﺔ    - صحيح الترغيب والترهيب  | ( 20)    الصبر وفضل البلاء والمرض وسؤال العفو والعافية    - صحيح الترغيب والترهيب  |

Approval: **pending**. GRX-only: **yes** (see §4).

### D. Compatibility expansion — religious ligatures

Single-glyph ligatures of religious phrases. Expanded to the words they represent, exactly as the already-approved ﷺ → «صلى الله عليه وسلم» (#53).

| Code point | Char | Name | Cat. | Occurrences (field) | Items | Exact transformation | Semantic / religious impact | Reversibility |
|---|---|---|---|---|---|---|---|---|
| U+FDF2 | ﷲ | Arabic Ligature Allah Isolated Form | Lo | 1 (item_title:1) | 1 | → «الله» | the phrase is written out in full; wording identical | Lossless in wording; ligature form not recoverable |
| U+FDFB | ﷻ | Arabic Ligature Jallajalalouhou | Lo | 6 (item_title:6) | 6 | → «جل جلاله» | the phrase is written out in full; wording identical | Lossless in wording; ligature form not recoverable |

| Code point | Reference | Original title (shortest real example) | Expected title after normalization |
|---|---|---|---|
| U+FDF2 | item 287251 | من مسجد رسول ﷲ - صَلُّوا عَلَيْهِ وَسَلِّمُوا تَسْلِيماً | من مسجد رسول الله - صَلُّوا عَلَيْهِ وَسَلِّمُوا تَسْلِيماً |
| U+FDFB | item 189151 | خيوط النور   -11-  اللهﷻ  | خيوط النور   -11-  اللهجل جلاله  |

Approval: **pending**. GRX-only: **yes** (see §4).

### E. Value-preserving substitution — Persian (extended Arabic-Indic) digits

Extends the approved Arabic-Indic digit rule (#53) to the Persian digit forms.

| Code point | Char | Name | Cat. | Occurrences (field) | Items | Exact transformation | Semantic / religious impact | Reversibility |
|---|---|---|---|---|---|---|---|---|
| U+06F0 | ۰ | Extended Arabic-Indic Digit Zero | Nd | 2 (item_title:2) | 2 | → 0 | none for the value; digit script changes | Value-preserving; lossy in digit style |
| U+06F1 | ۱ | Extended Arabic-Indic Digit One | Nd | 19 (item_title:19) | 17 | → 1 | none for the value; digit script changes | Value-preserving; lossy in digit style |
| U+06F2 | ۲ | Extended Arabic-Indic Digit Two | Nd | 14 (item_title:14) | 13 | → 2 | none for the value; digit script changes | Value-preserving; lossy in digit style |
| U+06F3 | ۳ | Extended Arabic-Indic Digit Three | Nd | 7 (item_title:7) | 6 | → 3 | none for the value; digit script changes | Value-preserving; lossy in digit style |
| U+06F7 | ۷ | Extended Arabic-Indic Digit Seven | Nd | 1 (item_title:1) | 1 | → 7 | none for the value; digit script changes | Value-preserving; lossy in digit style |
| U+06F8 | ۸ | Extended Arabic-Indic Digit Eight | Nd | 4 (item_title:4) | 4 | → 8 | none for the value; digit script changes | Value-preserving; lossy in digit style |
| U+06F9 | ۹ | Extended Arabic-Indic Digit Nine | Nd | 3 (item_title:3) | 3 | → 9 | none for the value; digit script changes | Value-preserving; lossy in digit style |

| Code point | Reference | Original title (shortest real example) | Expected title after normalization |
|---|---|---|---|
| U+06F0 | item 266728 | اللهم لك ركعت _ ذو الجلال  ح۲۰ | اللهم لك ركعت _ ذو الجلال  ح20 |
| U+06F1 | item 266793 | هذا عطاؤنا  - ذو الجلال  ح۱٤  | هذا عطاؤنا  - ذو الجلال  ح14  |
| U+06F2 | item 251325 | ۲۳- الجدال بغير علم - مكارم   | 23- الجدال بغير علم - مكارم   |
| U+06F3 | item 251325 | ۲۳- الجدال بغير علم - مكارم   | 23- الجدال بغير علم - مكارم   |
| U+06F7 | item 261384 | عندما تتحدث الدموع - (۱۷) - النبي يقبل الحجر بعد فتح مكة ويبكي  | عندما تتحدث الدموع - (17) - النبي يقبل الحجر بعد فتح مكة ويبكي  |
| U+06F8 | item 266726 | الأعظم _ ذو الجلال   ح۸  | الأعظم _ ذو الجلال   ح8  |
| U+06F9 | item 266731 | ربُّ العِزّة _ ذو الجلال ح۹  | ربُّ العِزّة _ ذو الجلال ح9  |

Approval: **pending**. GRX-only: **yes** (see §4).

### B. Lossy substitution — residual hamza mark → ء (U+0621)

After composition, 8 items still carry a hamza mark on a seat that has no precomposed form (Uthmani spellings on a tatweel, or a typing error). **All eight cases, with every alternative and a spelling assessment, are in §7.**

| Reference | Original title | Expected title | Transformation | Impact | Reversibility |
|---|---|---|---|---|---|
| item 239369 |   واللهُ بما تعٔملونَ بَصِيرٌ  نداء ربي     ح30  |   واللهُ بما تعءملونَ بَصِيرٌ  نداء ربي     ح30  | remaining ◌ٔ → ء (U+0621) | the hamza seat changes; in the typo case the stray mark becomes a visible ء | Lossy (seat information) |
| item 292318 | أَنَّ ٱلنَّاسَ كَانُوا۟ بِـَٔایَـٰتِنَا لَا یُوقِنُونَ  - ختمة يقين 19  | أَنَّ النَّاسَ كَانُوا بِـَءايَـتِنَا لَا يُوقِنُونَ  - ختمة يقين 19  | remaining ◌ٔ → ء (U+0621) | the hamza seat changes; in the typo case the stray mark becomes a visible ء | Lossy (seat information) |

Items affected: 8. Approval: **required** (choose ء or removal). GRX-only: yes.

### F. Lossy removal — Quranic annotation and pause marks

Recitation (tajwīd) and pause (waqf) annotations printed above or below Quranic words. They are not letters. Same class as the marks removed by the approved #54 (U+06DA, U+06E1, U+06E4–U+06E6). Removal never touches a base letter; when a pause sign stands alone between two words, the two surrounding spaces become one.

| Code point | Char | Name | Cat. | Occurrences (field) | Items | Exact transformation | Semantic / religious impact | Reversibility |
|---|---|---|---|---|---|---|---|---|
| U+06D6 | ◌ۖ | Arabic Small High Ligature Sad With Lam With Alef Maksura | Mn | 72 (item_title:72) | 70 | deleted | pause sign «صلى» — continuing is preferred (al-waṣl awlā) — this guidance is lost in the downloaded file name only | Lossy (annotation removed) |
| U+06D7 | ◌ۗ | Arabic Small High Ligature Qaf With Lam With Alef Maksura | Mn | 16 (item_title:15,series_title:1) | 15 | deleted | pause sign «قلى» — stopping is preferred (al-waqf awlā) — this guidance is lost in the downloaded file name only | Lossy (annotation removed) |
| U+06D8 | ◌ۘ | Arabic Small High Meem Initial Form | Mn | 3 (item_title:3) | 3 | deleted | pause sign «م» — compulsory stop (waqf lāzim) — this guidance is lost in the downloaded file name only | Lossy (annotation removed) |
| U+06D9 | ◌ۙ | Arabic Small High Lam Alef | Mn | 2 (item_title:2) | 2 | deleted | pause sign «لا» — do not stop — this guidance is lost in the downloaded file name only | Lossy (annotation removed) |
| U+06DB | ◌ۛ | Arabic Small High Three Dots | Mn | 5 (item_title:5) | 4 | deleted | pause sign «∴» — stop at one of two places (muʿānaqa) — this guidance is lost in the downloaded file name only | Lossy (annotation removed) |
| U+06DF | ◌۟ | Arabic Small High Rounded Zero | Mn | 38 (item_title:37,series_title:1) | 36 | deleted | marks a written letter that is not pronounced (e.g. the alef of «كَانُوا۟») — this guidance is lost in the downloaded file name only | Lossy (annotation removed) |
| U+06E2 | ◌ۢ | Arabic Small High Meem Isolated Form | Mn | 8 (item_title:8) | 8 | deleted | iqlāb sign — nūn/tanwīn pronounced as mīm before ب — this guidance is lost in the downloaded file name only | Lossy (annotation removed) |
| U+06E9 | ۩ | Arabic Place Of Sajdah | So | 1 (item_title:1) | 1 | deleted | sajdah sign — the verse calls for a prostration of recitation — this guidance is lost in the downloaded file name only | Lossy (annotation removed) |
| U+06ED | ◌ۭ | Arabic Small Low Meem | Mn | 5 (item_title:5) | 4 | deleted | iqlāb sign under tanwīn (low meem) — this guidance is lost in the downloaded file name only | Lossy (annotation removed) |

| Code point | Reference | Original title (shortest real example) | Expected title after normalization |
|---|---|---|---|
| U+06D6 | item 102445 | "رَجْمًا بِالْغَيْبِ ۖ" - الباقيات الصالحات | "رَجْمًا بِالْغَيْبِ " - الباقيات الصالحات |
| U+06D7 | item 101828 | مشعر منى- "وَمَن دَخَلَهُ كَانَ آمِنًا ۗ" | مشعر منى- "وَمَن دَخَلَهُ كَانَ آمِنًا " |
| U+06D8 | item 254814 | ٱلَّذِینَ قَالُوۤا۟ إِنَّ ٱللَّهَ فَقِیرࣱ وَنَحۡنُ أَغۡنِیَاۤءُۘ الحلقة الختامية | الَّذِينَ قَالُوا إِنَّ اللَّهَ فَقِير وَنَحنُ أَغنِيَاءُ الحلقة الختامية |
| U+06D9 | item 150844 | (28) وَقَالُوا مَالِ هَٰذَا الرَّسُولِ يَأْكُلُ الطَّعَامَ وَيَمْشِي فِي الْأَسْوَاقِ ۙ  (قصة وآية2) | (28) وَقَالُوا مَالِ هَذَا الرَّسُولِ يَأْكُلُ الطَّعَامَ وَيَمْشِي فِي الْأَسْوَاقِ  (قصة وآية2) |
| U+06DB | item 211486 | أَرْبَعِينَ سَنَةً ۛ يَتِيهُونَ فِي الْأَرْضِ- الخروج من التيه | أَرْبَعِينَ سَنَةً يَتِيهُونَ فِي الْأَرْضِ- الخروج من التيه |
| U+06DF | item 254812 | الَّذِینَ ءَاذَوۡا۟ مُوسَىٰ 11 | الَّذِينَ ءَاذَوا مُوسَى 11 |
| U+06E2 | item 274866 | وَيَشْفِ صُدُورَ قَوْمٍۢ مُّؤْمِنِينَ  | وَيَشْفِ صُدُورَ قَوْمٍ مُّؤْمِنِينَ  |
| U+06E9 | item 96287 | (8) "وَخَرَّ رَاكِعًا وَأَنَابَ ۩ (24)" - مشروع بناء للإستعداد لرمضان  | (8) "وَخَرَّ رَاكِعًا وَأَنَابَ (24)" - مشروع بناء للإستعداد لرمضان  |
| U+06ED | item 260235 | كل يوم آية 4  وَٱعْتَصِمُوا۟ بِحَبْلِ ٱللَّهِ جَمِيعًۭا وَلَا تَفَرَّقُوا۟ ۚ | كل يوم آية 4  وَاعْتَصِمُوا بِحَبْلِ اللَّهِ جَمِيعًا وَلَا تَفَرَّقُوا  |

Approval: **APPROVED by the owner, 2026-11-26** — Khotab GRX file and folder names only. GRX-only: **yes** (see §4).

### G. Lossy removal or mapping — vowel-mark variants

Vowel marks outside Windows-1256. U+08F0 / U+08F2 have exact standard counterparts; U+0656 / U+0657 / U+065E are used inconsistently by a Uthmani font in this data, so mapping them is context-dependent.

| Code point | Char | Name | Cat. | Occurrences (field) | Items | Exact transformation | Semantic / religious impact | Reversibility |
|---|---|---|---|---|---|---|---|---|
| U+0656 | ◌ٖ | Arabic Subscript Alef | Mn | 4 (item_title:4) | 3 | deleted (pending) | subscript alef; here also used by a Uthmani font as kasratan («كُلّٖ») — a vowel/tanwīn mark is lost; letters unchanged | U+08F0/U+08F2: value-preserving (tajwīd form lost); others: lossy (mark removed) |
| U+0657 | ◌ٗ | Arabic Inverted Damma | Mn | 10 (item_title:10) | 8 | deleted (pending) | inverted damma; here used by a Uthmani font as (open) fathatan («مَيتٗا») — a vowel/tanwīn mark is lost; letters unchanged | U+08F0/U+08F2: value-preserving (tajwīd form lost); others: lossy (mark removed) |
| U+065E | ◌ٞ | Arabic Fatha With Two Dots | Mn | 2 (item_title:2) | 2 | deleted (pending) | fatha with two dots; here used by a Uthmani font as dammatan («دَرَجَتٞ») — a vowel/tanwīn mark is lost; letters unchanged | U+08F0/U+08F2: value-preserving (tajwīd form lost); others: lossy (mark removed) |
| U+08F0 | ◌ࣰ | Arabic Open Fathatan | Mn | 16 (item_title:16) | 14 | **APPROVED:** → ً U+064B (standard fathatan) — equivalence checked for all occurrences (§8) | open fathatan (tanwīn with ikhfāʾ/iqlāb indication) — the vowel is kept; only the open-form tajwīd indication is lost | U+08F0/U+08F2: value-preserving (tajwīd form lost); others: lossy (mark removed) |
| U+08F2 | ◌ࣲ | Arabic Open Kasratan | Mn | 6 (item_title:6) | 6 | **APPROVED:** → ٍ U+064D (standard kasratan) — equivalence checked for all occurrences (§8) | open kasratan (tanwīn with ikhfāʾ/iqlāb indication) — the vowel is kept; only the open-form tajwīd indication is lost | U+08F0/U+08F2: value-preserving (tajwīd form lost); others: lossy (mark removed) |

| Code point | Reference | Original title (shortest real example) | Expected title after normalization |
|---|---|---|---|
| U+0656 | item 283968 | وَشَاهِدٖ وَمَشۡهُودٖ  - عم يتساءلون  ح90  | وَشَاهِد وَمَشهُود  - عم يتساءلون  ح90  |
| U+0657 | item 208089 |  لا تخف الحلقة 19  ﴿ وَضَاقَ بِهِمۡ ذَرۡعٗا﴾   |  لا تخف الحلقة 19  ( وَضَاقَ بِهِم ذَرعا)   |
| U+065E | item 202278 | 27 - تفسير سورة الأنعام الآيات - 132 - 135 - من قوله -وَلِكُلّٖ دَرَجَٰتٞ مِّمَّا... | 27 - تفسير سورة الأنعام الآيات - 132 - 135 - من قوله -وَلِكُلّ دَرَجَت مِّمَّا... |
| U+08F0 | item 208725 | مشاعر قرآنية -تَضَرُّعࣰا وَخِیفَة | مشاعر قرآنية -تَضَرُّعًا وَخِيفَة |
| U+08F2 | item 208116 | مشاعر قرآنية -وَجَاۤءَ بِقَلۡبࣲ مُّنِیب  | مشاعر قرآنية -وَجَاءَ بِقَلبٍ مُّنِيب  |

Approval: U+08F0 / U+08F2 mapping **APPROVED by the owner, 2026-11-26** (GRX names only); U+0656 / U+0657 / U+065E **pending**. GRX-only: **yes** (see §4).

### H. Lossy substitution — Arabic letter outside Windows-1256

ڤ (veh) writes a foreign /v/ («ميتاڤيرس»). Proposed: ف, the usual Arabic spelling. Alternative: the visible fallback «_».

| Code point | Char | Name | Cat. | Occurrences (field) | Items | Exact transformation | Semantic / religious impact | Reversibility |
|---|---|---|---|---|---|---|---|---|
| U+06A4 | ڤ | Arabic Letter Veh | Lo | 2 (item_title:2) | 1 | → ف (U+0641) | a different letter (sound /v/ → /f/); one item | Lossy (letter substituted) |

| Code point | Reference | Original title (shortest real example) | Expected title after normalization |
|---|---|---|---|
| U+06A4 | item 200560 |  ميتاڤيرس Vs يونيڤيرس - .. درس قوي و هام جدًا   |  ميتافيرس Vs يونيفيرس - .. درس قوي و هام جدًا   |

Approval: **pending**. GRX-only: **yes** (see §4).

### I. Lossy removal — invisible and directional formatting

Zero-width characters, bidi embeddings/isolates, variation selectors and the keycap combiner. They have no visible text; in file names bidi controls can also disguise names. The hair space is used together with a word joiner inside words («السَّمَـوَ⟦U+200A⟧⟦U+2060⟧تِ»), so it is removed, not turned into a space (a space would split the word).

| Code point | Char | Name | Cat. | Occurrences (field) | Items | Exact transformation | Semantic / religious impact | Reversibility |
|---|---|---|---|---|---|---|---|---|
| U+200A | (invisible) | Hair Space | Zs | 5 (item_title:5) | 5 | deleted | none visible (formatting / direction hints only) | Lossy (invisible formatting removed) |
| U+200B | (invisible) | Zero Width Space | Cf | 13 (item_title:13) | 7 | deleted | none visible (formatting / direction hints only) | Lossy (invisible formatting removed) |
| U+202A | (invisible) | Left-To-Right Embedding | Cf | 1 (item_title:1) | 1 | deleted | none visible (formatting / direction hints only) | Lossy (invisible formatting removed) |
| U+202B | (invisible) | Right-To-Left Embedding | Cf | 46 (item_title:44,series_title:2) | 45 | deleted | none visible (formatting / direction hints only) | Lossy (invisible formatting removed) |
| U+202C | (invisible) | Pop Directional Formatting | Cf | 17 (item_title:17) | 17 | deleted | none visible (formatting / direction hints only) | Lossy (invisible formatting removed) |
| U+2060 | (invisible) | Word Joiner | Cf | 9 (item_title:9) | 9 | deleted | none visible (formatting / direction hints only) | Lossy (invisible formatting removed) |
| U+2067 | (invisible) | Right-To-Left Isolate | Cf | 4 (item_title:4) | 4 | deleted | none visible (formatting / direction hints only) | Lossy (invisible formatting removed) |
| U+2068 | (invisible) | First Strong Isolate | Cf | 1 (item_title:1) | 1 | deleted | none visible (formatting / direction hints only) | Lossy (invisible formatting removed) |
| U+2069 | (invisible) | Pop Directional Isolate | Cf | 3 (item_title:3) | 3 | deleted | none visible (formatting / direction hints only) | Lossy (invisible formatting removed) |
| U+20E3 | ◌⃣ | Combining Enclosing Keycap | Me | 3 (item_title:3) | 2 | deleted | none visible (formatting / direction hints only) | Lossy (invisible formatting removed) |
| U+FE0E | ◌︎ | Variation Selector-15 | Mn | 2 (item_title:2) | 2 | deleted | none visible (formatting / direction hints only) | Lossy (invisible formatting removed) |
| U+FE0F | ◌️ | Variation Selector-16 | Mn | 13 (item_title:13) | 12 | deleted | none visible (formatting / direction hints only) | Lossy (invisible formatting removed) |

| Code point | Reference | Original title (shortest real example) | Expected title after normalization |
|---|---|---|---|
| U+200A | item 275048 | ١١- كَذَ⟦U+200A⟧ٰ⟦U+2060⟧لِكَ كِدۡنَا لِیُوسُفَۖ - سورة يوسف   | 11- كَذَلِكَ كِدنَا لِيُوسُفَ - سورة يوسف   |
| U+200B | item 190613 | الحلقة 26 - الطريق ( 4 )  -نهاية العالم⟦U+200B⟧ | الحلقة 26 - الطريق ( 4 )  -نهاية العالم |
| U+202A | item 290805 | ⟦U+202A⟧ابن حزم الأندلسي أئمة الهدى الدكتور رامي عيسى -ح 5  | ابن حزم الأندلسي أئمة الهدى الدكتور رامي عيسى -ح 5  |
| U+202B | item 226299 | ⟦U+202B⟧حديث عاشوراء ١  | حديث عاشوراء 1  |
| U+202C | item 211967 | من البيت 1 إلى 57⟦U+202C⟧ | من البيت 1 إلى 57 |
| U+2060 | item 275048 | ١١- كَذَ⟦U+200A⟧ٰ⟦U+2060⟧لِكَ كِدۡنَا لِیُوسُفَۖ - سورة يوسف   | 11- كَذَلِكَ كِدنَا لِيُوسُفَ - سورة يوسف   |
| U+2067 | item 153129 |   احذروا هذه الأشياء في ⟦U+2067⟧⟦U+202B⟧رمضان - رسائل رمضانية |   احذروا هذه الأشياء في رمضان - رسائل رمضانية |
| U+2068 | item 278481 | ⟦U+200E⟧⟦U+2068⟧الدرس الثالث \| تَفَرّد القرآن والإيمان أولاً - قرآناً عجباً⟦U+2069⟧  | ⟦U+200E⟧الدرس الثالث \| تَفَرّد القرآن والإيمان أولاً - قرآناً عجباً  |
| U+2069 | item 133257 | ح8- خبر عجب.. كيف يشفع النبي ﷺ⟦U+202C⟧⟦U+2069⟧ لتدخل الجنة (وصف الجنة) | ح8- خبر عجب.. كيف يشفع النبي صلى الله عليه وسلم لتدخل الجنة (وصف الجنة) |
| U+20E3 | item 206494 | أحكام الصيام-تمام المنةالدرس الثالث أركان الصيام  1⟦U+FE0F⟧⟦U+20E3⟧ النية وأحكامها 2⟦U+FE0F⟧⟦U+20E3⟧ الإمساك  | أحكام الصيام-تمام المنةالدرس الثالث أركان الصيام  1 النية وأحكامها 2 الإمساك  |
| U+FE0E | item 285103 | برهان الحب ▪⟦U+FE0E⟧ خطبة وصلاة الجمعة  | برهان الحب - خطبة وصلاة الجمعة  |
| U+FE0F | item 165107 |  باقى من الزمن يومان ..⌛⟦U+FE0F⟧  |  باقى من الزمن يومان ..  |

Approval: **pending**. GRX-only: **yes** (see §4).

### J. Lossy substitution — decorative punctuation

Ornate, CJK and full-width punctuation mapped to the nearest Windows-1256 punctuation. The ornate Quranic brackets keep the quotation boundary as ASCII parentheses (logical order verified: ﴿ opens, ﴾ closes). The unchanged legacy file-name clean-up then applies (`:` → `_`, `|` and `?` → space).

| Code point | Char | Name | Cat. | Occurrences (field) | Items | Exact transformation | Semantic / religious impact | Reversibility |
|---|---|---|---|---|---|---|---|---|
| U+203C | ‼ | Double Exclamation Mark | Po | 1 (item_title:1) | 1 | → !! | decorative style only | Lossy (style) |
| U+2049 | ⁉ | Exclamation Question Mark | Po | 5 (item_title:5) | 5 | → !? | decorative style only | Lossy (style) |
| U+2502 | │ | Box Drawings Light Vertical | So | 3 (item_title:3) | 3 | → - | decorative style only | Lossy (style) |
| U+2507 | ┇ | Box Drawings Heavy Triple Dash Vertical | So | 6 (item_title:6) | 6 | → - | decorative style only | Lossy (style) |
| U+25AA | ▪ | Black Small Square | So | 2 (item_title:2) | 2 | → - | decorative style only | Lossy (style) |
| U+300A | 《 | Left Double Angle Bracket | Ps | 21 (item_title:21) | 21 | → « | decorative style only | Lossy (style) |
| U+300B | 》 | Right Double Angle Bracket | Pe | 21 (item_title:21) | 21 | → » | decorative style only | Lossy (style) |
| U+3011 | 】 | Right Black Lenticular Bracket | Pe | 1 (item_title:1) | 1 | → ] | decorative style only | Lossy (style) |
| U+FD3E | ﴾ | Ornate Left Parenthesis | Pe | 42 (item_title:41,series_title:1) | 39 | → ) | the ornate Quranic style of the verse brackets | Lossy (style) |
| U+FD3F | ﴿ | Ornate Right Parenthesis | Ps | 44 (item_title:43,series_title:1) | 39 | → ( | the ornate Quranic style of the verse brackets | Lossy (style) |
| U+FF1A | ： | Fullwidth Colon | Po | 4 (item_title:4) | 4 | → : | decorative style only | Lossy (style) |
| U+FF5C | ｜ | Fullwidth Vertical Line | Sm | 4 (item_title:4) | 3 | → \| | decorative style only | Lossy (style) |

| Code point | Reference | Original title (shortest real example) | Expected title after normalization |
|---|---|---|---|
| U+203C | item 204136 | الحبيب لا يعذب حبيبه  ‼⟦U+FE0F⟧ حلقة 21  - وجلت قلوبهم | الحبيب لا يعذب حبيبه  !! حلقة 21  - وجلت قلوبهم |
| U+2049 | item 165112 |  باقي من الزمن 17 يوماً .. ماذا تحقق من أمنياتك يا صديقي ⁉  |  باقي من الزمن 17 يوماً .. ماذا تحقق من أمنياتك يا صديقي !?  |
| U+2502 | item 198988 | علي خطي الصحابة (1)│ خطبة الجمعة | علي خطي الصحابة (1)- خطبة الجمعة |
| U+2507 | item 201303 | درس7┇ شرح نزهة النظر | درس7- شرح نزهة النظر |
| U+25AA | item 285103 | برهان الحب ▪⟦U+FE0E⟧ خطبة وصلاة الجمعة  | برهان الحب - خطبة وصلاة الجمعة  |
| U+300A | item 283049 | 《القتل جوعا》خطبة وصلاة الجمعة  | «القتل جوعا»خطبة وصلاة الجمعة  |
| U+300B | item 283049 | 《القتل جوعا》خطبة وصلاة الجمعة  | «القتل جوعا»خطبة وصلاة الجمعة  |
| U+3011 | item 275312 | ٥- سر نجاح الحياة الزوجية 】الإبريز في تفسير النساء « من ١٩ إلى ٢١»أ.د عبدالعظيم بن بدوي | 5- سر نجاح الحياة الزوجية ]الإبريز في تفسير النساء « من 19 إلى 21»أ.د عبدالعظيم بن بدوي |
| U+FD3E | item 208370 | لا تخف الحلقة 22 ﴿ الخوف من نزول العقوبات﴾  | لا تخف الحلقة 22 ( الخوف من نزول العقوبات)  |
| U+FD3F | item 208370 | لا تخف الحلقة 22 ﴿ الخوف من نزول العقوبات﴾  | لا تخف الحلقة 22 ( الخوف من نزول العقوبات)  |
| U+FF1A | item 276353 |   التعليق على شرح السنة للمزني 6 - من قوله： والخلق ميتون  |   التعليق على شرح السنة للمزني 6 - من قوله: والخلق ميتون  |
| U+FF5C | item 276549 | 04 - التوحيد أولا وقبل كل شيء ｜ العقيدة الطحاوية ｜ | 04 - التوحيد أولا وقبل كل شيء \| العقيدة الطحاوية \| |

Approval: **pending**. GRX-only: **yes** (see §4).

### K. Lossy removal — emoji and pictographs

Pictographs with no textual equivalent.

| Code point | Char | Name | Cat. | Occurrences (field) | Items | Exact transformation | Semantic / religious impact | Reversibility |
|---|---|---|---|---|---|---|---|---|
| U+231B | ⌛ | Hourglass | So | 4 (item_title:4) | 4 | deleted | decoration only | Lossy (symbol removed) |
| U+26BD | ⚽ | Soccer Ball | So | 18 (item_title:18) | 18 | deleted | decoration only | Lossy (symbol removed) |
| U+2753 | ❓ | Black Question Mark Ornament | So | 1 (item_title:1) | 1 | deleted | decoration only | Lossy (symbol removed) |
| U+2757 | ❗ | Heavy Exclamation Mark Symbol | So | 1 (item_title:1) | 1 | deleted | decoration only | Lossy (symbol removed) |
| U+2764 | ❤ | Heavy Black Heart | So | 9 (item_title:9) | 9 | deleted | decoration only | Lossy (symbol removed) |

| Code point | Reference | Original title (shortest real example) | Expected title after normalization |
|---|---|---|---|
| U+231B | item 165107 |  باقى من الزمن يومان ..⌛⟦U+FE0F⟧  |  باقى من الزمن يومان ..  |
| U+26BD | item 143444 | كارت أحمر⚽ -  ريمونتادا  | كارت أحمر -  ريمونتادا  |
| U+2753 | item 233930 | هل رأيت رأس الشيطان ❓ - إليك ما هو أصعب   - المصير | هل رأيت رأس الشيطان - إليك ما هو أصعب   - المصير |
| U+2757 | item 165113 |  باقي من الزمن 20 يوماً .. اقترب أكثر ❗  |  باقي من الزمن 20 يوماً .. اقترب أكثر  |
| U+2764 | item 219918 | ليلة العمر ❤ حلقة 01 رحلة العمر  | ليلة العمر حلقة 01 رحلة العمر  |

Approval: **pending**. GRX-only: **yes** (see §4).

### L. Visible fallback — other scripts and private use

No faithful Windows-1256 form. Each character becomes a visible «_» and a warning is logged. The private-use glyph appears after «انس» in a hadith title and may be an honorific (e.g. «رضي الله عنه») drawn by a special font; its meaning cannot be established, so it is not removed or guessed.

| Code point | Char | Name | Cat. | Occurrences (field) | Items | Exact transformation | Semantic / religious impact | Reversibility |
|---|---|---|---|---|---|---|---|---|
| U+05D5 | ו | Hebrew Letter Vav | Lo | 1 (item_title:1) | 1 | → _ (and a logged warning) | the character is replaced visibly, never silently | Lossy, visible |
| U+05D8 | ט | Hebrew Letter Tet | Lo | 2 (item_title:2) | 1 | → _ (and a logged warning) | the character is replaced visibly, never silently | Lossy, visible |
| U+05DC | ל | Hebrew Letter Lamed | Lo | 1 (item_title:1) | 1 | → _ (and a logged warning) | the character is replaced visibly, never silently | Lossy, visible |
| U+F079 | (private use) | Private Use Character | Co | 1 (item_title:1) | 1 | → _ (and a logged warning) | the character is replaced visibly, never silently | Lossy, visible |

| Code point | Reference | Original title (shortest real example) | Expected title after normalization |
|---|---|---|---|
| U+05D5 | item 225174 | لؤي الشريف .. واسم طالوط טלוט الآرامي المزعوم  | لؤي الشريف .. واسم طالوط ____ الآرامي المزعوم  |
| U+05D8 | item 225174 | لؤي الشريف .. واسم طالوط טלוט الآرامي المزعوم  | لؤي الشريف .. واسم طالوط ____ الآرامي المزعوم  |
| U+05DC | item 225174 | لؤي الشريف .. واسم طالوط טלוט الآرامي المزعوم  | لؤي الشريف .. واسم طالوط ____ الآرامي المزعوم  |
| U+F079 | item 206469 | شعب الايمان للبيهقي (3) الحادي عشر من شعب الايمان قوله "ولحديث انس ⟦U+F079⟧ فيهما لو تعلمون ما أعلم لضحكتم  | شعب الايمان للبيهقي (3) الحادي عشر من شعب الايمان قوله "ولحديث انس _ فيهما لو تعلمون ما أعلم لضحكتم  |

Approval: **pending**. GRX-only: **yes** (see §4).

### M. URL field — percent-encoding (not text normalization)

Characters inside download links. Links are never normalized as text: the UTF-8 bytes are percent-encoded (RFC 3986/3987); existing %XX escapes and every printable ASCII character are left as they are.

| Code point | Char | Name | Cat. | Occurrences (field) | Items | Exact transformation | Semantic / religious impact | Reversibility |
|---|---|---|---|---|---|---|---|---|
| U+0660 | ٠ | Arabic-Indic Digit Zero | Nd | 1 (link:1) | 1 | UTF-8 bytes → %XX (e.g. %D9%A0) | none — the same address | Lossless; reversible by percent-decoding |
| U+0661 | ١ | Arabic-Indic Digit One | Nd | 6 (link:6) | 2 | UTF-8 bytes → %XX (e.g. %D9%A1) | none — the same address | Lossless; reversible by percent-decoding |
| U+0662 | ٢ | Arabic-Indic Digit Two | Nd | 6 (link:6) | 6 | UTF-8 bytes → %XX (e.g. %D9%A2) | none — the same address | Lossless; reversible by percent-decoding |
| U+0663 | ٣ | Arabic-Indic Digit Three | Nd | 1 (link:1) | 1 | UTF-8 bytes → %XX (e.g. %D9%A3) | none — the same address | Lossless; reversible by percent-decoding |
| U+0664 | ٤ | Arabic-Indic Digit Four | Nd | 3 (link:3) | 2 | UTF-8 bytes → %XX (e.g. %D9%A4) | none — the same address | Lossless; reversible by percent-decoding |
| U+0665 | ٥ | Arabic-Indic Digit Five | Nd | 2 (link:2) | 2 | UTF-8 bytes → %XX (e.g. %D9%A5) | none — the same address | Lossless; reversible by percent-decoding |
| U+0666 | ٦ | Arabic-Indic Digit Six | Nd | 2 (link:2) | 2 | UTF-8 bytes → %XX (e.g. %D9%A6) | none — the same address | Lossless; reversible by percent-decoding |
| U+0667 | ٧ | Arabic-Indic Digit Seven | Nd | 2 (link:2) | 2 | UTF-8 bytes → %XX (e.g. %D9%A7) | none — the same address | Lossless; reversible by percent-decoding |

| Code point | Reference | Original title (shortest real example) | Expected title after normalization |
|---|---|---|---|
| U+0660 | item 275327 (link — not a URL; no valid-URL example exists) | ١٢٠- مرقاة المفاتيح شرح مشكاة المصابيح « الفتن - أشراط الساعة »أ.د_ عبدالعظيم بن بدوي ١٧ شوال_١٤٤٦هـ | %D9%A1%D9%A2%D9%A0-%20%D9%85%D8%B1%D9%82%D8%A7%D8%A9%20%D8%A7%D9%84%D9%85%D9%81%D8%A7%D8%AA%D9%8A%D8%AD%20%D8%B4%D8%B1%D8%AD%20%D9%85%D8%B4%D9%83%D8%A7%D8%A9%20%D8%A7%D9%84%D9%85%D8%B5%D8%A7%D8%A8%D9%8A%D8%AD%20%C2%AB%20%D8%A7%D9%84%D9%81%D8%AA%D9%86%20-%20%D8%A3%D8%B4%D8%B1%D8%A7%D8%B7%20%D8%A7%D9%84%D8%B3%D8%A7%D8%B9%D8%A9%20%C2%BB%D8%A3.%D8%AF_%20%D8%B9%D8%A8%D8%AF%D8%A7%D9%84%D8%B9%D8%B8%D9%8A%D9%85%20%D8%A8%D9%86%20%D8%A8%D8%AF%D9%88%D9%8A%20%D9%A1%D9%A7%20%D8%B4%D9%88%D8%A7%D9%84_%D9%A1%D9%A4%D9%A4%D9%A6%D9%87%D9%80 |
| U+0661 | item 275327 (link — not a URL; no valid-URL example exists) | ١٢٠- مرقاة المفاتيح شرح مشكاة المصابيح « الفتن - أشراط الساعة »أ.د_ عبدالعظيم بن بدوي ١٧ شوال_١٤٤٦هـ | %D9%A1%D9%A2%D9%A0-%20%D9%85%D8%B1%D9%82%D8%A7%D8%A9%20%D8%A7%D9%84%D9%85%D9%81%D8%A7%D8%AA%D9%8A%D8%AD%20%D8%B4%D8%B1%D8%AD%20%D9%85%D8%B4%D9%83%D8%A7%D8%A9%20%D8%A7%D9%84%D9%85%D8%B5%D8%A7%D8%A8%D9%8A%D8%AD%20%C2%AB%20%D8%A7%D9%84%D9%81%D8%AA%D9%86%20-%20%D8%A3%D8%B4%D8%B1%D8%A7%D8%B7%20%D8%A7%D9%84%D8%B3%D8%A7%D8%B9%D8%A9%20%C2%BB%D8%A3.%D8%AF_%20%D8%B9%D8%A8%D8%AF%D8%A7%D9%84%D8%B9%D8%B8%D9%8A%D9%85%20%D8%A8%D9%86%20%D8%A8%D8%AF%D9%88%D9%8A%20%D9%A1%D9%A7%20%D8%B4%D9%88%D8%A7%D9%84_%D9%A1%D9%A4%D9%A4%D9%A6%D9%87%D9%80 |
| U+0662 | item 134919 (link) | https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_٢٤_-_za_alnwn_med.mp4 | https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_%D9%A2%D9%A4_-_za_alnwn_med.mp4 |
| U+0663 | item 134918 (link) | https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_٢٣_-__kef_nrg3_ale_allh_med.mp4 | https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_%D9%A2%D9%A3_-__kef_nrg3_ale_allh_med.mp4 |
| U+0664 | item 134919 (link) | https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_٢٤_-_za_alnwn_med.mp4 | https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_%D9%A2%D9%A4_-_za_alnwn_med.mp4 |
| U+0665 | item 134920 (link) | https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_٢٥_-_ashab_alakhdwd_med.mp4 | https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_%D9%A2%D9%A5_-_ashab_alakhdwd_med.mp4 |
| U+0666 | item 134921 (link) | https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_٢٦_-_twba_shra_fr3wn_med.mp4 | https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_%D9%A2%D9%A6_-_twba_shra_fr3wn_med.mp4 |
| U+0667 | item 134922 (link) | https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_٢٧_-_twba_ashab_al3gl_med.mp4 | https://archive.org/download/media-way2Allah-4869/altwab_-_alhlka_%D9%A2%D9%A7_-_twba_ashab_al3gl_med.mp4 |

Approval: **pending**. GRX-only: **yes** (see §4).


## 6. ADR-GRX-02 decisions (status)

| # | Group | Proposed | Alternatives |
|---|---|---|---|
| 02-A | A — canonical composition of hamza marks | approve (lossless) | — |
| 02-B | B — residual hamza mark (8 items) | **APPROVED 2026-11-26: (c) via sequence mappings S1–S7 (§9); unknown residue → visible `_` + structured log** | — |
| 02-C | C — presentation forms → base letters | approve (lossless in text) | — |
| 02-D | D — ﷲ → «الله», ﷻ → «جل جلاله» | approve (as approved ﷺ) | visible fallback |
| 02-E | E — Persian digits → ASCII | approve (as approved Arabic-Indic) | — |
| 02-F | F — Quranic annotation / pause marks | **APPROVED 2026-11-26: remove** (GRX names only) | — |
| 02-G1 | G — U+08F0 / U+08F2 open tanwīn | **APPROVED 2026-11-26: map to ً / ٍ** (GRX names only; equivalence §8) | — |
| 02-G2 | G — U+0656 / U+0657 / U+065E | remove | visible fallback |
| 02-H | H — ڤ → ف | → ف | visible fallback |
| 02-I | I — invisible / directional formatting | remove (hair space removed, not spaced) | — |
| 02-J | J — decorative punctuation; ﴿ ﴾ → ( ) | approve | ﴿ ﴾ → « » ; visible fallback |
| 02-K | K — emoji / pictographs | remove | visible fallback |
| 02-L | L — Hebrew letters, private-use glyph | visible `_` + warning | item-ID file name (D4) |
| 02-M | M — URL percent-encoding | approve (lossless) | — |

Any group not approved falls back to the visible `_` (if D4 is approved) or keeps today's behaviour (HTTP 500) for titles containing it.

## 7. Group B in detail — the eight residual hamza cases (approved 2026-11-26, see §9)

These are all the items (local `olddb`, visible series) whose hamza mark survives the existing #54 step **and** canonical composition. All are video series. Titles below are complete; other characters in them are transformed by the approved Group F / Group G rules or by pending groups (marked), as in §5.

**Why no general rule can pick the right seat.** The standard (Imlāʾī) seat depends on the vowels around the hamza *and* on the word's structure. «بِـَٔایَـٰتِنَا» has a kasra before the hamza yet is correctly «بِآيَاتِنَا» (word-initial hamza of «آيات» after the prefix بِ), while «السَّيِّـَٔاتِ» with the same kasra is correctly «السَّيِّئَاتِ»; the same written pattern «ـَٔا» becomes «آ» in three cases and «ئَا» in one. Any automatic seat rule would misspell at least one of these eight.

### 7.1 Cases

| Material | Series | Exact original title | Word and Unicode sequence around the mark |
|---|---|---|---|
| 204211 | 11043 | وَمَن تَقِ ٱلسَّيِّـَٔاتِ يَوْمَئِذٍۢ فَقَدْ رَحِمْتَهُۥ الحلقة 19- إياك نعبد  | السَّيِّـَٔاتِ — `U+0651 U+0640 U+064E U+0654 U+0627 U+062A` |
| 239194 | 13455 |  لا تَسْـَٔلُواْ عَن أَشْيَآءَ إِن تُبْدَ لَكُم تَسُؤْكم بستان الهدى   ح25  | تَسْـَٔلُواْ — `U+0652 U+0640 U+064E U+0654 U+0644 U+064F` |
| 239369 | 13511 |   واللهُ بما تعٔملونَ بَصِيرٌ  نداء ربي     ح30  | تعٔملونَ — `U+062A U+0639 U+0654 U+0645 U+0644` |
| 255401 | 15378 |  وَءَاتَیۡنَـٰهُم مِّنَ ٱلۡـَٔایَـٰتِ مَا فِیهِ بَلَـٰۤؤا۟ مُّبِینٌ - أشــد الناس عــداوة 6 | الـَٔايَـتِ — `U+0644 U+0640 U+064E U+0654 U+0627 U+064A` |
| 268739 | 15957 | وَٱتَّقُوا۟ یَوۡمࣰا لَّا تَجۡزِی نَفۡسٌ عَن نَّفۡسࣲ شَیۡـࣰٔا تدبرات سورة  البقرة المجلس التاسع   | شَيـࣰٔا — `U+064A U+0640 U+08F0 U+0654 U+0627` |
| 276921 | 15367 |  ذَ ٰ⟦U+2060⟧لِكَ یُوعَظُ بِهِۦ مَن كَانَ مِنكُمۡ یُؤۡمِنُ بِٱللَّهِ وَٱلۡیَوۡمِ ٱلۡـَٔاخِرِ المجلس التاسع  | الـَٔاخِرِ — `U+0644 U+0640 U+064E U+0654 U+0627 U+062E` |
| 281071 | 13875 | تفسير قوله تعالى هَلۡ أَتَىٰ عَلَى ٱلۡإِنسَٰنِ حِينٞ مِّنَ ٱلدَّهۡرِ لَمۡ يَكُن شَيۡـٔٗا مَّذۡكُورًا | شَيـٔٗا — `U+064E U+064A U+0640 U+0654 U+0657 U+0627` |
| 292318 | 16685 | أَنَّ ٱلنَّاسَ كَانُوا۟ بِـَٔایَـٰتِنَا لَا یُوقِنُونَ  - ختمة يقين 19  | بِـَٔايَـتِنَا — `U+0650 U+0640 U+064E U+0654 U+0627 U+064A` |

### 7.2 Alternatives per case

(a) mark → ء U+0621 (current proposal) · (b) remove the mark · (c) owner-approved standard spelling of the word (explicit per-word table) · (d) visible fallback `_`.

| Material | (a) → ء | (b) remove | (c) standard spelling | (d) fallback | Which preserves the intended spelling |
|---|---|---|---|---|---|
| 204211 | السَّيِّـَءاتِ | السَّيِّـَاتِ | السَّيِّئَاتِ | السَّيِّـَ_اتِ | **(c)** only — hamza after a kasra-bearing yāʾ → seat ئ. (a) keeps the hamza letter and the pronunciation but in a non-standard written form (hamza on the line after a tatweel); **(b) drops a pronounced hamza — a spelling error**; (d) visible gap |
| 239194 | تَسْـَءلُواْ | تَسْـَلُواْ | تَسْأَلُواْ | تَسْـَ_لُواْ | **(c)** only — hamza with fatha after sukūn → seat أ. (a) keeps the hamza letter and the pronunciation but in a non-standard written form (hamza on the line after a tatweel); **(b) drops a pronounced hamza — a spelling error**; (d) visible gap |
| 239369 | تعءملونَ | تعملونَ | تعملونَ | تع_ملونَ | **(b) and (c)** restore the intended «تعملون» (the mark is a typing error); **(a) introduces a spelling error** (a spurious ء); (d) shows a spurious `_` |
| 255401 | الـَءايَـتِ | الـَايَـتِ | الآيَـتِ | الـَ_ايَـتِ | **(c)** only — hamza + alef at word start → آ. (a) keeps the hamza letter and the pronunciation but in a non-standard written form (hamza on the line after a tatweel); **(b) drops a pronounced hamza — a spelling error**; (d) visible gap |
| 268739 | شَيـًءا | شَيـًا | شَيئًا | شَيـً_ا | **(c)** only — medial hamza after sukūn-yāʾ, with tanwīn → ئً. (a) keeps the hamza letter and the pronunciation but in a non-standard written form (hamza on the line after a tatweel, tanwīn on the tatweel); **(b) drops a pronounced hamza — a spelling error**; (d) visible gap |
| 276921 | الـَءاخِرِ | الـَاخِرِ | الآخِرِ | الـَ_اخِرِ | **(c)** only — hamza + alef at word start → آ. (a) keeps the hamza letter and the pronunciation but in a non-standard written form (hamza on the line after a tatweel); **(b) drops a pronounced hamza — a spelling error**; (d) visible gap |
| 281071 | شَيـءا | شَيـا | شَيئا | شَيـ_ا | **(c)** only — as 268739; tanwīn (U+0657) pending in G2 — becomes شَيئًا if mapped. (a) keeps the hamza letter and the pronunciation but in a non-standard written form (hamza on the line after a tatweel); **(b) drops a pronounced hamza — a spelling error**; (d) visible gap |
| 292318 | بِـَءايَـتِنَا | بِـَايَـتِنَا | بِآيَـتِنَا | بِـَ_ايَـتِنَا | **(c)** only — prefix بِ + word-initial hamza + alef → آ (not ئ despite the kasra). (a) keeps the hamza letter and the pronunciation but in a non-standard written form (hamza on the line after a tatweel); **(b) drops a pronounced hamza — a spelling error**; (d) visible gap |

### 7.3 Full proposed titles

| Material | (a) → ء — full title | (c) standard spelling — full title |
|---|---|---|
| 204211 | وَمَن تَقِ السَّيِّـَءاتِ يَوْمَئِذٍ فَقَدْ رَحِمْتَهُ الحلقة 19- إياك نعبد  | وَمَن تَقِ السَّيِّئَاتِ يَوْمَئِذٍ فَقَدْ رَحِمْتَهُ الحلقة 19- إياك نعبد  |
| 239194 |  لا تَسْـَءلُواْ عَن أَشْيَآءَ إِن تُبْدَ لَكُم تَسُؤْكم بستان الهدى   ح25  |  لا تَسْأَلُواْ عَن أَشْيَآءَ إِن تُبْدَ لَكُم تَسُؤْكم بستان الهدى   ح25  |
| 239369 |   واللهُ بما تعءملونَ بَصِيرٌ  نداء ربي     ح30  |   واللهُ بما تعملونَ بَصِيرٌ  نداء ربي     ح30  |
| 255401 |  وَءَاتَينَـهُم مِّنَ الـَءايَـتِ مَا فِيهِ بَلَـؤا مُّبِينٌ - أشــد الناس عــداوة 6 |  وَءَاتَينَـهُم مِّنَ الآيَـتِ مَا فِيهِ بَلَـؤا مُّبِينٌ - أشــد الناس عــداوة 6 |
| 268739 | وَاتَّقُوا يَومًا لَّا تَجزِي نَفسٌ عَن نَّفسٍ شَيـًءا تدبرات سورة  البقرة المجلس التاسع   | وَاتَّقُوا يَومًا لَّا تَجزِي نَفسٌ عَن نَّفسٍ شَيئًا تدبرات سورة  البقرة المجلس التاسع   |
| 276921 |  ذَ لِكَ يُوعَظُ بِهِ مَن كَانَ مِنكُم يُؤمِنُ بِاللَّهِ وَاليَومِ الـَءاخِرِ المجلس التاسع  |  ذَ لِكَ يُوعَظُ بِهِ مَن كَانَ مِنكُم يُؤمِنُ بِاللَّهِ وَاليَومِ الآخِرِ المجلس التاسع  |
| 281071 | تفسير قوله تعالى هَل أَتَى عَلَى الإِنسَنِ حِين مِّنَ الدَّهرِ لَم يَكُن شَيـءا مَّذكُورًا | تفسير قوله تعالى هَل أَتَى عَلَى الإِنسَنِ حِين مِّنَ الدَّهرِ لَم يَكُن شَيئا مَّذكُورًا |
| 292318 | أَنَّ النَّاسَ كَانُوا بِـَءايَـتِنَا لَا يُوقِنُونَ  - ختمة يقين 19  | أَنَّ النَّاسَ كَانُوا بِآيَـتِنَا لَا يُوقِنُونَ  - ختمة يقين 19  |

All (a), (b) and (c) results are representable in Windows-1256 (checked).

### 7.4 Assessment

| Alternative | Correct spelling | Spelling errors introduced | Generalises to future cases | Notes |
|---|---|---|---|---|
| (a) → ء | 0 of 8 in standard form; 7 of 8 keep the hamza letter and pronunciation | 1 (#239369: makes a typing error visible) | yes (deterministic) | non-standard but readable; never loses a letter |
| (b) remove | 1 of 8 (#239369) | **7** (a pronounced hamza disappears; e.g. «السَّيِّـَاتِ», «تَسْـَلُواْ», «شَيـًا») | yes | two coincide with informal hamza-less spellings («الـَاخِرِ», «الـَايَـتِ») but still lose the hamza |
| (c) standard spelling (per-word table) | **8 of 8** | 0 | **no** — exact words only; any new case needs (a), (b) or (d) | 8 owner-approved entries; Uthmani → Imlāʾī spelling (the source orthography is not kept) |
| (d) fallback `_` | 0 | 0 (visible gap instead) | yes | honest but harms readability inside a verse |

**Options for decision 02-B:** (c) for these eight words with (a) as the deterministic default for any future unseen case; or (a) alone; or (b) alone (not recommended — seven spelling errors); or (d). #281071's standard form also depends on the pending U+0657 decision (G2): «شَيئا» while U+0657 is removed, «شَيئًا» if it is mapped to tanwīn.

## 8. Group G — open tanwīn equivalence check (approved mapping)

Every occurrence of U+08F0 / U+08F2 in visible series was checked: **9 word-final** and **13 before the word-final carrier alef** — all in tanwīn position, where open and standard tanwīn are the same vowel (the open form only signals ikhfāʾ / iqlāb in recitation). No occurrence is medial or in another function. Item 268739 («شَیۡـࣰٔا») places the tanwīn before a residual hamza mark and therefore also depends on 02-B.

| Field | Record | Mark | Word | Position |
|---|---|---|---|---|
| item | 208116 | U+08F2 | بِقَلبࣲ | word final |
| item | 208725 | U+08F0 | -تَضَرُّعࣰا | before carrier alef |
| item | 229243 | U+08F2 | وَنَفسࣲ | word final |
| item | 232554 | U+08F0 | ءَامِنࣰا" | before carrier alef |
| item | 236570 | U+08F0 | مُسلِمࣰا | before carrier alef |
| item | 237250 | U+08F0 | عِلمࣰا | before carrier alef |
| item | 238699 | U+08F0 | بـطلࣰا | before carrier alef |
| item | 239372 | U+08F0 | سَنَةࣰ | word final |
| item | 249353 | U+08F2 | شَيءࣲ | word final |
| item | 262777 | U+08F2 | تَضلِيلࣲ | word final |
| item | 266593 | U+08F0 | بَعُوضَةࣰ | word final |
| item | 268736 | U+08F0 | أَيَّامࣰا | before carrier alef |
| item | 268736 | U+08F0 | مَّعدُودَةࣰ | word final |
| item | 268739 | U+08F0 | يَومࣰا | before carrier alef |
| item | 268739 | U+08F2 | نَّفسࣲ | word final |
| item | 268739 | U+08F0 | شَيـࣰٔا | before carrier alef |
| item | 276925 | U+08F0 | ذِكرࣰاۗ | before carrier alef |
| item | 277862 | U+08F0 | قَلِيلࣰا | before carrier alef |
| item | 287907 | U+08F0 | إِصلَـحࣰا | before carrier alef |
| item | 293031 | U+08F2 | لِّقَومࣲ | word final |
| item | 297367 | U+08F0 | قَيِّمࣰا | before carrier alef |
| item | 297369 | U+08F0 | صَعِيدࣰا | before carrier alef |

**Not covered by this approval:** U+08F1 (open dammatan) is already removed by the approved #54 step, so titles containing it export successfully today; changing it to a mapping would alter currently working exports and is not part of this decision.


## 9. Group B — approved specification (2026-11-26)

**Owner conditions:** option (c) for the eight reviewed cases; explicit, context-aware Unicode sequence mappings, not material IDs; the intended spelling of each word preserved; unknown future residual hamza → visible fallback and structured logging (no guessing); existing successful normalization preserved; U+08F1 handling unchanged; Khotab GRX file and folder names only.

Sequences run on the title after the existing #54 step and the Group A composition, **before** the character tables. Read-only scan of every visible item and series title: each sequence matches **only** its intended material(s); after S1–S7 no hamza mark remains in the eight.

| # | Sequence (after #54 + composition) | Replacement | Matches in the catalogue | Result |
|---|---|---|---|---|
| S1 | ي + ِ + ّ + ـ + َ + ٔ + ا | ي + ِ + ّ + ئ + َ + ا | 1 — #204211 | «السَّيِّئَاتِ» |
| S2 | ْ + ـ + َ + ٔ (not after ي / و — look-behind added to exclude seats such as «هَيْئَة») | ْ + أ + َ | 1 — #239194 | «تَسْأَلُواْ» |
| S3 | ع + ٔ (ʿayn never carries hamza) | ع | 1 — #239369 | «تعملونَ» |
| S4 | word-initial ال + ـ + َ + ٔ + ا | الآ | 2 — #255401, #276921 | «الآيَـتِ», «الآخِرِ» |
| S5 | word-initial ب + ِ + ـ + َ + ٔ + ا | ب + ِ + آ | 1 — #292318 | «بِآيَـتِنَا» |
| S6 | ي + ـ + U+08F0 + ٔ + ا | ي + ئ + ً + ا | 1 — #268739 | «شَيئًا» |
| S7 | ي + ـ + ٔ + U+0657 + ا | ي + ئ + ً + ا | 1 — #281071 | «شَيئًا» (U+0657 read as fathatan, consistent with the G2 evidence in §10) |
| — | any other surviving U+0654 / U+0655 | visible `_` + structured log (field, material / series, code point) | 0 today | — |

U+08F1 stays removed exactly as by the approved #54 step.

## 10. Consolidated review of the remaining ADR-GRX-02 decisions (approved 2026-11-26 with the conditions in the decision record)

All examples are real local titles (visible series); "→" shows the GRX file-name representation before the unchanged legacy clean-up. Scope as approved for the other groups: Khotab GRX file and folder names only.

| Group | Real example (material) | Recommended behaviour | Meaning | Risks / new evidence | Dependencies |
|---|---|---|---|---|---|
| **A** hamza composition (2 cp, 89 items) | «قلوب مطمئنة» (#231611, ي+ٔ stored apart) → «مطمئنة» (precomposed ئ); «وَإِبْرَاهِيمَ» (#298512, ا+ِ+ٕ) → «وَإِبْرَاهِيمَ» (إِ) | approve; implement as a fixed table of the four seat pairs (ي+ٔ→ئ, و+ٔ→ؤ, ا+ٔ→أ, ا+ٕ→إ, harakat in between kept) — no runtime normalizer | identical (canonical) | none | runs before the Group B sequences |
| **C** presentation forms (67 cp, 143 items) | «لدﻻﻻت» (#162542) → «لدلالات»; «ﺍية» (#238151) → «اية» | approve; fixed per-code-point table (display shape → letter) | identical (shape only) | none; renders the same | — |
| **D** ﷲ, ﷻ (2 cp, 7 items) | «رسول ﷲ» (#287251) → «رسول الله»; «اللهﷻ» (#189151) → **«اللهجل جلاله» with plain expansion** | approve **with a spacing rule**: insert one space between the expansion and an adjacent letter → «الله جل جلاله» | identical wording | **new evidence:** the ligature is often attached to the previous word; without the rule two words merge. The approved ﷺ expansion (#53) has the same behaviour today and stays unchanged (existing successful normalization preserved) | — |
| **E** Persian digits (7 cp, 46 items) | «ح۱٤» (#266793) → «ح14»; «۲۳-» (#251325) → «23-» | approve (extends the approved Arabic-Indic rule) | same value | none | — |
| **G2** U+0657 (10 occ.) | «مَيتٗا» → «مَيتًا»; «خِيفَةٗ» → «خِيفَةً»; «فَتحٗا» → «فَتحًا» — **all 10 in fathatan position** (word-final or before the final alef) | map → ً U+064B in that position; anywhere else → visible `_` + log | same vowel | none in the data; a Uthmani font uses U+0657 as fathatan | S7 (approved) already assumes this reading |
| **G2** U+065E (2 occ.) | «دَرَجَتٞ» (#202278) → «دَرَجَتٌ»; «حِينٞ» (#281071) → «حِينٌ» — both word-final dammatan | map → ٌ U+064C when word-final; elsewhere `_` + log | same vowel | none | — |
| **G2** U+0656 (4 occ.) | «وَلِكُلّٖ», «وَشَاهِدٖ», «وَمَشهُودٖ» (word-final kasratan) → ٍ; «بهٖ» (#264923, pronoun «بِهِ») → kasra | word-final after ه → ِ U+0650; other word-final → ٍ U+064D; elsewhere `_` + log | same vowel | mapping «بهٖ» to kasratan would be wrong — hence the ه context | — |
| **H** ڤ (1 item) | «ميتاڤيرس Vs يونيڤيرس - .. درس قوي و هام جدًا» (#200560) → «ميتافيرس Vs يونيفيرس …» | approve ڤ → ف | same words: Arabic loanword spelling of «metaverse / universe», where /v/ is commonly written ف | the /v/ sound is approximated, as in common Arabic spelling | — |
| **I** invisible formatting (12 cp, 108 items) | «كَذَ⟦U+200A⟧⟦U+2060⟧لِكَ» (#275048) → «كَذَلِكَ» | approve removal | none visible | **cannot merge words:** all are zero-width except U+200A; every U+200A (5) sits inside a word with a word joiner; 1 zero-width space between «السنة» and «3» (#191407) → «السنة3», identical to how it already displays | — |
| **J** punctuation (12 cp, 145 items) | «《القتل جوعا》» (#283049) → ««القتل جوعا»»; «قوله：» (#276353) → «قوله_»; «⁉» (#165112) → «! »; «﴿…﴾» → «(…)» | approve | style only | all results are valid Windows file-name characters and in Windows-1256 (`( ) « » ] - !`; `:` → `_`, `\|` and `?` → space by the unchanged legacy clean-up) | — |
| **K** emoji (5 cp, 33 items) | «هجمة مرتدة ⚽ - ريمونتادا» (#143367) → «هجمة مرتدة - ريمونتادا» | approve removal | decoration only | the proposed rules create **0 empty names**; but **11 materials already have an empty title in the database** (e.g. #22794, #60039) and today export a name with no base («….mp4.GetRight») | empty-name protection (below) |
| **K** empty-name protection | the 11 empty-title materials | if the final name is empty, use the material ID (`22794.mp4.GetRight`) and log it | — | changes the current output of those 11 materials (a pre-existing data issue, not caused by the encoding fix) | owner decision |
| **L** unrepresentable script / private use (4 cp, 2 items) | «واسم طالوط טלוט الآرامي» (#225174) → «واسم طالوط ____ الآرامي»; «ولحديث انس  فيهما» (#206469) → «ولحديث انس _ فيهما» | visible `_` per character + structured log (consistent with the approved Group B fallback) | visible, never silent | **`_`**: keeps the readable title; can collide only if two titles in a series differ solely in unrepresentable characters (0 today, both items checked against their series). **ID-based name** (`225174.mp4`): never collides, but discards the whole readable title for one unknown character | collisions handled by the general rule (D8, pending): append ` ({material id})` only when two names coincide |
| **M** URLs | — | separate technical decision | — | — | — |

**Order of operations (for the implementation phase):** existing #53/#54 step (unchanged) → only if still unencodable: A (composition) → B sequences S1–S7 → C, D (with spacing), E, F, G (G1 approved, G2), H, I, J, K → residual `_` + structured log. The final strict Windows-1256 conversion remains as a guard.

## 11. Specification details derived from the conditions — **CONFIRMED by the owner, 2026-11-26**

These follow from the owner's conditions; they introduce no new transformation class.

| Condition | Specification |
|---|---|
| D — no word merging, no unnecessary spaces | insert one U+0020 before the expansion only when the preceding character is a letter or mark, and after it only when the following character is a letter; never double an existing space («اللهﷻ» → «الله جل جلاله»; «رسول ﷲ» → «رسول الله»). The approved ﷺ expansion (#53) is unchanged. |
| G2 — reviewed contexts only | U+0657 → ً and U+065E → ٌ only in the reviewed position (word-final, or before the word-final alef / alef maqṣūra); U+0656 → ِ only directly after a word-final ه, → ٍ in other word-final positions; any other position → `_` + structured log. |
| I — controls vs whitespace | **formatting controls** (U+202A–U+202E, U+2066–U+2069, U+2060, U+FE0E, U+FE0F, U+20E3) → removed; **whitespace** U+200A (hair space) → removed **only** in the reviewed context (inside a word, adjacent to U+2060 between two letters); in any other context → U+0020 (keeps the word boundary) + structured log; **U+200B** (zero-width space, a word-boundary signal) → removed when next to a space, punctuation or the edge (12 of 13 cases); between two letters/digits (1 case, #191407 «السنة⟦U+200B⟧3») → U+0020 + structured log. |
| K / L — deferred | empty-name fallback and collision resolution are not part of Phase A. |
