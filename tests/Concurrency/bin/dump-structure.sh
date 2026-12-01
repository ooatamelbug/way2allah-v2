#!/usr/bin/env bash
# Regenerates fixtures/legacy-structure.sql from a SOURCE schema — structure, routines and triggers only (--no-data),
# DEFINER and AUTO_INCREMENT values stripped. Read-only on the source. Usage:
#   bin/dump-structure.sh [container] [schema]     (defaults: mysql57 olddb — the local copy, never production)
set -euo pipefail
HERE="$(cd "$(dirname "$0")/.." && pwd)"; C="${1:-mysql57}"; SCHEMA="${2:-olddb}"
docker exec "$C" sh -c "mysqldump -uroot -p\"\$MYSQL_ROOT_PASSWORD\" --no-data --routines --skip-comments --single-transaction $SCHEMA 2>/dev/null" \
  | sed -E 's/DEFINER=`[^`]+`@`[^`]+`//g; s/ AUTO_INCREMENT=[0-9]+//' > "$HERE/fixtures/legacy-structure.sql"
grep -c "CREATE TABLE" "$HERE/fixtures/legacy-structure.sql"
