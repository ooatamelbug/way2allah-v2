#!/usr/bin/env bash
# Removes ONLY what bin/env-up.sh created for one engine, after proving it is that environment (the marker token).
#   my57  — DROP DATABASE w2a_conc and DROP USER w2a_conc_user in the existing container (the container is kept).
#   maria — removes the container w2a-conc-maria, only if it carries the label w2a.concurrency=1.
# Then deletes var/<engine>.* (and var/maria-root.pw). Usage: bin/env-down.sh my57|maria
set -euo pipefail
ENGINE="${1:-}"; HERE="$(cd "$(dirname "$0")/.." && pwd)"; VAR="$HERE/var"
[[ "$ENGINE" == my57 || "$ENGINE" == maria ]] || { echo "usage: $0 my57|maria" >&2; exit 2; }
[[ -f "$VAR/$ENGINE.json" ]] || { echo "nothing to remove: no $VAR/$ENGINE.json" >&2; exit 0; }
php "$HERE/lib/sql.php" "$ENGINE" query "SELECT 1 AS marker_ok" >/dev/null   # refuses (exit 2) unless the marker matches
C="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1]))["container"])' "$VAR/$ENGINE.json")"
if [[ "$ENGINE" == my57 ]]; then
  docker exec -i "$C" sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" 2>/dev/null' <<'SQL'
DROP DATABASE w2a_conc;
DROP USER 'w2a_conc_user'@'%';
SQL
else
  [[ "$C" == w2a-conc-maria && "$(docker inspect -f '{{ index .Config.Labels "w2a.concurrency" }}' "$C")" == 1 ]] \
    || { echo "refusing: $C is not the harness container" >&2; exit 2; }
  docker rm -f "$C" >/dev/null
  rm -f "$VAR/maria-root.pw"
fi
rm -f "$VAR/$ENGINE.json" "$VAR/$ENGINE.pw"
echo "removed: $ENGINE"
