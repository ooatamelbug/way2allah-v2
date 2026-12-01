# Release history

Kits live beside the project in `/mnt/Projects/Php/pure/way2allah-migration/`. Each kit's `deployment-manifest.md` is the authoritative procedure. For releases up to 2026-11-26 it also holds the owner's deployment record; from 2026-11-30 onward the record is in `releases/`, and the kit stays as shipped.

| Date | Release | Code base → result | Scope | Schema | Kit | Status |
|---|---|---|---|---|---|---|
| 2026-11-19 | Laravel release 2026-11-19 | `a31fda7` → working tree | Download suspend, download telemetry and monitoring, administrator management, feedback F01–F10, owner fixes of 2026-11-17/18 (197 app files + 1 `public_html` file) | see kit | `release-2026-11-19/` | DEPLOYED [HIST] |
| 2026-11-26 | Khotab multi-author creation | → `8fc84f8` contents (19 files: 5 new, 14 replaced) | Multi-author material creation | none | `release-2026-11-26-khotab-multi-author/` | DEPLOYED and smoke tested 2026-11-26 [OWNER] |
| **2026-12-01** (prepared 2026-11-30) | **Khotab Material Family + GRX export fixes** | `8fc84f8` → `8fc84f8` + 69 files (35 new incl. 1 migration, 34 replaced, 0 deleted); uncommitted locally | Family, lock protocol, mirrors at creation, family bulk deletion, resumable counter repair, D37/D38; GRX ADR-01 to 04 | +2 tables (`khotab_material_families`, `khotab_material_family_members`); migration batch 8; 13/13 Ran | `release-2026-11-30-khotab-family-grx/` | **DEPLOYED 2026-12-01** by the owner; non-destructive production smoke tests **passed**; production **write tests deferred** (owner declined artificial data). Not fully production-functionally verified [PROD 2026-12-01] |

Release records: [`releases/2026-11-30-khotab-family-grx.md`](releases/2026-11-30-khotab-family-grx.md). The earlier releases are recorded in their kits only.

Current baseline after the last release: [`baseline/2026-12-01-post-deployment-baseline.md`](baseline/2026-12-01-post-deployment-baseline.md).
