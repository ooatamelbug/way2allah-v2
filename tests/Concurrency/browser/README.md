# Browser verification (headless Chrome over the DevTools protocol)

This needs Google Chrome (`/usr/bin/google-chrome`) and Node 22 (`--experimental-websocket`). No npm packages are used.

```bash
cd tests/Concurrency
bin/env-up.sh my57                        # once
browser/serve.sh my57 demo &              # 127.0.0.1:8099 — main = w2a_conc (marker checked); default = var/browser.sqlite
php browser/seed.php my57 phase5          # reset to fixture p5 + admins conc-both / conc-video (password in var/, 0600)
W2A_CHROME_PROFILE=/tmp/w2a-chrome node --experimental-websocket browser/phase5.mjs ../../docs/reports/khotab-material-family-phase5-browser
php browser/seed.php my57 phase4          # Phase 4: admins conc-browser / conc-nomirror
node --experimental-websocket browser/phase4.mjs <outDir>
php browser/seed.php my57 phase5          # Phase 6B (bulk deletion) uses the Phase 5 fixture, server in demo mode
node --experimental-websocket browser/phase6b.mjs ../../docs/reports/khotab-material-family-phase6-browser/bulk-deletion
KHOTAB_REPAIR_SWEEP_BUDGET=1 browser/serve.sh my57 &   # Phase 6C: a 1 s step budget, so the run takes several requests
php browser/seed.php my57 phase6c
KHOTAB_REPAIR_SWEEP_BUDGET=1 node --experimental-websocket browser/phase6c.mjs ../../docs/reports/khotab-material-family-phase6-browser/counter-repair
```

`KHOTAB_REPAIR_SWEEP_BUDGET` is overridden only for the test server; the application default (25 s) is unchanged.

- **Default connection.** `serve.sh` copies `database/database.sqlite` once to `var/browser.sqlite`, which holds the roles and permissions. The original is never written.
- **Demo restriction.** `demo` sets `W2A_CONC_DEMO_DENY_AUDIO_MIRRORS=1`, and `router.php` then adds one restriction to the authorizer: no new mirror (`khotab.addmirror`) and no family bulk deletion (`khotab.delitem` on a member's section) on audio materials. This shows the panel's "visible but not modifiable" state (D7). The application's own permission model never produces that state, because `khotab.addmirror` is not section-scoped.
- **No archive.org lookup.** The natural archive.org lookup of the creation forms («التالي») is not exercised; it would reach out to archive.org. It stays on the mandatory pre-release browser checklist.
- **Output.** Each script writes its screenshots and `browser-results.json` to the output directory.
