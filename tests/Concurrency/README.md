# Khotab concurrency harness (D35)

This harness runs real Khotab admin actions in parallel PHP processes against **disposable** MySQL 5.7 and
MariaDB 10.11.19 databases. Deterministic pauses make the processes collide at known statements. After every
scenario it checks the database invariants. The SQLite feature tests (`tests/Feature`) cannot show any of this.

It is not part of `php artisan test`: `phpunit.xml` runs only Unit, Feature and Architecture.

## Safety (fail-closed)

- **Only the disposable environment.** Every entry point (`lib/env.php`) runs only against:
  - database `w2a_conc`;
  - user `w2a_conc_user`;
  - host `127.0.0.1`;
  - a random marker token that `bin/env-up.sh` wrote both to `var/<engine>.json` and to the database's own `w2a_concurrency_marker` table.

  Production, the local `olddb`, and any development database have no such marker, so they are refused (exit code 2) before any statement. A tampered token, a config naming another database, and a missing environment are all refused; this was verified on 2026-11-29.
- **No credentials in the repository.** Passwords are generated per environment into `var/`, which is git-ignored and mode 0600. They are never printed. MySQL 5.7 root access uses the existing container's own `MYSQL_ROOT_PASSWORD`. The MariaDB container's root password is generated into `var/maria-root.pw`.
- **Local databases untouched.** The workers boot the application with `main` pointed in code at `w2a_conc`, and the default connection at an empty in-memory SQLite database. Nothing reaches `database/database.sqlite`.
- **`olddb` is only read**, and only by `bin/dump-structure.sh`: structure only, `--no-data`. The committed fixture `fixtures/legacy-structure.sql` contains no rows.
- **Cleanup removes only what the harness created.** `bin/env-down.sh` drops `w2a_conc` and `w2a_conc_user` (MySQL), or the container `w2a-conc-maria` only if it carries the label `w2a.concurrency=1` (MariaDB). It proves the marker first.

## Requirements

- Docker, PHP 8.3+ with `pdo_mysql`, Python 3.10+, `openssl`, and this project's `vendor/`.
- **MySQL 5.7:** the existing local container `mysql57`, published on `127.0.0.1:3307`. Override with `W2A_CONC_MY57_CONTAINER` and `W2A_CONC_MY57_PORT`.
- **MariaDB 10.11.19:** created by the harness from image `mariadb:10.11`, on `127.0.0.1:3311`. Override with `W2A_CONC_MARIA_TAG` and `W2A_CONC_MARIA_PORT`. `env-up` prints the server version; check that it is 10.11.19.
- Isolation: the engines' default, REPEATABLE READ.

## Running

```bash
cd tests/Concurrency
bin/env-up.sh my57                     # and/or: bin/env-up.sh maria
python3 run.py my57 phase4             # Phase 4: A1–A5, B1…B4
python3 run.py my57 corrections        # D31 (collation corpus), D32a–d (section change under the lock)
python3 run.py my57 phase5             # Phase 5: F1–F10 (family mirror insertion)
python3 run.py my57 phase6a            # Phase 6A: D36 — unsupported (4-byte) mirror links on the three insertion paths
python3 run.py my57 phase6b            # Phase 6B: X1–X11 (family bulk deletion)
python3 run.py my57 phase6c            # Phase 6C: C1–C3 (counter repair run: step equivalence, unrelated operations)
python3 run.py my57 d37                # D37: storage-compatible text fields (creation and mirror workflows)
python3 run.py my57 d39                # D39: category-index removal, rollback of a failed bulk deletion, FK / trigger alone
python3 run.py my57 phase1             # RESTORED Phase 1: S1–S9, S3b, S5b, S7b (RESTORED-SCENARIOS.md)
python3 run.py my57 phase1b            # RESTORED Phase 1B: G1–G6, D1–D4, R1–R6, P1–P5, GF1
python3 run.py my57 phase1c            # RESTORED Phase 1C: U1–U8, V1–V2, W1–W5
W2A_CONC_LARGE=1 python3 run.py my57 phase1b   # … on the large fixture p1L (~105k materials); likewise phase1c
python3 run.py my57 phase3             # RESTORED Phase 3: FC1–FC9 (FC9 = D28 on the real AUTO_INCREMENT)
python3 run.py my57 phase5 F1 F9       # selected scenarios only
python3 perf.py my57 phase5            # durations, lock hold, statements, contention (also: phase4, phase6b)
bin/snapshot-isolation.sh on           # MariaDB: then run the suites again on maria; `off` to restore
bin/env-down.sh my57                   # and/or: bin/env-down.sh maria
```

**Output.** Each scenario prints one JSON line with:
- its runs: `ok`, `error`, `attempts`, `ms`, `lock_hold_ms`, `queries`, `paused`;
- `waited` (the peak number of transactions seen in LOCK WAIT, proving the race happened) or `retried`;
- the invariants and `pass`.

The last line is the summary. Save it under `results/<phase>/<suite>-<engine>[-snapshot-on].jsonl`.

## Real HTTP (final verification §4, D38) — `http/`

```bash
cp ../../database/database.sqlite var/browser.sqlite   # once (roles / permissions; the original is never written)
php browser/seed.php maria http                       # fixture p5 + conc-super / conc-both / conc-both2
http/up.sh maria 0                                    # Apache prefork + mod_fcgid + php-cgi :18091, plain CGI :18092; repair budget 0 s
python3 http/scenarios.py maria                       # H1–H13 (H12, H14: the lock-lifetime runs, ~6 min each — name them)
W2A_CONC_HTTP_BASE=http://127.0.0.1:18092 python3 http/scenarios.py maria H1 H7 H9   # the same through plain CGI
http/down.sh
```

The lab image is `w2a-lab-fcgi:local` (`tools/download-lab/`). `http/up.sh` copies the tree into a scratch volume and
replaces only the copy's `public/index.php` with `http/front.php` (identical handling + the fail-closed marker check +
test hooks `X-Conc-Pause`, `X-Conc-Kill-Sql`, `X-Conc-Kill-Cache`, active only in the lab container).

## Migration and code-rollback rehearsal — `rehearsal/`

`python3 rehearsal/rehearse.py maria <previous-release-tree>` — the mandatory release order on the large legacy
fixture, both trees served through the HTTP lab (see the script's docstring). The previous-release tree is
`git archive 8fc84f8` with its own copy of `vendor/` and **no `.env`**.

## Layout

| Path | What |
|---|---|
| `bin/env-up.sh`, `bin/env-down.sh` | create / remove one engine's disposable environment |
| `bin/snapshot-isolation.sh` | MariaDB `innodb_snapshot_isolation` on / off / show |
| `bin/dump-structure.sh` | regenerate `fixtures/legacy-structure.sql` (read-only on the source) |
| `lib/env.php`, `lib/boot.php` | the fail-closed environment contract; the application bootstrap |
| `lib/sql.php` | `reset [p4\|p5\|p6c]` (fixtures — p6c: 313 authors with wrong counters), `query`, `blocker` (a raw transaction that holds rows) |
| `lib/worker.php` | one real admin action per process, with an optional pause after a matching statement — creations, mirror add / family mirror, delete, move, update, `bulk-review` / `bulk-execute` (Phase 6B; one-time claims through the shared file cache `var/cache-<engine>`), `sweep-step` (Phase 6C) |
| `lib/mig.php` | the migrations the harness needs (Material Family tables, admin account states) |
| `lib/conc.py` | Python helpers: processes, lock-wait observation, invariants |
| `run.py`, `perf.py` | suite runner; performance and contention |
| `scenarios/phase1.py`, `phase1b.py`, `phase1c.py`, `phase3.py` | the restored matrices (`RESTORED-SCENARIOS.md`; helpers `lib/restored.py`) |
| `scenarios/phase4.py`, `corrections.py`, `phase5.py`, `phase6a.py`, `phase6b.py`, `phase6c.py`, `d37.py`, `d39.py` | the scenario suites |
| `fixtures/production-form-triggers.sql` | the NULL-safe update triggers of production, applied by `env-up` (D39) |
| `http/`, `rehearsal/` | the real-HTTP lab and its scenarios; the migration / rollback rehearsal |
| `browser/` | headless-Chrome checks of the admin pages (see `browser/README.md`) |
| `results/` | recorded results per phase |
| `RESTORATION.md`, `RESTORED-SCENARIOS.md` | the lost scenarios and their reconstruction |

**Authorization in the workers is stubbed**; its rules are covered by the feature tests:
- `W2A_CONC_AUTH=all` (default) allows everything;
- `W2A_CONC_AUTH=video-only` simulates a moderator holding only `khotab.media_video`.

**Invariants** (`lib/conc.py: inv()`), checked after every scenario:
- `mirror` counters equal the real rows;
- no orphan mirror, beyond what a scenario's own delete leaves (D18);
- no empty family;
- no member without its family row;
- no identity mismatch;
- one audit pair per mirror;
- exact author counters;
- no author with the same link twice (the per-author duplicate rule).
