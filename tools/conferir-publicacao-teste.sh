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
# No push o CI está na main, e o git não move a branch em uso.
git checkout -q --detach
git branch -qf main HEAD

sh tools/conferir-publicacao.sh >/dev/null || { echo 'a cópia limpa devia passar'; exit 1; }
sh tools/conferir-publicacao.sh --dono >/dev/null || { echo 'a cópia limpa devia passar com --dono'; exit 1; }

# expect MOTIVO CONTEÚDO [ARQUIVO]
expect() {
    file=${3:-docs/vazamento.md}
    printf '%s\n' "$2" > "$file"
    if output=$(sh tools/conferir-publicacao.sh --dono 2>&1); then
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

# accept QUEM [--dono]: o commit do topo precisa passar.
accept() {
    output=$(sh tools/conferir-publicacao.sh ${2:-} 2>&1) || { echo "reprovou $1: $output"; exit 1; }
    git reset -q --hard main
    echo "ok: aceita $1"
}

outsider='Ana <ana''@''gmail.com>'
for flag in '' --dono; do
    GIT_COMMITTER_NAME=GitHub GIT_COMMITTER_EMAIL=noreply@github.com git commit -q --allow-empty -m 'Merge do pull request'
    accept "commit de merge do GitHub $flag" $flag
done
git commit -q --allow-empty --author="$outsider" -m ajuste
accept 'autor de fora'
git commit -q --allow-empty -m ajuste -m "Co-authored-by: $outsider"
accept 'coautor de fora'

git commit -q --allow-empty --author="$outsider" -m ajuste
expect 'autor de commit' 'nada'
git reset -q --hard main

git commit -q --allow-empty -m "ajuste pedido por $outsider"
if output=$(sh tools/conferir-publicacao.sh 2>&1) || ! echo "$output" | grep -q 'mensagem de commit'; then
    echo "e-mail no texto da mensagem devia reprovar sem --dono: $output"
    exit 1
fi
echo 'ok: reprova e-mail na mensagem sem --dono'
git reset -q --hard main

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
