#!/bin/sh
# Sobe um PostgreSQL só para a corrida em 127.0.0.1:4501, roda a suíte e desfaz tudo.
set -eu
cd "$(dirname "$0")/../.."

[ -d tools/pg/node_modules/embedded-postgres ] || npm ci --prefix tools/pg

export DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=4501 DB_DATABASE=banking DB_USERNAME=banking
DB_PASSWORD=$(openssl rand -hex 16)
export DB_PASSWORD

folder=$(mktemp -d /tmp/banking-XXXXXX)
node tools/pg/pg.mjs "$folder/data" > "$folder/pg.log" 2>&1 &
postgres=$!

cleanup() {
    kill "$postgres" 2>/dev/null || true
    wait "$postgres" 2>/dev/null || true
    rm -r "$folder"
}
trap cleanup EXIT
trap 'exit 130' INT TERM

attempts=0
until grep -q PRONTO "$folder/pg.log"; do
    attempts=$((attempts + 1))
    if [ "$attempts" -gt 60 ] || ! kill -0 "$postgres" 2>/dev/null; then
        echo "O PostgreSQL não subiu:"
        cat "$folder/pg.log"
        exit 1
    fi
    sleep 1
done

vendor/bin/phpunit --testsuite Corrida --testdox
vendor/bin/phpunit tests/Feature/Ledger/LedgerServiceTest.php
