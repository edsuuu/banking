#!/bin/sh
# Confere se o repositório pode ir a público: arquivos que não podem faltar, YAML, links e nenhum vazamento
# em arquivo ou em commit que ainda não está na main. Não altera nada.
# Com --dono confere também o nome do dono e o e-mail de autor dos commits: é o que o dono roda antes do push.
# Sem ele o autor fica de fora, porque quem contribui assina o commit com o próprio nome e e-mail.
set -eu
case ${1:-} in
    '' | --dono) mode=${1:-} ;;
    *) echo 'uso: sh tools/conferir-publicacao.sh [--dono]' >&2; exit 2 ;;
esac
cd "$(dirname "$0")/.."

# Em arquivo e não em variável: depois de um pipe, o sh roda a função em outro processo e a contagem se perde.
folder=$(mktemp -d /tmp/banking-XXXXXX)
trap 'rm -r "$folder"' EXIT
trap 'exit 130' INT TERM
fail() {
    echo "REPROVADO: $1" | tee -a "$folder/failures" >&2
}

for file in README.md README.en.md LICENSE NOTICE CONTRIBUTING.md CODE_OF_CONDUCT.md SECURITY.md \
    .github/PULL_REQUEST_TEMPLATE.md .github/ISSUE_TEMPLATE/bug.yml .github/ISSUE_TEMPLATE/ideia.yml \
    .github/ISSUE_TEMPLATE/config.yml .github/workflows/ci.yml .github/workflows/pages.yml \
    docs/primeiras-tarefas.md docs/roteiro-do-dono.md site/index.html site/assets/extrato.json site/assets/jornada.mp4; do
    [ -s "$file" ] || fail "falta $file"
done

for file in .github/workflows/*.yml .github/ISSUE_TEMPLATE/*.yml; do
    ruby -ryaml -e 'YAML.load(File.read(ARGV[0]), aliases: true)' "$file" 2>/dev/null ||
        ruby -ryaml -e 'YAML.load(File.read(ARGV[0]))' "$file" || fail "YAML inválido em $file"
done
if grep -nE 'uses:' .github/workflows/*.yml | grep -vE '@[0-9a-f]{40}( |$)'; then
    fail 'ação do CI sem SHA fixo'
fi

for file in README.md README.en.md CONTRIBUTING.md SECURITY.md; do
    for link in $(grep -oE '\]\([^)#]+' "$file" | sed 's/](//'); do
        case $link in
            http*) ;;
            *) [ -e "$link" ] || fail "$file aponta para $link, que não existe" ;;
        esac
    done
done
if grep -nE '(src|srcset|poster)="(https?:)?//|<link[^>]*href="(https?:)?//' site/index.html || grep -nE "(url\(['\"]?|@import ['\"]?)(https?:)?//" site/*.css; then
    fail 'a página pede recurso de outro servidor'
fi

# Os padrões são montados em pedaços para este arquivo não se acusar.
path_pattern='(/Us''ers/|/ho''me/|[A-Z]:\\Us''ers\\)[A-Za-z0-9]'
secret_pattern='-----BEGIN [A-Z ]*PRIV''ATE KEY|AK''IA[0-9A-Z]{16}|gh[opsu]_[A-Za-z0-9]{30}|github_''pat_[A-Za-z0-9]|sk_''live_|xox[abp]-[0-9]|AI''za[0-9A-Za-z_-]{30}|GOC''SPX-[A-Za-z0-9]'
# APP_KEY com valor: base64 em qualquer sintaxe, NOME=valor, ou "NOME": "valor".
key_pattern="APP_K""EY.{0,20}base64:[A-Za-z0-9+/]|APP_K""EY=[\"']?[A-Za-z0-9+/]{2,}([^A-Za-z0-9+/:]|\$)|APP_K""EY[\"']?[[:space:]]*(:|=>)[[:space:]]*[\"']?[A-Za-z0-9+/]{16}"
mail_pattern='[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}'
mail_allowed='^seu@email\.com\.br$|@([a-z0-9-]+\.)*example\.(com|org|net)(\.br)?$|@users\.noreply\.github\.com$|^noreply@github\.com$'

# O nome do dono vem do próprio Mac, para não ficar escrito aqui.
owner_pattern=
if [ -z "$mode" ]; then
    echo 'aviso: sem --dono, o nome do dono e o autor dos commits não são conferidos'
elif full_name=$(id -F 2>/dev/null) && [ -n "$full_name" ]; then
    owner_pattern="$(id -un)|$full_name|$(echo "$full_name" | cut -d' ' -f1)"
else
    echo 'aviso: fora do Mac do dono, o nome dele não é conferido'
fi

# scan LUGAR: lê o texto da entrada e reprova o que achar. Só diz onde, sem repetir o segredo na tela.
scan() {
    text=$(LC_ALL=C grep -aoE "$path_pattern|$secret_pattern|$key_pattern|$mail_pattern" || true)
    if [ -n "$text" ]; then
        ! echo "$text" | LC_ALL=C grep -aqE "$path_pattern" || fail "caminho da máquina em $1"
        ! echo "$text" | LC_ALL=C grep -aqE -e "$secret_pattern" || fail "segredo em $1"
        ! echo "$text" | LC_ALL=C grep -aqE "$key_pattern" || fail "chave do aplicativo preenchida em $1"
        ! echo "$text" | LC_ALL=C grep -aoE "$mail_pattern" | grep -aqivE "$mail_allowed" || fail "e-mail de verdade em $1"
    fi
}

files() {
    git ls-files --cached --others --exclude-standard
}

# Uma passada só separa os suspeitos, e cada um deles passa pela conferência completa. Em imagem e vídeo procura só o caminho.
suspects=$(
    files | tr '\n' '\0' | LC_ALL=C xargs -0 grep -IlE "$path_pattern|$secret_pattern|$key_pattern|$mail_pattern" 2>/dev/null || true
    files | grep -E '\.(png|jpg|mp4|woff2|ico)$' | tr '\n' '\0' | LC_ALL=C xargs -0 grep -alE "$path_pattern" 2>/dev/null || true
)
IFS='
'
for file in $suspects; do
    case $file in
        # E-mails que os autores dos pacotes e das fontes publicaram.
        *.lock | *package-lock.json | *-OFL.txt) LC_ALL=C grep -avE "$mail_pattern" "$file" | scan "$file" ;;
        # Em imagem, vídeo e fonte, uma sequência qualquer de bytes parece e-mail.
        *.png | *.jpg | *.mp4 | *.woff2 | *.ico) LC_ALL=C sed 's/@/ /g' "$file" | scan "$file" ;;
        *) scan "$file" < "$file" ;;
    esac
done
unset IFS
if [ -n "$owner_pattern" ]; then
    named=$(files | tr '\n' '\0' | LC_ALL=C xargs -0 grep -ailE "$owner_pattern" 2>/dev/null || true)
    [ -z "$named" ] || fail "nome do dono em $named"
fi
for file in $(files | grep -E '(^|/)\.env' || true); do
    case $file in
        *.example) ;;
        *) fail "$file não pode ser versionado" ;;
    esac
    if grep -nE '^[A-Z_]*(PASSWORD|SECRET|SECRET_ACCESS_KEY|TOKEN)=["'\'']?[^"'\''[:space:]]' "$file" | cut -d= -f1 | grep .; then
        fail "$file traz senha ou segredo"
    fi
done

# O que entrou e saiu num commit continua público.
if git rev-parse -q --verify main >/dev/null; then
    base=main
else
    base=origin/main
fi
if [ -n "$(git rev-list "$base..HEAD" 2>/dev/null || true)" ]; then
    if [ -n "$mode" ]; then
        git log "$base..HEAD" --format='%an %ae %cn %ce' | scan 'autor de commit'
    fi
    # Coautor e assinatura também são identidade de quem contribui.
    git log "$base..HEAD" --format=%B | LC_ALL=C grep -aivE '^(co-authored-by|signed-off-by): ' | scan 'mensagem de commit'
    added="$folder/added"
    git log "$base..HEAD" -p --format= -- . ':!*.lock' ':!*package-lock.json' ':!*-OFL.txt' | grep -a '^+' > "$added" || true
    scan 'linha acrescentada por um commit' < "$added"
    if [ -n "$owner_pattern" ]; then
        ! git log "$base..HEAD" --format='%an %ae %B' | LC_ALL=C grep -aqiE "$owner_pattern" || fail 'nome do dono em mensagem de commit'
        ! LC_ALL=C grep -aqiE "$owner_pattern" "$added" || fail 'nome do dono em linha acrescentada por um commit'
    fi
fi

[ ! -s "$folder/failures" ] || exit 1
echo "Aprovado: $(files | wc -l | tr -d ' ') arquivos e $(git rev-list --count "$base..HEAD" 2>/dev/null || echo 0) commits conferidos."
