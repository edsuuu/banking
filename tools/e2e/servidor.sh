#!/bin/sh
# Servidor do teste de navegador em 127.0.0.1:4502, com banco novo a cada execução, e a página de site/ em 127.0.0.1:4505.
set -eu
cd "$(dirname "$0")/../.."

[ -f public/build/manifest.json ] || { echo "Rode npm run build antes."; exit 1; }

if [ -n "${BANKING_E2E:-}" ]; then
    folder=$BANKING_E2E
    mkdir -m 700 "$folder"
else
    folder=$(mktemp -d /tmp/banking-XXXXXX)
fi
server=
site=

cleanup() {
    [ -z "$server" ] || kill "$server" 2>/dev/null || true
    [ -z "$site" ] || kill "$site" 2>/dev/null || true
    rm -r "$folder"
}
trap cleanup EXIT
trap 'exit 143' INT TERM

APP_KEY="base64:$(openssl rand -base64 32)"
export APP_KEY APP_ENV=local APP_DEBUG=true APP_URL=http://127.0.0.1:4502 APP_LOCALE=pt_BR APP_FALLBACK_LOCALE=pt_BR
export DB_CONNECTION=sqlite DB_DATABASE="$folder/e2e.sqlite"
# O cache de quem desenvolve e o DB_URL do .env venceriam o que está aqui.
export APP_CONFIG_CACHE="$folder/config.php" APP_ROUTES_CACHE="$folder/routes.php" DB_URL=
export SESSION_DRIVER=database CACHE_STORE=database QUEUE_CONNECTION=sync MAIL_MAILER=log
export LOG_CHANNEL=stderr BCRYPT_ROUNDS=4 BANKING_SIMULATOR=true
# Sem internet de propósito: nenhum pedido sai daqui, e a abertura de conta prova que aguenta o CEP fora do ar.
export HTTPS_PROXY=http://127.0.0.1:9

touch "$DB_DATABASE"
php artisan migrate --force --quiet
[ -s "$DB_DATABASE" ] || { echo "O Laravel usou outro banco, não o temporário."; exit 1; }
# O exemplo é gravado sem a triagem, que veria uma rajada; o servidor atende com ela ligada.
export BANKING_FRAUD_SCREENING=false
php artisan db:seed --force --quiet
for file in database/seeders/Demo/*.php; do
    php artisan db:seed --force --quiet --class="Database\\Seeders\\Demo\\$(basename "$file" .php)"
done
# A cópia de que cada teste parte (tests/e2e/apoio/navegador.ts).
cp "$DB_DATABASE" "$folder/semente.sqlite"
export BANKING_FRAUD_SCREENING=true

php -q -S 127.0.0.1:4505 -t site &
site=$!
(cd public && exec php -q -S 127.0.0.1:4502 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php) &
server=$!
wait "$server"
