# Concurrency scenarios to restore (D35) — RESTORED (final verification, 2026-11-29)

The harnesses of Phases 1, 1B, 1C and 3 lived only in a temporary session directory and were lost before Phase 4.
Their results are recorded in `docs/reports/khotab-material-family-design.md` (§18.6, §19.7, §20.7, §22.7). The
scenarios below must be **reconstructed in `scenarios/` and re-run on MySQL 5.7 and MariaDB 10.11.19 (snapshot
isolation OFF and ON) before the final release**. The Phase 1C matrix also needs its large fixture: group 30 with
5,000 materials, 3,000 of them in series 40, plus 100,000 filler materials.

Persisted and re-run in this harness so far:
- `phase4` (A1–A5, B1, B1b, B1c, B2, B2b, B2c, B3, B4);
- `corrections` (D31, D32a–d);
- `phase5` (F1–F10 with their variants).

Mark a scenario `[x]` only when it is in `scenarios/` and has passed on every configuration.

**Status (2026-11-29):** every scenario below was reconstructed (`scenarios/phase1.py`, `phase1b.py`, `phase1c.py`,
`phase3.py`; definitions, synchronization and every difference in `RESTORED-SCENARIOS.md`; the large fixture is `p1L`)
and passed on MySQL 5.7.44 and MariaDB 10.11.19 with snapshot isolation OFF and ON, small and large fixtures
(`results/final/`). The Phase 1B forced deadlock F1 is `GF1` there.

## Phase 1 (§18.6): 12 scenarios

**Single-mirror inserts**
- [x] S1: identical single-mirror submissions on the same material. Expect one mirror; the second waits, then is refused. *(A1 covers the same race on the Phase 4 code.)*
- [x] S2: the same link on two materials of one author. Expect one mirror. *(A2 is equivalent.)*

**Moves**
- [x] S3: opposite moves with a series/group change. Both succeed, counters exact.
- [x] S3b: opposite author moves within the same series/group. No deadlock, counters exact.

**Reassignment and deletion against a mirror insert**
- [x] S4: author reassignment plus a mirror insert of a link the new author already has. Refused by the current author. *(A3 is equivalent.)*
- [x] S5: single delete, then a mirror insert. D21 refusal: no mirror, no audit row. *(A4 is equivalent.)*
- [x] S5b: mirror insert, then the material deleted. The mirror remains (D18).

**Deadlocks**
- [x] S6: a series creation plus a delete in another series of the same group. No deadlock, one attempt each.
- [x] S7: forced deadlock with the mirror insert as victim. Retried; exact rows and audit. *(A5 is equivalent.)*
- [x] S7b: forced deadlock with the single delete as victim. Retried; one `del_item`.
- [x] S8: opposite mirror moves between two materials. Both succeed.

**Edit and move**
- [x] S9: an edit with a location change plus a move of a sibling. Serialized on the owners.

## Phase 1B (§19.7): 22 scenarios, small and large fixtures

**Group delete**
- [x] G1: creation in the group, then the group delete. The delete restarts once.
- [x] G2: group delete, then creation in the group. The creation gets 404.
- [x] G3: move into the group, then the group delete.
- [x] G4: group delete, then a move into the group. The move is refused.
- [x] G5: single delete in the group, then the group delete. No deadlock.
- [x] G6: group delete, then a single delete in the group. No deadlock.

**Series detach**
- [x] D1: creation in the series, then detach. The detach restarts once.
- [x] D2: detach, then creation in the series. The material gets group 0.
- [x] D3: move into the series, then detach.
- [x] D4: detach, then a move into the series/group. The move is refused, no deadlock.

**Re-arrange**
- [x] R1: creation in the group, then the group re-arrange. Weights exact.
- [x] R2: a listed material moved out, then the group re-arrange.
- [x] R3: group re-arrange, then a listed material deleted. No deadlock.
- [x] R4: creation in the series, then the series re-arrange.
- [x] R5: series re-arrange, then a listed material moved out. No deadlock.
- [x] R6: a listed material deleted, then the series re-arrange. No deadlock.

**Counter repair**
- [x] P1: creation, then repair. Restarts once; counters exact.
- [x] P2: repair, then creation.
- [x] P3: a move from author 8 to 7, then repair. Restarts once.
- [x] P4: repair, then a single delete. Counters exact, no deadlock.
- [x] P5: repair, then a move. No deadlock.

**Forced deadlock**
- [x] F1 (Phase 1B; not the Phase 5 F1): forced deadlock with the group delete as victim. Retried; one `del_group`.

## Phase 1C (§20.7): 15 scenarios, small and large fixtures

**Series edit**
- [x] U1: creation in the series, then edit (restart).
- [x] U2: edit, then creation; the new material follows the new group.
- [x] U3: a move into the series, then edit.
- [x] U4: edit into a group, then that group's deletion (restart; the series is detached).
- [x] U5: group deletion, then an edit into it («بدون مجموعة»).
- [x] U6: detach, then edit.
- [x] U7: a single deletion, then edit.
- [x] U8: edit, then a re-arrange of the group it left.

**Mirror move against material deletion**
- [x] V1: mirror move, then the material deleted. Refused (D25).
- [x] V2: the material deleted, then the mirror move. The mirror stays (D18).

**All-authors counter sweep**
- [x] W1: sweep with a concurrent creation.
- [x] W2: sweep with a concurrent move.
- [x] W3: sweep with a concurrent deletion.
- [x] W4: sliced sweep with a series edit; no stale group counts.
- [x] W5: forced deadlock inside the sweep. Retried, with exactly one audit row for the author.

## Phase 3 (§22.7): 11 family scenarios

**Deleting members**
- [x] FC1: two members of a three-member family deleted at once. The family is kept with the survivor.
- [x] FC2: the last two members deleted at once. The family is removed exactly once.

**Deletion and reassignment**
- [x] FC3: one member deleted while another is reassigned to the deleting member's author.
- [x] FC4: the same member reassigned, then deleted (serialized on L1).
- [x] FC4b: the same member deleted, then reassigned. The move gets 404 and writes nothing.

**Creation**
- [x] FC5: a creation holding an author lock while a member of another family with that author is deleted.
- [x] FC6: two creations with overlapping authors. Two disjoint, complete families.

**Forced deadlocks**
- [x] FC7: forced deadlock with the delete as victim.
- [x] FC7b: forced deadlock with the delete as victim, second variant.
- [x] FC8: forced deadlock with the creation as victim.

**D28**
- [x] FC9: D28 on the real auto-increment (sequential).

## Also before release

- [x] Re-run the `phase4`, `corrections` and `phase5` suites on the final release candidate, on every configuration.
- [ ] Check the pre-Phase-1 comparison runs (`git archive` of the base commit), if the owner wants that evidence again. *(Not re-run: optional, documents the old defects.)*
