#!/usr/bin/env bash
# Removes only what http/up.sh created (each carries the label w2a.concurrency=1), and the scratch copy in var/http.
set -uo pipefail
HERE="$(cd "$(dirname "$0")/.." && pwd)"
[[ "$(docker inspect -f '{{index .Config.Labels "w2a.concurrency"}}' w2a-conc-http 2>/dev/null)" == 1 ]] && docker rm -f w2a-conc-http >/dev/null
[[ "$(docker volume inspect -f '{{index .Labels "w2a.concurrency"}}' w2a-conc-http-app 2>/dev/null)" == 1 ]] && docker volume rm w2a-conc-http-app >/dev/null
docker network disconnect w2a-conc-net w2a-conc-maria 2>/dev/null || true
[[ "$(docker network inspect -f '{{index .Labels "w2a.concurrency"}}' w2a-conc-net 2>/dev/null)" == 1 ]] && docker network rm w2a-conc-net >/dev/null
rm -rf "$HERE/var/http"
echo "http lab removed"
