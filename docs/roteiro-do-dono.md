# Roteiro do dono

O que só você pode fazer, na ordem.

## 1. Chave do ambiente

Gere uma chave nova em cada ambiente com `php artisan key:generate`. Não reaproveite a de um exemplo.

## 2. Conferência de publicação

`sh tools/conferir-publicacao.sh --dono` confere os arquivos e os commits que ainda não estão na `main`. O `--dono` inclui o seu nome e o e-mail de autor dos commits, que o CI não confere.

## 3. CI

São quatro jobs: `sqlite`, `telas`, `postgresql` e `mysql`. O `sqlite` e o `telas` guardam os prints e o vídeo como artefatos da corrida. O resultado está em `docs/validacao.md`.

## 4. Página

O workflow "Página" publica a pasta `site/` em `https://edsuuu.github.io/banking/` a cada mudança dela na `main`.

## 5. Segurança do repositório

Em Settings, Code security, ligue **Private vulnerability reporting**. Sem isso o link do `SECURITY.md` não abre.

## 6. Decisões que esperam você

1. **Nome.** A tela diz FinPay e o repositório é `banking`.
2. **Carteira antiga.** O saldo de `wallet_transactions` não é importado. Se algum ambiente tem saldo real, avise antes de atualizar.
3. **Apagar o legado.** A lista está em `docs/decisoes.md`, em "Colunas e tabelas existentes". Só apague com uma cópia do banco guardada.
4. **Google.** Preencha `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` e `GOOGLE_REDIRECT_URI` e teste entrar, criar conta e confirmar identidade. Só foi testado com respostas falsas.
5. **E-mail no cadastro.** Hoje ninguém confirma o e-mail por mensagem. Veja a pendência 9 de `docs/decisoes.md`.

## 7. Se for pôr no ar para outras pessoas

- `APP_ENV=production`, `APP_DEBUG=false` e `BANKING_SIMULATOR=false`.
- `php artisan schedule:work` ou o cron do Laravel, para a rotina do dia rodar de hora em hora.
- HTTPS na frente.

Com o simulador desligado, ninguém consegue depositar: não há ligação com o mundo de fora.
