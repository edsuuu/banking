# banking: decisões

As decisões de arquitetura, com alternativa e motivo, estão em `docs/arquitetura.md`, seção 7 (D1 a D26). As de cada tarefa vão em `docs/decisoes/T<n>.md`, e as da v2 em `docs/decisoes/V<n>.md`. Aqui fica o que o pedido do dono manda listar.

## Colunas e tabelas existentes

Nenhuma coluna existente é alterada ou apagada nesta rodada. As migrations novas só acrescentam, com uma exceção: a `2026_12_23_000003` regrava CPF, CNPJ e celular com a mesma máscara e cria índice único em `users.document` e `users.phone`. Se achar cadastro repetido, para sem alterar nada e diz os ids.

Ficam no banco, sem uso pelo código novo, à espera do dono:

| O quê | Por que ficou sem uso |
|---|---|
| Tabela `wallet_transactions` | Lançamento simples em decimal; o extrato passa a sair de `ledger_entries` |
| `wallets.available_balance`, `wallets.pending_balance` | Já não eram escritas; o saldo vem do livro-caixa |
| `withdrawal_requests.transaction_id` | Apontava para `wallet_transactions`; entra `ledger_transaction_id` |
| `wallet_holds.amount`, `withdrawal_requests.amount` | Decimais e obrigatórias: continuam preenchidas a partir de `amount_cents`, que é a verdade |

### Migrations da v2

Só acrescentam. Nenhuma coluna que já existia muda.

| Migration | O que cria | Para quê |
|---|---|---|
| `2026_12_26_000001_add_role_to_users` | `users.role`, com `customer` para quem já existe | Separar quem trabalha no banco de quem tem conta |
| `2026_12_26_000002_create_audit_trail_tables` | `audit_events`, `audit_head` e os gatilhos que recusam `UPDATE` e `DELETE` | Trilha de auditoria encadeada |
| `2026_12_26_000003_create_account_blocks_tables` | `account_blocks`, `account_block_holds` | Bloqueio de conta e as retenções de cada um |
| `2026_12_26_000004_create_cards_tables` | `cards`, `card_purchases`, `card_invoices`, `card_invoice_items`, `card_refunds`, quatro tipos de lançamento e os gatilhos que recusam `UPDATE` e `DELETE` nas linhas de fatura | Cartão de crédito simulado |
| `2026_12_26_000005_create_fraud_reviews_table` | `fraud_reviews` | O que a triagem segurou ou recusou, com a decisão do operador |
| `2026_12_26_000006_create_pix_med_cases_table` | `pix_med_cases` | Pix contestado por golpe, da abertura ao resultado |
| `2026_12_26_000007_create_card_disputes_table` | `card_disputes` e três tipos de lançamento | Compra contestada, com o crédito provisório e o resultado |

## Onde o pedido do dono vence a `style-edsu`

- Migrations novas: a skill manda perguntar; o pedido já autorizou.
- Commits: a skill manda pedir autorização; o pedido autoriza commits locais na `feat/core-banking`. Push, PR e merge continuam proibidos.
- Testes unitários e de corrida: a skill manda perguntar; o pedido exige a prova com processos simultâneos.

## Pendências para o dono

O passo a passo está em `docs/roteiro-do-dono.md`.

1. Feito: a v1 está na `main` e a página no ar. O CI roda com SQLite, MySQL e PostgreSQL (`docs/validacao.md`).
2. Autorizar apagar o que está na tabela acima.
3. Resolvida: a origem de `lang/pt_BR*`, que era esta pendência, foi resolvida na T8: os textos foram reescritos.
4. Decidir o nome público: a tela diz FinPay, o repositório é `banking`.
5. Gerar uma `APP_KEY` própria em cada ambiente.
6. Avisar se algum ambiente tem saldo real na carteira antiga: a v1 não importa.
7. Testar o login e a confirmação pelo Google com credenciais reais.
8. Conferir uma decisão tomada sem você: trocar senha ou 2FA agora pede confirmação de 15 minutos, como o dinheiro. Com as 3 h de antes, quem pegasse a sessão aberta contornava o critério 17. Abrir Configurações continua com 3 h (`docs/decisoes/T2.md`, T2.12).
9. Decidir se o cadastro passa a confirmar o e-mail por mensagem.

## Revisão do plano (23/12/2026)

O plano foi reprovado com 12 pontos. Todos procedem e foram corrigidos em `docs/objetivo.md`, `docs/arquitetura.md` e `docs/plano.md`. Nenhum ponto foi rejeitado por inteiro; o que foi rejeitado são alternativas de correção, listadas abaixo com o motivo.

Conferido no código e na máquina antes de corrigir: a lista fixa de `PersistentMiddleware` no Livewire 4.4.13, sem `RequirePassword`; `email:dns,rfc` em `app/Livewire/Auth/Register.php`; `dig +short MX example.com` devolvendo `0 .`; `POST /user/confirm-sudo-2fa` sem limite em `routes/web.php`; `googleCallback` gravando a confirmação; a imagem de terceiro em `welcome.blade.php`; BrasilAPI com 10 s e ViaCEP sem tempo limite no `AddressService`; `calculateAvailableBalance()` somando todos os créditos; `ffmpeg` 8.1.2 na máquina. Não repetido aqui, aceito pela evidência da revisão: o POST 200 sem confirmação, a execução do componente de registro e a falha do `recordVideo`.

| # | Ponto | O que mudou | Rejeitado, e por quê |
|---|---|---|---|
| 1 | Senha recente, conta aberta e simulador só na rota | Conferência no servidor, dentro da ação: `RecentConfirmation` obrigatório nos serviços de saída, contas do cliente só depois da abertura, `simulator()` em cada ação de simulador. "Há pouco" são 15 minutos. Testes pela chamada da ação na T2, repetidos na T4, T5 e T6, e matriz na T7 (D16, D17) | `Livewire::addPersistentMiddleware`: vale para a tela inteira e não para a ação, responde com redirecionamento a um pedido do Livewire e não cobre o simulador, que não tem rota |
| 2 | Regras do consórcio não fecham | Contemplação enquanto o fundo cobrir, encerramento com regra para atraso, falta e sobra, e teste do grupo até o fim em quatro casos (D18, D19) | Só a assembleia final contemplando o resto: fecharia a conta, mas deixaria o dinheiro parado no fundo por meses. Repartir o lance em proporção, com regra de centavo: o lance em parcelas inteiras reparte pelos componentes exatos das parcelas e não deixa sobra |
| 3 | Registro recusa `@example.com` e depende de internet | `email:rfc` na T1, com teste de registro sem rede (D24) | Nada |
| 4 | "Sem pedido a terceiros" era falso | Busca de CEP declarada como exceção, opcional, com 3 s de limite; `Http::preventStrayRequests()` em todo teste; `welcome.blade.php` e a imagem de fora do layout de visitante na T3. A conferência achou outra chamada do mesmo tipo, a lista de bancos do saque, que passa a ser local (D26) | Nada |
| 5 | `bank:import-legacy` mal definido | Cortado da v1 e listado nos limites conhecidos e nas pendências (D21) | Manter o comando definindo a divisão entre `customer`, `held` e `pending`: só o `wallet:test` creditava a carteira antiga, então é regra e teste para um dado que provavelmente não existe |
| 6 | Vídeo "sem baixar navegador" era falso | Quadros da página montados com o `ffmpeg` da máquina, provado com um vídeo curto na T3 (D22) | `npx playwright install ffmpeg`: baixa binário para fora da pasta do projeto |
| 7 | Renegociação sem contabilidade | Pernas de aceite, parcela, cumprimento e quebra com exemplo que zera; ordem de abatimento fixada; valor pago por parcela nas colunas `paid_*_cents`; renegociação na mesma tarefa do empréstimo, em opus (D20, D25) | Nada |
| 8 | Devolução de Pix contradiz a regra de repetição | Ordem única, `post` antes do `UPDATE` condicional, escrita na seção 4 e no fluxo; teste da devolução repetida na T4 | Nada |
| 9 | Subida para Livewire 4 conferida só por 200 | Teste de navegador na T1 clicando no que já existia; o critério 4 cita os cliques | Nada |
| 10 | `.env.testing` contra a conferência de publicação | Chave gerada na hora; não existe `.env.testing`; o script reprova qualquer `APP_KEY` preenchida (D23) | Liberar no script uma chave de teste declarada: exceção em conferência de segredo é o que deixa passar a chave errada |
| 11 | T1 grande demais | Dividida em T1 (base, subida de versão, livro-caixa, corrida) e T2 (abertura, extrato, transferência, saque, simulador, rotina do dia) | Ficar com dez tarefas: o limite é 9. Empréstimo e renegociação viraram uma tarefa só, com duas entregas (D25) |
| 12 | Confirmação por 2FA sem limite; texto errado sobre o Google | 5 tentativas por minuto por usuário na confirmação por 2FA e por senha, com teste na T2; o cenário do Google foi corrigido | Registrar por que a confirmação pelo Google deixaria de valer: ela continua valendo, como o `googleCallback` já faz |

## Onde o plano estava errado

- **Quebra do acordo.** O exemplo cobrava R$ 820,00 porque somava a mora do período inteiro sobre a dívida cheia e não abatia os juros do acordo. Cada pagamento abate na data em que foi feito, e o exemplo dá R$ 817,60. A seção 6 da arquitetura foi refeita (T5.12 em `docs/decisoes/T5.md`).
- **Encerramento do consórcio.** O plano completava restituição com o fundo de reserva, uso que a Resolução BCB 285/2023 não prevê, e deixava dar lance na última assembleia, quando não há parcela a vencer. As restituições saem primeiro, do fundo comum, e a última assembleia só tem sorteio (`docs/decisoes/T6.md`).
- **Mora do empréstimo.** O plano somava a mora todo dia, e o arredondamento diário mudava o total. Ela é sempre o total desde o vencimento (T5.2).

## Código existente que muda fora do livro-caixa

O pedido manda aproveitar o que funciona. Estas mudanças em código que já existia são as menores possíveis, e cada tarefa as detalha em `docs/decisoes/T<n>.md`:

| Arquivo | Mudança | Tarefa |
|---|---|---|
| `app/Livewire/Auth/Register.php` | `email:dns,rfc` vira `email:rfc` | T1 |
| `app/Services/Integration/BrasilAPIService.php` | Lista de bancos local; tempo limite na busca de CEP | T1, T2 |
| `app/Services/AddressService.php` | Tempo limite na ViaCEP; a busca inteira cabe em 3 s | T2 |
| `routes/web.php` | Limite de tentativas em `/user/confirm-sudo-2fa` | T2 |
| `app/Providers/FortifyServiceProvider.php` | Limite de tentativas na confirmação de senha | T2 |
| `config/fortify.php`, `app/Actions/Fortify/UpdateUser*` | Rotas de trocar e-mail e senha do pacote, sem uso na tela, desligadas: davam a volta na confirmação de identidade | T2 |
| `app/Services/Wallet/**`, `app/Livewire/Withdrawals/{Index,Form}.php`, `app/Console/Commands/WalletTestCommand.php` | Reescritos sobre o livro-caixa | T2 |
| `Login`, `Register`, `AuthController`, `bootstrap/app.php` | Quem entra cai em `/conta` | T2 |
| `GlobalModal`, `Settings/Security/{Password,TwoFactor}`, `config/auth.php` | Lista fixa de modais; trocar senha ou 2FA confere a confirmação de 15 minutos dentro da ação | T2 |
| `Register`, `Settings/{Profile,Business}` | Documento e celular com uma forma só de gravar | T2 |
| `resources/views/banking/welcome.blade.php`, `resources/views/layouts/**` | Sem fonte, script ou imagem de outro servidor | T3 |
| Telas da loja | Cabem no celular, só por CSS; as seis que são desenho sem dado avisam isso no topo; e-mails de exemplo em `@example.com` | T3 |
| `app/Services/Wallet/Operations/TransferService.php` | Transferência entre pessoas, das 20h às 6h, segue o limite noturno | T4 |
| `app/Livewire/Receipt/Show.php`, `app/Services/Wallet/Queries/ReceiptService.php` | No Pix, o comprovante mostra documento e instituição no lugar de agência e conta | T4 |
