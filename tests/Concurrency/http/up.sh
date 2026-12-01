#!/usr/bin/env bash
# HTTP concurrency lab (final verification §4): the candidate served by Apache prefork + mod_fcgid + php-cgi
# (127.0.0.1:18091) and Apache + plain CGI, one php-cgi per request (127.0.0.1:18092) — the production execution model
# (cPanel: Apache, PHP as CGI/FastCGI under the account user) — from the existing lab image w2a-lab-fcgi:local
# (tools/download-lab/). `main` = the disposable w2a_conc of <engine> (marker checked on every request, front.php);
# the default connection = a copy of var/browser.sqlite (roles and permissions; seed with browser/seed.php first).
# Usage: http/up.sh my57|maria [budget-seconds]     Teardown: http/down.sh
# W2A_CONC_HTTP_SRC: serve another application tree instead of this candidate (the migration / rollback rehearsal
# serves the previous release, a `git archive` of 8fc84f8 with its own vendor/); the harness front controller is the same.
set -euo pipefail
ENGINE="${1:-}"; BUDGET="${2:-25}"
HERE="$(cd "$(dirname "$0")/.." && pwd)"; ROOT="$(cd "$HERE/../.." && pwd)"; VAR="$HERE/var"; APP="$VAR/http/app"
SRC="${W2A_CONC_HTTP_SRC:-$ROOT}"; [[ -f "$SRC/artisan" && -d "$SRC/vendor" ]] || { echo "refusing: $SRC is not an application tree" >&2; exit 2; }
[[ "$ENGINE" == my57 || "$ENGINE" == maria ]] || { echo "usage: $0 my57|maria [budget]" >&2; exit 2; }
[[ -f "$VAR/$ENGINE.json" && -f "$VAR/browser.sqlite" ]] || { echo "refusing: run bin/env-up.sh $ENGINE and browser/seed.php first" >&2; exit 2; }
docker ps -a --format '{{.Names}}' | grep -qx w2a-conc-http && { echo "refusing: w2a-conc-http exists — run http/down.sh" >&2; exit 2; }
php "$HERE/lib/sql.php" "$ENGINE" query "SELECT 1 AS marker_ok" >/dev/null   # fail closed before anything else
TOKEN="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["token"])' "$VAR/$ENGINE.json")"
docker network inspect w2a-conc-net >/dev/null 2>&1 || docker network create --label w2a.concurrency=1 w2a-conc-net >/dev/null
if [[ "$ENGINE" == maria ]]; then
  docker network connect w2a-conc-net w2a-conc-maria 2>/dev/null || true; DBHOST=w2a-conc-maria; DBPORT=3306; EXTRA=()
else
  DBHOST=host.docker.internal; DBPORT="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["port"])' "$VAR/$ENGINE.json")"; EXTRA=(--add-host host.docker.internal:host-gateway)
fi

umask 077; rm -rf "$VAR/http"; mkdir -p "$APP"
rsync -a --exclude .git --exclude node_modules --exclude 'storage/' --exclude '.env*' --exclude 'tests/Concurrency/var/' \
  --exclude 'database/database.sqlite' --exclude 'docs/' "$SRC/" "$APP/"
mkdir -p "$APP"/storage/{app/public,app/lab-media,framework/{cache/data,sessions,views},logs}
cp "$HERE/http/front.php" "$APP/public/index.php"            # the copy only (see front.php)
cp "$VAR/browser.sqlite" "$APP/database/http.sqlite"
{
  echo "APP_NAME=Way2AllahHttpLab"; echo "APP_ENV=production"; echo "APP_DEBUG=false"
  echo "APP_KEY=base64:$(openssl rand -base64 32)"; echo "APP_URL=http://127.0.0.1:18091"
  echo "LOG_CHANNEL=single"; echo "LOG_LEVEL=warning"
  echo "DB_CONNECTION=sqlite"; echo "DB_DATABASE=/app/database/http.sqlite"
  echo "DB_MAIN_HOST=$DBHOST"; echo "DB_MAIN_PORT=$DBPORT"; echo "DB_MAIN_DATABASE=w2a_conc"; echo "DB_MAIN_USERNAME=w2a_conc_user"
  echo "DB_MAIN_PASSWORD=$(cat "$VAR/$ENGINE.pw")"
  echo "CACHE_STORE=file"; echo "SESSION_DRIVER=file"; echo "QUEUE_CONNECTION=sync"; echo "MAIL_MAILER=log"
  echo "ADMIN_AUDIT_LEGACY_COMPATIBILITY_WRITES=false"; echo "KHOTAB_REPAIR_SWEEP_BUDGET=$BUDGET"
  # public/media is a symlink to the legacy project's media tree, absent from the copy: the lab's own directory instead
  echo "KHOTAB_MEDIA_ROOT=/app/storage/app/lab-media"
} > "$APP/.env"

docker volume create --label w2a.concurrency=1 w2a-conc-http-app >/dev/null
docker run -d --name w2a-conc-http --label w2a.concurrency=1 --network w2a-conc-net "${EXTRA[@]}" --memory=3g --cpus=3 \
  -p 127.0.0.1:18091:8081 -p 127.0.0.1:18092:8082 -e LAB_MAX_WORKERS=40 -e LAB_FCGID_OUTPUT_BUFFER=0 \
  -v w2a-conc-http-app:/app w2a-lab-fcgi:local >/dev/null
docker cp "$APP/." w2a-conc-http:/app/ >/dev/null
docker exec w2a-conc-http sh -c "mkdir -p /etc/w2a-conc && printf '%s\n' '$TOKEN' > /etc/w2a-conc/marker && touch /etc/w2a-conc/hooks && chmod 644 /etc/w2a-conc/marker && chown -R w2a:w2a /app"
for _ in $(seq 1 30); do curl -fsS -o /dev/null http://127.0.0.1:18091/admincp && break; sleep 1; done
echo "http lab ready: fcgid http://127.0.0.1:18091  cgi http://127.0.0.1:18092  (engine $ENGINE, budget ${BUDGET}s, tree $SRC)"
