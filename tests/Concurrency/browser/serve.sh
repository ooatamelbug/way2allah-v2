#!/usr/bin/env bash
# Browser-verification server on 127.0.0.1:8099. `main` = the disposable w2a_conc of <engine> (marker checked first);
# the default connection = a scratch COPY of database/database.sqlite in var/ (admin roles and permissions — the
# original is never written). Usage: browser/serve.sh my57 [demo]   (demo = W2A_CONC_DEMO_DENY_AUDIO_MIRRORS=1)
set -euo pipefail
HERE="$(cd "$(dirname "$0")/.." && pwd)"; ROOT="$(cd "$HERE/../.." && pwd)"; ENGINE="${1:-my57}"
php "$HERE/lib/sql.php" "$ENGINE" query "SELECT 1 AS marker_ok" >/dev/null
[[ -f "$HERE/var/browser.sqlite" ]] || cp "$ROOT/database/database.sqlite" "$HERE/var/browser.sqlite"
PORT="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["port"])' "$HERE/var/$ENGINE.json")"
export APP_ENV=local DB_CONNECTION=sqlite DB_DATABASE="$HERE/var/browser.sqlite" DB_MAIN_HOST=127.0.0.1 DB_MAIN_PORT="$PORT" \
  DB_MAIN_DATABASE=w2a_conc DB_MAIN_USERNAME=w2a_conc_user DB_MAIN_PASSWORD="$(cat "$HERE/var/$ENGINE.pw")" ADMIN_AUDIT_LEGACY_COMPATIBILITY_WRITES=false
[[ "${2:-}" == demo ]] && export W2A_CONC_DEMO_DENY_AUDIO_MIRRORS=1
cd "$ROOT" && exec php -S 127.0.0.1:8099 -t public "$HERE/browser/router.php"
