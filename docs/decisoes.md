# banking: decisões

As decisões de arquitetura, com alternativa e motivo, estão em `docs/arquitetura.md`, seção 7 (D1 a D15). As de cada tarefa vão em `docs/decisoes/T<n>.md`. Aqui fica o que o pedido do dono manda listar.

## Colunas e tabelas existentes

Nenhuma coluna existente é alterada ou apagada nesta rodada. As migrations novas só acrescentam.

Ficam no banco, sem uso pelo código novo, à espera do dono:

| O quê | Por que ficou sem uso |
|---|---|
| Tabela `wallet_transactions` | Lançamento simples em decimal; o extrato passa a sair de `ledger_entries` |
| `wallets.available_balance`, `wallets.pending_balance` | Já não eram escritas; o saldo vem do livro-caixa |
| `withdrawal_requests.transaction_id` | Apontava para `wallet_transactions`; entra `ledger_transaction_id` |
| `wallet_holds.amount`, `withdrawal_requests.amount` | Decimais e obrigatórias: continuam preenchidas a partir de `amount_cents`, que é a verdade |

## Onde o pedido do dono vence a `style-edsu`

- Migrations novas: a skill manda perguntar; o pedido já autorizou.
- Commits: a skill manda pedir autorização; o pedido autoriza commits locais na `feat/core-banking`. Push, PR e merge continuam proibidos.
- Testes unitários e de corrida: a skill manda perguntar; o pedido exige a prova com processos simultâneos.

## Pendências para o dono

1. Push, PR, merge, GitHub Pages e a primeira execução do CI (é ela que prova o MySQL).
2. Autorizar apagar o que está na tabela acima.
3. Conferir a licença do `livewire/flux` antes de publicar.
4. Decidir o nome público: a tela diz FinPay, o repositório é `banking`.
5. Trocar a `APP_KEY` de qualquer ambiente que tenha usado a que estava no `.env.example`.
