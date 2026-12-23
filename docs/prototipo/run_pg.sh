#!/bin/sh
# Sobe o PostgreSQL de teste em 127.0.0.1:4500, roda a corrida e encerra pelo PID.
cd "$(dirname "$0")/pg" || exit 1   # pasta com pg.mjs e o embedded-postgres instalado
node pg.mjs > pg.log 2>&1 &
PG_PID=$!
trap 'kill "$PG_PID" 2>/dev/null; wait "$PG_PID" 2>/dev/null' EXIT
for attempt in $(seq 1 60); do grep -q PRONTO pg.log && break; sleep 1; done
grep -q PRONTO pg.log || { echo "PostgreSQL não subiu"; cat pg.log; exit 1; }
cd ..
for round in 1 2 3; do php race_ledger.php pgsql "${1:-40}" || exit 1; echo "--- rodada $round"; done
