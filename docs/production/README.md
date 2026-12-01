# Production Baseline and Deployment History

This folder records what production **is**, release by release, so a deployment is compared against the **last approved baseline** instead of repeating every unchanged infrastructure investigation by hand.

## Contents

| File | Purpose |
|---|---|
| [`baseline/2026-12-01-post-deployment-baseline.md`](baseline/2026-12-01-post-deployment-baseline.md) | **Current approved baseline** (after the Khotab Material Family + GRX release, deployed 2026-12-01): what changed, what was verified on production, and what was not re-observed |
| [`baseline/2026-11-30-production-baseline.md`](baseline/2026-11-30-production-baseline.md) | Historical, the pre-deployment baseline: server, PHP, Laravel, cache and sessions, database settings, schema evidence, data observations, writers, backups |
| [`known-issues.md`](known-issues.md) | Known issues, accepted limitations and deferred investigations, with their origin |
| [`release-history.md`](release-history.md) | Every production release: scope, kit location, status and record |
| [`releases/2026-11-30-khotab-family-grx.md`](releases/2026-11-30-khotab-family-grx.md) | Release record (**deployed 2026-12-01**): expected vs actual, deployment timeline, backups, production smoke tests, deferred production write tests, monitoring |
| [`baseline-tooling-design.md`](baseline-tooling-design.md) | Design of future read-only baseline collection and drift comparison (not implemented) |

## Evidence classes (used in every file)

| Tag | Meaning |
|---|---|
| **[PROD date]** | Confirmed production fact, observed read-only on that date (owner-run inspection) |
| **[OWNER]** | Owner-confirmed operational decision or statement, not independently proven |
| **[LOCAL]** | Local verification evidence (disposable databases, lab, tests); production may differ |
| **[PENDING]** | Not yet confirmed; must not be presented as fact |
| **[HIST]** | Historical observation; true when recorded, may have changed since |

## Workflow per release

1. **Before preparing a release:** read the current baseline and `known-issues.md`. Only facts the release **depends on** and that may have changed need re-checking.
2. **Static facts** (OS, PHP and Laravel versions, handler, limits, cache and session drivers, DB version and settings, schema, indexes, triggers) are taken from the baseline. They are re-collected when the baseline is older than the release's risk tolerance, or when drift is suspected (see `baseline-tooling-design.md`).
3. **Dynamic checks are always refreshed** on deployment day: backup freshness, disk capacity, server load, database connections, long transactions and lock waits, recent writes, the error log.
4. **Each release gets a record** in `releases/`, holding:
   - the expected changes (files, schema, configuration);
   - the pre-deployment snapshot (the gates);
   - a post-deployment snapshot;
   - an expected-vs-actual table.
5. **Deployment record:** from this release onward it lives in the release record under `releases/`. The kit's `deployment-manifest.md` stays as shipped, so its checksum in `deployment-checksums.sha256` remains valid.
6. **After a successful deployment:** a new baseline file is created by copying the previous one and applying the actual changes, and `release-history.md` and this README point to it. Older baselines stay unchanged as history.

## Rules

- No passwords, tokens, keys, complete `.env` files, connection strings with credentials, or personal records. Paths, versions, settings, table and index names, and counts are fine.
- Production is never modified to collect a baseline. Every collection command is read-only.
- A fact without a date and an evidence class is not baseline material.
