#!/usr/bin/env bash
# MariaDB only: bin/snapshot-isolation.sh on|off|show — innodb_snapshot_isolation of the harness container.
set -euo pipefail
HERE="$(cd "$(dirname "$0")/.." && pwd)"; V="${1:-show}"
[[ -f "$HERE/var/maria.json" ]] || { echo "no maria environment" >&2; exit 2; }
php "$HERE/lib/sql.php" maria query "SELECT 1 AS marker_ok" >/dev/null
case "$V" in on|off) docker exec w2a-conc-maria sh -c "mariadb -uroot -p\"\$MARIADB_ROOT_PASSWORD\" -e 'SET GLOBAL innodb_snapshot_isolation=$V'";; show) ;; *) exit 2;; esac
docker exec w2a-conc-maria sh -c 'mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" -N -e "SELECT @@GLOBAL.innodb_snapshot_isolation"'
