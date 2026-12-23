# Protótipos do planejamento

Descartáveis. Rodados em 23/12/2026 numa pasta temporária, já apagada. Não são código do produto: a T1 os substitui por testes.

Montagem usada: cópia dos arquivos versionados em `app/`, estes scripts em `proto/` ao lado, e `proto/pg/` com `pg.mjs` e `npm install --save-exact embedded-postgres@18.7.0-beta.19`.

## 1. A base sobe para Laravel 13 e Livewire 4?

`composer.json` com `laravel/framework 13.49.0`, `livewire/livewire 4.4.13`, `livewire/flux 2.22.0`, `wire-elements/modal 4.0.0`, `laravel/fortify 1.45.0`, `laravel/tinker ^3.0`, `laravellegends/pt-br-validator 13.0.0`, sem `lucascudo/laravel-pt-br-localization`, PHP 8.4.

- `composer update`: resolveu e instalou (PHPUnit 12.5.50, Pint 1.33.0, Larastan 3.16.0).
- `php artisan migrate --seed` em SQLite: as 24 migrations passaram.
- `SmokeTest.php` (`php artisan test --filter=SmokeTest`): as 14 telas que existem hoje responderam 200 (`/`, `/login`, `/register`, `/dashboard`, `/webhooks`, `/integrations`, `/settings`, `/withdrawals`, `/links`, `/invoices`, `/customers`, `/coupons`, `/produtos`, `/produtos/novo`).

Não testado: clique nas telas em navegador, `npm run build`, MySQL.

## 2. O `WalletService` atual aguenta disputa?

`php race_wallet.php 20`: 20 processos transferem R$ 100,00 de uma carteira que só tem R$ 100,00.

```
14  falhou: QueryException ... database is locked
3   ok
3   falhou: InsufficientBalanceException
saldo origem:  -200.00
saldo destino: 300.00
```

Três transferências passaram e a origem ficou em R$ -200,00. Causa: `$wallet->lockForUpdate()` num model só monta uma consulta e não trava nada; o saldo é lido fora da transação. O motor de dinheiro precisa ser trocado; a fachada e as telas ficam.

## 3. O motor novo aguenta?

`race_ledger.php`: partida dobrada em centavos com sinal, saldo em cache protegido por `CHECK`, débito por `UPDATE ... WHERE saldo + ? >= 0` conferindo linhas afetadas, chave de idempotência em índice único, gatilho que recusa `UPDATE` e `DELETE` em lançamento. 40 processos largam juntos: todos disputam os últimos R$ 100,00, todos repetem a mesma chave (um quarto com outro valor) e cada um faz 30 transferências aleatórias, nos dois sentidos, entre 5 contas.

| Banco | Rodadas | Últimos R$ 100 | Mesma chave | Anel de 1.200 tentativas | Erros |
|---|---|---|---|---|---|
| SQLite 3.54 (WAL, `busy_timeout`, `BEGIN IMMEDIATE`) | 1 | 1 passou, 39 sem saldo | 1 aplicada, 29 repetidas, 10 recusadas por dados diferentes | total conservado | 0 |
| PostgreSQL 18.7 (`embedded-postgres` 18.7.0-beta.19, 127.0.0.1:4500) | 3 | igual | igual | total conservado | 0 |

As 12 conferências passaram em todas as rodadas: nenhuma conta de cliente negativa, soma de todos os saldos igual a zero, todo lançamento fecha em zero, saldo em cache igual à soma das partidas, saldo corrido de cada linha igual à soma até ela, `UPDATE` e `DELETE` em lançamento recusados, `CHECK` recusa saldo negativo.

Como repetir: `php race_ledger.php sqlite 40` e `./run_pg.sh 40`.

Não testado: MySQL (não há neste Mac; fica para o CI). O que muda nele: gatilho com `SIGNAL`, e a ordem "saldos em ordem crescente de conta, depois as partidas" para a chave estrangeira não gerar deadlock.
