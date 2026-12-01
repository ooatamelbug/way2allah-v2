#!/usr/bin/env bash
# Creates the disposable concurrency environment of one engine (D35). Usage: bin/env-up.sh my57|maria
#
#   my57  — a database `w2a_conc` and a user `w2a_conc_user` inside the EXISTING local MySQL 5.7 container
#           ($W2A_CONC_MY57_CONTAINER, default `mysql57`, published on 127.0.0.1:${W2A_CONC_MY57_PORT:-3307}); root access
#           uses that container's own MYSQL_ROOT_PASSWORD — nothing is stored or printed.
#   maria — a NEW container `w2a-conc-maria` (mariadb:${W2A_CONC_MARIA_TAG:-10.11}, verified 10.11.19, label w2a.concurrency=1) on
#           127.0.0.1:${W2A_CONC_MARIA_PORT:-3311}; its random root password is kept in var/maria-root.pw (0600).
#
# The legacy structure comes from fixtures/legacy-structure.sql (structure, routines and triggers only — no data).
# A random token is written to var/<engine>.json and to the database's `w2a_concurrency_marker` table: every harness
# entry point refuses to run unless both match (lib/env.php). Refuses if the environment already exists.
set -euo pipefail
ENGINE="${1:-}"; HERE="$(cd "$(dirname "$0")/.." && pwd)"; VAR="$HERE/var"
[[ "$ENGINE" == my57 || "$ENGINE" == maria ]] || { echo "usage: $0 my57|maria" >&2; exit 2; }
[[ -e "$VAR/$ENGINE.json" ]] && { echo "refusing: $VAR/$ENGINE.json exists — run bin/env-down.sh $ENGINE first" >&2; exit 2; }
mkdir -p "$VAR"; chmod 700 "$VAR"; umask 077
PW="$(openssl rand -hex 20)"; TOKEN="$(openssl rand -hex 24)"

if [[ "$ENGINE" == my57 ]]; then
  C="${W2A_CONC_MY57_CONTAINER:-mysql57}"; PORT="${W2A_CONC_MY57_PORT:-3307}"
  run_sql() { docker exec -i "$C" sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$@" 2>/dev/null' sh "$@"; }
  if echo "SHOW DATABASES LIKE 'w2a_conc'" | run_sql -N | grep -qx w2a_conc; then echo "refusing: database w2a_conc already exists in $C" >&2; exit 2; fi
else
  C=w2a-conc-maria; PORT="${W2A_CONC_MARIA_PORT:-3311}"
  if docker ps -a --format '{{.Names}}' | grep -qx "$C"; then echo "refusing: container $C already exists" >&2; exit 2; fi
  openssl rand -hex 20 > "$VAR/maria-root.pw"
  docker run -d --name "$C" --label w2a.concurrency=1 -p "127.0.0.1:$PORT:3306" -e MARIADB_ROOT_PASSWORD="$(cat "$VAR/maria-root.pw")" \
    "mariadb:${W2A_CONC_MARIA_TAG:-10.11}" >/dev/null
  run_sql() { docker exec -i "$C" sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$@"' sh "$@"; }
  for _ in $(seq 1 90); do echo "select 1" | run_sql >/dev/null 2>&1 && break; sleep 1; done
fi

run_sql <<SQL
CREATE DATABASE w2a_conc CHARACTER SET utf8 COLLATE utf8_unicode_ci;
CREATE USER 'w2a_conc_user'@'%' IDENTIFIED BY '$PW';
GRANT ALL PRIVILEGES ON w2a_conc.* TO 'w2a_conc_user'@'%';
GRANT PROCESS ON *.* TO 'w2a_conc_user'@'%';
SQL
run_sql w2a_conc < "$HERE/fixtures/legacy-structure.sql"
run_sql w2a_conc < "$HERE/fixtures/production-form-triggers.sql"   # NULL-safe update triggers, as production (D39)
echo "CREATE TABLE w2a_concurrency_marker (token CHAR(48) NOT NULL) ENGINE=InnoDB; INSERT INTO w2a_concurrency_marker VALUES ('$TOKEN');" | run_sql w2a_conc

printf '%s\n' "$PW" > "$VAR/$ENGINE.pw"
printf '{"engine":"%s","host":"127.0.0.1","port":%s,"database":"w2a_conc","user":"w2a_conc_user","token":"%s","container":"%s","created":"%s"}\n' \
  "$ENGINE" "$PORT" "$TOKEN" "$C" "$(date -u +%FT%TZ)" > "$VAR/$ENGINE.json"
php "$HERE/lib/mig.php" "$ENGINE"
php "$HERE/lib/sql.php" "$ENGINE" query "SELECT VERSION() AS version, @@GLOBAL.transaction_isolation AS isolation, COUNT(*) AS tables FROM information_schema.tables WHERE table_schema = 'w2a_conc'" 2>/dev/null \
  || php "$HERE/lib/sql.php" "$ENGINE" query "SELECT VERSION() AS version, @@GLOBAL.tx_isolation AS isolation, COUNT(*) AS tables FROM information_schema.tables WHERE table_schema = 'w2a_conc'"
echo "ready: $ENGINE"
