# Restored concurrency scenarios (final verification, D35)

The Phase 1 / 1B / 1C / 3 harnesses were lost before Phase 4 (`RESTORATION.md`). They were **reconstructed** from the
recorded descriptions and results in `docs/reports/khotab-material-family-design.md` (§18.6, §19.7, §20.7, §22.7); the
original code is not available, so every scenario below is a reconstruction. Code: `scenarios/phase1.py`,
`phase1b.py`, `phase1c.py`, `phase3.py`; helpers `lib/restored.py`; fixtures `p1` / `p1L` / `p3` in `lib/sql.php`.

## Common method (all four suites)

| Element | Reconstruction |
|---|---|
| Processes | each operation is the real Laravel action in its own PHP process (`lib/worker.php`); authorization stubbed (covered by the feature tests), as in the original |
| Synchronization | the **first** operation is paused for 3 s inside its transaction right after its first write (`FIRST_WRITE`), or after a named statement — the protocol takes every lock before its first write, so all its locks are held; the **second** starts 1 s later |
| Race proof | `waited` = peak number of InnoDB transactions in `LOCK WAIT` (`information_schema.innodb_trx`) while both run — **every concurrent scenario requires `waited ≥ 1`**; a sequential run fails |
| Forced deadlocks | a raw blocker transaction locks row A, writes a heavy undo (so InnoDB chooses the action as victim), waits, then requests row B; the action takes B then A. Proof: InnoDB's `LATEST DETECTED DEADLOCK` record changes **and** the victim reports `attempts ≥ 2` |
| Restarts | the target-set restart of `withStableTargets()` is proven by the second operation's `attempts == 2` |
| Invariants after every scenario (`lib/conc.py inv(strict_containers=True)`) | mirror counters = rows; no orphan mirror beyond the D18 ones a scenario states; no empty family, dangling member or identity mismatch; one audit pair per mirror; author, series and group counters = rows (group counters not for series edit / detach — see differences); per-author duplicate rule; bulk audit consistency; **category index** (no orphan row, rows = `cat`); **containers**: no material or series referencing a missing group, no material referencing a missing series, every material in its series' group |
| Fixtures | `p1`: series 40 and 43 in group 30 (author 7), series 41 in group 31 (author 8), group 32 (author 7, empty); materials 111–113 (s40), 121–122 (g30), 131–132 (s43), 101 (author 7), 211 (author 8), 201–202 (s41), 301 (author 9); mirrors 900 (taken link, on 201), 910 (on 111), 911 (on 112); locations 1, 2. `p1L` = `p1` + group 30 with 5,000 more materials (3,000 in series 40) + 100,000 filler materials (authors 20–29) — the recorded large fixture. `p3` = families 1 (501–503, authors 7/8/9), 2 (11 members), 3 (521, 522) |

## Phase 1 (§18.6) — `phase1`, fixture p1

| Id | Original purpose | Reconstructed sequence (first → second) | Sync | Expected | Difference from the original |
|---|---|---|---|---|---|
| S1 | identical single-mirror submissions | mirror-add 111 *same* → mirror-add 111 *same* | pause after the author lock | one mirror; second refused after waiting | material 111 instead of an unrecorded one |
| S2 | same link, two materials of one author | mirror-add 111 *pair* → mirror-add 112 *pair* | author lock | one mirror | — |
| S3 | opposite moves with series/group change | move 111 → (8, g31, s41) → move 201 → (7, g30, s40) | first write | both ok, counters exact | — |
| S3b | opposite author moves, same containers | move 101 7→8 → move 211 8→7 | first write | both ok, **one attempt each** (no deadlock) | containers 0/0 ("same series/group") |
| S4 | reassignment + mirror insert of a link the new author has | move 301 → 8 → mirror-add 301 *taken* | first write | refused by the current author (#900) | = A3 |
| S5 | (D21) material deleted, then mirror insert | delete 101 → mirror-add 101 | after the delete | refused, 0 mirrors, 0 `add_mirror` | — |
| S5b | mirror inserted, then the material deleted | mirror-add 101 → delete 101 | after the mirror insert | both ok, the mirror stays (D18) | — |
| S6 | series creation + delete in another series of the group | create in s40 → delete 131 (s43) | first write | both ok, one attempt each | — |
| S7 | forced deadlock, mirror insert victim | blocker author 7 … 101 ↔ mirror-add 101 | forced | retried; one mirror, two audit rows | = A5 |
| S7b | forced deadlock, single delete victim | blocker author 7 … 101 ↔ delete 101 | forced | retried; deleted once, one `del_item` | — |
| S8 | opposite mirror moves | move 910 → 112 → move 911 → 111 | first write | both ok | — |
| S9 | edit with location change + sibling move | edit 111 (location 1) → move 112 → s43 | first write | both ok | the sibling moves to series 43 of the same group |

## Phase 1B (§19.7) — `phase1b`, fixtures p1 and p1L

| Id | Original purpose | Reconstructed sequence | Expected | Difference |
|---|---|---|---|---|
| G1 | creation in the group → group delete | create in g30 → delete g30 | delete **restarts once**, covers the new material | — |
| G2 | group delete → creation in the group | delete g30 → create in g30 | creation 404 | — |
| G3 | move into the group → group delete | move 101 → g30 → delete g30 | both ok; the delete restarts once (the moved material joined after discovery) | §19.7 recorded only "ok"; the restart (attempts 2) is observed on both fixtures and is the protocol's designed behaviour |
| G4 | group delete → move into the group | delete g30 → move 101 → g30 | move refused «خطأ في المجموعة المختارة» | — |
| G5 / G6 | single delete in the group ↔ group delete | delete 121 ↔ delete g30 | both ok, one attempt each | — |
| D1 | creation in the series → detach | create in s40 → detach s40 | detach restarts once, covers it | group 30's stored count: see differences |
| D2 | detach → creation | detach s40 → create in s40 | new material group 0 | " |
| D3 | move into the series → detach | move 101 → (g30, s40) → detach | both ok | " |
| D4 | detach → move into the series/group | detach → move 101 → (g30, s40) | move refused (no deadlock) | " |
| R1 | creation → group re-arrange | create in g30 → re-arrange g30 (listed items) | weights exact; the new material not written | p1L submits all 2,002 ungrouped-series items |
| R2 | listed material moved out → re-arrange | move 121 out → re-arrange g30 | 121 not written | — |
| R3 | re-arrange → delete a listed | re-arrange g30 → delete 121 | no deadlock | — |
| R4 | creation in the series → series re-arrange | create in s40 → re-arrange s40 | weights exact | p1L: 3,003 items |
| R5 | series re-arrange → move a listed out | re-arrange s40 → move 111 out | no deadlock | — |
| R6 | delete a listed → series re-arrange | delete 111 → re-arrange s40 | no deadlock | the orphan of fixture mirror 910 (D18) allowed |
| P1 | creation → repair | create in s40 → repair author 7 | repair **restarts once** | a series-flow creation, so the repair's target set changes (a plain author-flow creation adds no container) |
| P2 | repair → creation | repair 7 → create in s40 | counters exact | author 7 / s40 / g30 counters made wrong first, so the repair writes and holds its locks |
| P3 | move 8 → 7 → repair | move 201 → (7, g30, s40) → repair 7 | restarts once | — |
| P4 / P5 | repair → delete / move | repair 7 → delete 111 / move 112 → 8 | no deadlock | counters made wrong first (as P2); P4 allows mirror 910's orphan |
| GF1 (= §19.7 F1) | forced deadlock, group delete victim | blocker g30 … 121 ↔ delete g30 | retried; one `del_group` | renamed GF1 to avoid confusion with Phase 5's F1 |

## Phase 1C (§20.7) — `phase1c`, fixtures p1 and p1L

| Id | Original purpose | Reconstructed sequence | Expected | Difference |
|---|---|---|---|---|
| U1 | creation in the series → edit | create in s40 → edit s40 → g32 | edit restarts once; the new material in g32 | group counters: see differences |
| U2 | edit → creation | edit s40 → g32 → create in s40 | new material in g32 | " |
| U3 | move into the series → edit | move 101 → (g30, s40) → edit | 101 ends in g32 | " |
| U4 | edit into a group → that group's deletion | edit s40 → g32 → delete g32 | delete restarts once; s40 detached | " |
| U5 | group deletion → edit into it | delete g32 → edit s40 → g32 | «بدون مجموعة» (group 0) | " |
| U6 | detach → edit | detach s40 → edit s40 → g32 | s40 in g32 | " |
| U7 | single deletion → edit | delete 111 → edit s40 | no deadlock | + mirror 910's orphan |
| U8 | edit → re-arrange of the group it left | edit s40 → g32 → re-arrange g30 | weights exact | " |
| V1 | mirror move vs material deletion (refused, D25) | delete 301 → move 910 → 301 | move refused (destination gone), 910 stays on 111, no `move_mirror` | the recorded pair "both orders": the destination deleted first |
| V2 | (D18) | move 910 → 301 → delete 301 | both ok; 910 stays on 301 (orphan allowed) | the other order |
| W1–W3 | sweep with a concurrent creation / move / deletion | full sweep (paused in author 7's transaction) → the operation on author 7 | every counter exact, `failed = []` | counters of author 7 / s40 / g30 made wrong first, so the sweep writes while holding them |
| W4 | sliced sweep + series edit, no stale group counts | edit s40 → g32 (paused) → sweep one author per call, resumed until complete | every series and group count exact | — |
| W5 | forced deadlock inside the sweep | blocker g30 … 111 ↔ sweep | retried; exactly **one** `repair_counts` row for author 7 (phase 1) | — |

## Phase 3 (§22.7) — `phase3`, fixture p3

| Id | Original purpose | Reconstructed sequence | Expected |
|---|---|---|---|
| FC1 | two of three members deleted at once | delete 501 → delete 502 | family 1 kept with 503 |
| FC2 | the last two members deleted at once | delete 521 → delete 522 | family 3 removed **exactly once** (one `del_family`) |
| FC3 | delete + reassignment to the deleting member's author | delete 501 → move 502 → author 7 | members [502, 503] |
| FC4 | reassign, then delete the same member | move 502 → delete 502 | serialized on L1; members [501, 503] |
| FC4b | delete, then reassign the same member | delete 502 → move 502 | move 404, writes nothing |
| FC5 | creation holding an author lock vs another family's member delete | create 7 + 20 (paused after all author locks) → delete 501 | both ok; a complete new family; family 1 [502, 503] |
| FC6 | two creations, overlapping authors | create 7 + 8 → create 9 + 8 | two disjoint complete families |
| FC7 / FC7b | forced deadlock, delete victim (author lock / member row first) | blocker author 7 (or member row of 501) … 501 ↔ delete 501 | retried; one `del_item` |
| FC8 | forced deadlock, creation victim | blocker author 8 … author 7 ↔ create 7 + 8 | retried; one family, two `add_item`, one `add_family` |
| FC9 | D28 on the real AUTO_INCREMENT (sequential) | a stale member row planted on the id the next copy will receive (read from `information_schema`); create 7 + 8; then resubmit | first refused on `additional_authors`, **nothing changed** (materials, audit, counters, the stale row); the resubmission succeeds with new ids; the stale row untouched |

## Differences that apply to several scenarios (stated, not hidden)

1. **Group counters after detach and series edit.** OLD's detach and series edit never recount the groups they move materials between, and neither does the candidate (unchanged since `8fc84f8`; §19.1, §20.3). The original §20.7 matrix checked group counters only for the sweep scenarios; the reconstruction does the same: D1–D4 assert instead that the detach changed group 30's stored count by nothing (only the first operation's own creation / move counts), U1–U8 omit that one invariant, W1–W5 check it.
2. **Fixture mirrors 910 / 911** exist so that S8 and V1 / V2 have mirrors to move; a scenario deleting 111 leaves 910 as a D18 orphan and says so.
3. **Wrong counters before the repair and sweep scenarios** (P2, P4, P5, W1–W5) make the repair actually write — with correct counters it writes nothing and holds no lock long enough to collide with; the original wording ("repair, then …") implies a repair that does work.
4. **The heavy blocker** writes its undo records from `information_schema` (no InnoDB row read), so it holds exactly its two locks; an earlier draft that read 20,000 material rows held shared locks on them and produced a lock wait instead of the deadlock (W5 on p1L) — corrected, then re-run.
5. **Not re-run: the pre-Phase-1 comparison** (`git archive` of the base, 19/34 and 28/49 recorded). It documents the old defects, not the candidate; the owner listed it as optional (`RESTORATION.md`).
