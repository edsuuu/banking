#!/bin/sh
# Prova que conferir-publicacao.sh reprova cada tipo de vazamento, numa cópia descartável do repositório.
set -eu
cd "$(dirname "$0")/.."

folder=$(mktemp -d /tmp/banking-XXXXXX)
trap 'rm -rf "$folder"' EXIT
trap 'exit 130' INT TERM
git clone -q . "$folder/copia"
cd "$folder/copia"
git config user.name teste
git config user.email teste@example.com
git branch -qf main HEAD

sh tools/conferir-publicacao.sh >/dev/null || { echo 'a cópia limpa devia passar'; exit 1; }

# expect MOTIVO CONTEÚDO [ARQUIVO]
expect() {
    file=${3:-docs/vazamento.md}
    printf '%s\n' "$2" > "$file"
    if output=$(sh tools/conferir-publicacao.sh 2>&1); then
        echo "passou com $1"
        exit 1
    fi
    echo "$output" | grep -q "$1" || { echo "reprovou por outro motivo: $output"; exit 1; }
    rm "$file"
    echo "ok: reprova $1"
}

key=$(openssl rand -base64 32)
expect 'caminho da máquina' "abra /Us""ers/fulano/projeto"
expect 'e-mail de verdade' 'fulano''@''gmail.com'
expect 'segredo' "gh""p_$(openssl rand -hex 18)"
expect 'segredo' "-----BEGIN RSA PRIV""ATE KEY-----"
expect 'chave do aplicativo' "APP_K""EY=base64:$key"
expect 'chave do aplicativo' "APP_K""EY=segredo"
expect 'chave do aplicativo' "<env name=\"APP_K""EY\" value=\"base64:$key\"/>"
expect 'não pode ser versionado' 'APP_NAME=Banking' .env.testing
expect 'YAML inválido' 'jobs: [' .github/workflows/quebrado.yml
if name=$(id -F 2>/dev/null); then
    expect 'nome do dono' "feito por $name"
fi

git commit -q --allow-empty -m "ajuste em /Us""ers/fulano"
expect 'mensagem de commit' 'nada'
git reset -q --hard main

printf '%s\n' "APP_K""EY=base64:$key" > docs/some.md
git add docs/some.md
git commit -qm entra
git rm -q docs/some.md
git commit -qm sai
expect 'linha acrescentada' 'nada'
git reset -q --hard main

sh tools/conferir-publicacao.sh
