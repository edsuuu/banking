# banking: arquitetura

Leia antes `docs/objetivo.md`. Os números medidos aqui vêm de `docs/prototipo/README.md`.

## 1. O que existe e o que se faz com cada parte

Conferido na branch `feat/core-banking` (mesmo commit da `main`), em 23/12/2026.

| Parte | Estado | Destino |
|---|---|---|
| Login, registro, Google, 2FA, sessões, confirmação de senha (Fortify) | Funciona. A confirmação por senha e por 2FA não tem limite de tentativas. O registro valida o e-mail com `email:dns`, que recusa `@example.com` e depende de internet | Fica. A confirmação recente (senha, 2FA ou conta Google) passa a ser conferida dentro de cada saída de dinheiro, com limite de tentativas (T2). O registro passa a `email:rfc` (T1) |
| `Business` (titular, PF ou PJ) e `User` | Funciona | Fica. O titular da conta é o `Business`, como hoje |
| `Wallet` (uma por `Business`) | Funciona como cadastro | Fica e vira a conta: ganha agência, número e data de abertura por migration que só acrescenta |
| `WalletService` e as cinco interfaces | A fachada serve; o motor perde dinheiro | A fachada e os nomes ficam. O motor de baixo é trocado pelo livro-caixa (decisão D2) |
| `wallet_transactions` (lançamento simples, decimal) | Substituída | Para de ser escrita. Fica no banco; apagar depende do dono |
| `wallet_holds` (saldo retido) | Serve como registro | Fica, com `amount_cents` e o lançamento ligado |
| `withdrawal_requests`, `bank_accounts` e as telas de Saques | Funcionam | Ficam. A retenção e a baixa passam pelo livro-caixa |
| Tabelas de apoio (`transaction_types`, `transaction_statuses`, `hold_statuses`, `withdrawal_methods`) | Funcionam | Ficam. Cada fase acrescenta os tipos dela em `transaction_types` |
| Webhooks (cadastro, eventos, logs) | Só telas; nada dispara | Ficam como estão. Disparo fica fora da v1 |
| Loja: produtos, categorias, cupons, links, cobranças, clientes, planos | Telas | Ficam como estão |
| Layout | Sem menu no celular (o cabeçalho móvel está comentado); fontes, ícones e uma máscara vêm de CDN; a tela inicial e a de visitante carregam imagem de servidor de terceiro | Refeito na T3, mantendo nome, azul e Plus Jakarta Sans; as imagens passam a ser do projeto |
| `.env.example` | Traz `APP_KEY` preenchida e senha `root` | Esvaziados na T1 |
| Seed | E-mails em domínio que pode ser de terceiro, CPF zerado | Trocados por dados inventados em `@example.com` |
| Busca de CEP (`AddressService`: BrasilAPI, depois ViaCEP) | Funciona com internet; espera até 10 s na primeira e sem limite na segunda | Fica como ajuda opcional na abertura, com limite de 3 s somando os dois serviços (T2) |
| Lista de bancos no cadastro da conta bancária do saque (`BrasilAPIService::getBanks`) | Funciona com internet: busca na BrasilAPI a cada 24 horas | Passa a vir de `config/banks.php`, uma lista curta e versionada, sem rede (T1, D26) |
| Testes | Só os dois de exemplo | Suíte nova |
| CI, licença, `docs/`, `site/` | Não existem | T8 |

## 2. Stack

| Peça | Hoje | v1 | Motivo |
|---|---|---|---|
| PHP | `^8.2` | 8.4 (`config.platform.php` 8.4.0) | É o que há na máquina e o que o Laravel 13 pede |
| Laravel | 12.48 | 13.49.0 | "Laravel e Livewire atuais" (D1) |
| Livewire | 3.7 | 4.4.13 | Idem |
| Flux | 2.11 | Sai na T3 | Nenhuma tela usa |
| wire-elements/modal | 3.0 | 4.0.0 | A série 3 para no Livewire 3 |
| Fortify | 1.33 | 1.45.0 | Última da série |
| laravel/tinker | `^2.10` | `^3.0` | A série 2 para no Laravel 12 |
| pt-br-validator | 12.2 | 13.0.0 | A série 12 para no Laravel 12 |
| lucascudo/laravel-pt-br-localization | 3.0 | Sai | GPL-3.0 num projeto MIT; os arquivos de `lang/` já estão publicados |
| Testes | PHPUnit 11 | PHPUnit 12.5.50 | Já é a ferramenta do projeto; Pest seria dependência nova |
| Qualidade | Pint | Pint 1.33.0 e Larastan 3.16.0 | Só no código do banco; a loja entra por baseline, sem reformatar |
| Front | Tailwind 4, Vite 7 | Os mesmos, com versão travada | Funcionam |
| Fontes | Google Fonts por CDN | `@fontsource` (Fraunces, Plus Jakarta Sans, IBM Plex Mono), empacotadas pelo Vite | OFL, sem pedido a terceiro |
| Ícones | Material Symbols por CDN | O mesmo conjunto, servido pelo projeto (`@material-symbols/font-400`, Apache-2.0) | Um conjunto só, sem CDN |
| QR | | `bacon/bacon-qr-code` 3.1.1 | Já vem com o Fortify |
| Navegador de teste | | Playwright com o Chrome instalado (`channel: 'chrome'`), versão exata fixada na T1 | e2e e prints sem baixar navegador |
| Vídeo | | Quadros da página capturados pelo Playwright e montados com o `ffmpeg` que já está na máquina (8.1.2) | O `recordVideo` do Playwright exige o ffmpeg próprio dele, que é download para fora da pasta do projeto (D22). O `ffmpeg` é ferramenta de quem grava a mídia, não dependência do produto |
| Banco | MySQL no `.env.example` | SQLite em desenvolvimento (WAL, `busy_timeout`, `transaction_mode` IMMEDIATE); PostgreSQL 18 e MySQL 8.4 no CI; PostgreSQL 18.7 local só para a corrida (`embedded-postgres` 18.7.0-beta.19 em `tools/pg/`) | Pedido do dono |

`jenssegers/agent` (sem versão desde 2020) continua: resolve com o Laravel 13 e a tela de sessões usa. O script de máscara do Alpine por CDN sai: o Livewire já traz o plugin.

Portas, só em `127.0.0.1`: 4500 aplicação em desenvolvimento, 4501 PostgreSQL da corrida, 4502 servidor do teste de navegador, 4504 Vite, 4505 servidor estático de `site/`. As outras, até 4509, ficam livres.

## 3. Módulos

```
app/Domain/            PHP puro, sem framework, sem banco, sem relógio
  Money                centavos inteiros; lê "1.234,56", escreve "R$ 1.234,56"
  Ledger/Posting       pernas de um lançamento; recusa soma diferente de zero
  Accounts/AccountNumber   número e dígito verificador
  Accounts/HolderFormat    forma única de gravar documento e celular do titular
  Pix/{PixKey,BrCode,EndToEndId}
  Loans/{AmortizationSchedule,IofCalculator,LateCharges,EffectiveCost}
  Consortium/{QuotaPlan,AssemblyDraw,BidRanking}
  Debts/AgreementQuote
  Cards/InstallmentPlan    parcelas da compra e a ordem em que o estorno as abate
  Fraud/FraudAssessment    pontos de cada regra e a decisão: libera, segura ou recusa

app/Services/          regra com banco; cada operação é uma classe ou um método
  Ledger/{LedgerService,LedgerAudit}     único lugar que escreve no livro-caixa
  Bank/BusinessDate                      data contábil
  Bank/RecentConfirmation                prova de identidade confirmada há pouco; os serviços de saída exigem
  Accounts/OpenAccount
  Wallet/...                             fachada existente, agora sobre o Ledger
  Pix/  Loans/  Consortium/  Debts/  Cards/
  Fraud/{FraudScreening,FraudReviewService}   triagem antes do lançamento e decisão do operador
  Pix/PixMedService                      Pix contestado por golpe
  Cards/CardDisputeService               compra contestada, do crédito provisório à decisão
  Wallet/Queries/RefundHistoryService    a tela Reembolsos, lida das cinco tabelas que já existem
  Bank/HealthReport                      os números da tela Saúde

app/Livewire/<Area>/   telas: Account, Statement, Transfer, Pix, Loans, Consortium, Debts, Cards, Simulator, Parameters
app/Livewire/Concerns/MovesMoney   conta do usuário, confirmação recente e trava do simulador (seção 9)
app/Console/Commands/  bank:audit, bank:run-day
app/Logging/CountErrors   erros do dia por canal, para a tela Saúde
app/Logging/HideDatabaseValues   tira do log os valores do comando que falhou
app/Listeners/         cada fase escuta BusinessDayStarted
routes/bank/*.php      um arquivo por fase, carregados pelo web.php
config/{banking,pix,loans,consortium,debts,cards,fraud}.php   parâmetros com fonte
```

Regra de dependência: `Domain` não conhece nada; `Services` conhecem `Domain` e Eloquent; `Livewire` e `Console` conhecem `Services`. Tela não fala com `LedgerService` direto: fala com o serviço da operação.

Interface nova só com segunda implementação real. As cinco interfaces da carteira ficam porque já existem.

## 4. O livro-caixa

### Tabelas

| Tabela | Colunas que importam | Garantia no banco |
|---|---|---|
| `ledger_accounts` | `code` único, `kind`, `wallet_id` nulo nas contas internas, `allow_negative`, `balance_cents` | `CHECK (allow_negative = 1 OR balance_cents >= 0)` |
| `ledger_transactions` | `idempotency_key` única, `kind` (código de `transaction_types`), `fingerprint`, `business_date`, `reverses_id`, `metadata` | Gatilho recusa `UPDATE` e `DELETE` |
| `ledger_entries` | `ledger_transaction_id`, `ledger_account_id`, `amount_cents` com sinal, `balance_after_cents`, `memo` | `CHECK (amount_cents <> 0)`; gatilho recusa `UPDATE` e `DELETE` |

`amount_cents` positivo é crédito na conta, negativo é débito. Um lançamento fecha quando a soma das pernas é zero. A tela mostra Débito e Crédito em colunas; o sinal é detalhe do armazenamento.

As três tabelas nascem por SQL escrito à mão, com tipos que os três bancos aceitam, porque o Blueprint não cria `CHECK`. Os gatilhos têm uma versão por banco (`RAISE(ABORT)`, função `plpgsql`, `SIGNAL`).

### Plano de contas

| Código | Natureza | Pode ficar negativa |
|---|---|---|
| `customer:{wallet}` | Depósito à vista do cliente | Não |
| `held:{wallet}` | Valor retido do cliente (saque em processamento, lance) | Não |
| `pending:{wallet}` | Saldo a liberar (o "pendente" que a carteira já tinha) | Não |
| `settlement` | Conta de liquidação: o mundo de fora | Sim |
| `loans_receivable` | Empréstimos a receber | Sim |
| `interest_income`, `late_fee_income`, `admin_fee_income` | Receitas | Sim |
| `iof_payable` | IOF a recolher | Sim |
| `agreements_receivable` | Acordos de renegociação a receber | Sim |
| `discounts_granted` | Descontos de acordo | Sim |
| `consortium_fund:{group}`, `consortium_reserve:{group}` | Fundo comum e fundo de reserva | Não |
| `consortium_receivable:{group}` | Adiantamento do banco ao grupo, pela cota contemplada que parou de pagar | Sim |
| `card_receivable:{card}` | O que a pessoa deve no cartão. Positiva é crédito dela | Sim |
| `disputes_provisional` | Crédito provisório das compras contestadas ainda sem decisão | Sim |
| `dispute_losses` | O que o banco pagou por não decidir no prazo | Sim |

Conta interna nasce por `firstOrCreate` no primeiro uso. As contas do cliente (`customer`, `held`, `pending`) só nascem na abertura da conta: sem elas o `LedgerService` recusa com `AccountNotOpen`, e é isso que impede mover dinheiro de quem não abriu conta, venha o pedido de onde vier. Como tudo é crédito positivo, a soma de todos os saldos é sempre zero: é a conferência mais barata do `bank:audit`.

### Como um lançamento entra

`LedgerService::post(chave, tipo, pernas, memo, metadados)`:

1. Recusa chave vazia, perna zero e soma diferente de zero, antes de tocar o banco.
2. Abre transação e trava as contas do lançamento, uma por vez, as de cliente antes das do banco e cada grupo em ordem crescente de id. Só depois insere `ledger_transactions`. A chave repetida bate no índice único.
3. Para cada conta, na mesma ordem: `UPDATE ledger_accounts SET balance_cents = balance_cents + ? WHERE id = ? AND (allow_negative = 1 OR balance_cents + ? BETWEEN 0 AND 999999999999999)`. Zero linhas afetadas é saldo insuficiente, no débito, ou conta acima do saldo máximo, no crédito: desfaz tudo.
4. Lê o saldo novo e insere a partida com `balance_after_cents`.
5. Se a chave já existia: compara a impressão digital do pedido. Igual, devolve o lançamento original marcado como repetido. Diferente, lança `IdempotencyConflict`.

A ordem dos passos 2 e 3 (contas, chave, saldos e partidas) existe para o MySQL. Quem repete a chave espera na conta, e não no índice: ali, quando o primeiro desfaz, os que esperavam se travam entre si (T7.16). Saldos antes das partidas porque a chave estrangeira da partida pega trava compartilhada na conta, e dois processos nessa situação se travam. Quem faz mais de um lançamento na mesma transação (aceite de acordo e assembleia) trava antes as contas de cliente, para manter essa ordem do começo ao fim. As contas do banco sem dono nascem na primeira abertura de conta, e não no meio de um pagamento. A transação tenta até 3 vezes em caso de deadlock.

### Operação com registro próprio

Pix, parcela, lance e acordo têm tabela própria. O serviço abre uma transação, chama `post` primeiro e só depois grava o resto. Se `post` devolver "repetido", o serviço carrega o registro pelo `ledger_transaction_id` e devolve, sem fazer mais nada. Qualquer falha depois do `post` desfaz o lançamento junto.

A ordem é sempre esta: `post`, parar se vier repetido, e só então o `UPDATE` condicional do registro (limite do Pix, `refunded_cents`, estado da parcela). `UPDATE` com zero linhas afetadas lança exceção e desfaz a transação inteira. Fazer o `UPDATE` antes conta duas vezes o pedido repetido: num Pix de R$ 100,00, a mesma devolução de R$ 40,00 enviada duas vezes marcaria R$ 80,00 devolvidos com um lançamento só.

### Uma regra para todo estado

Toda decisão que depende de estado é um `UPDATE` condicional seguido da conferência de linhas afetadas. Nunca ler, decidir no PHP e gravar. `lockForUpdate()` não é garantia: no SQLite não existe, e o código atual mostra o que acontece.

| O que protege | Forma |
|---|---|
| Saldo | `WHERE balance_cents + ? BETWEEN 0 AND 999999999999999` |
| Limite do Pix | `UPDATE pix_limit_usages SET used_cents = used_cents + ? WHERE ... AND used_cents + ? <= ?` |
| Devolução | `UPDATE pix_payments SET refunded_cents = refunded_cents + ? WHERE id = ? AND refunded_cents + ? <= amount_cents` |
| Parcela paga uma vez | `UPDATE ... SET status = 'paid' WHERE id = ? AND status IN ('open','overdue')` |
| Última cota | `UPDATE consortium_quotas SET wallet_id = ? WHERE id = ? AND wallet_id IS NULL` |
| Saque, acordo, assembleia | Troca de estado com o estado anterior no `WHERE`; assembleia também com índice único `(group_id, number)` |

### Chave de idempotência

- Na tela: o componente gera um UUID no `mount()`, em propriedade travada, e troca depois do sucesso. Clique duplo e reenvio levam a mesma chave. O serviço prefixa com a conta.
- No sistema: chave determinística, como `loan-installment:{id}:payment`, `agreement:{id}:break`, `assembly:{group}:{number}:draw`.

## 5. Dados novos

Só migrations que acrescentam. Nenhuma coluna existente é alterada ou apagada (D4).

| Fase | Tabelas |
|---|---|
| Livro-caixa (T1) | `ledger_accounts`, `ledger_transactions`, `ledger_entries` |
| Conta (T2) | `wallets` ganha `branch`, `number` único e `opened_at`; `wallet_holds` ganha `amount_cents` e `ledger_transaction_id`; `withdrawal_requests` ganha `amount_cents` e `ledger_transaction_id`; `bank_settings` |
| Pix (T4) | `pix_keys` (`key` única), `pix_payments` (`e2e_id` único, direção, contraparte, `amount_cents`, `refunded_cents`, `txid`), `pix_refunds`, `pix_limits` (limites e aumento pendente com `effective_at`), `pix_limit_usages` (conta, dia, período, `used_cents`) |
| Empréstimo (T5) | `loans`, `loan_installments` (amortização, juros, multa e mora em colunas próprias, mais `paid_amortization_cents`, `paid_interest_cents` e `paid_charges_cents`) |
| Renegociação (T5) | `debt_agreements` (valores e validade da proposta, `discount_cents`, tolerância, estado, data e motivo da quebra), `debt_agreement_loan_installment` (parcelas do empréstimo cobertas), `debt_agreement_installments` (`principal_cents`, `interest_cents`) |
| Consórcio (T6) | `consortium_groups`, `consortium_quotas` (titular, assembleia e forma da contemplação), `consortium_installments` (fundo comum, reserva e taxa em colunas próprias, e se foi paga por saldo ou por lance), `consortium_assemblies` (único `(group_id, number)`, semente e ordem do sorteio), `consortium_bids` |
| Operação (v2, fase 1) | `users` ganha `role`; `audit_events` e `audit_head`; `account_blocks` e `account_block_holds` |
| Cartão (v2, fase 2) | `cards` (`last4`, `limit_cents`, `used_cents`), `card_purchases` (estado, motivo da recusa, `returned_cents`), `card_invoices` (única por cartão e número), `card_invoice_items` (uma linha por parcela, estorno, pagamento ou crédito; só acréscimo), `card_refunds` |
| Antifraude (v2, fase 3) | `fraud_reviews` (única por conta e chave do pedido; `payload`, `score`, `hits`, estado, `wallet_hold_id`, `expires_on`, `result_transaction_id`) |
| Pix contestado (v2, fase 3) | `pix_med_cases` (um por Pix; protocolo, situação, relato, `account_block_id`, estado, `analysis_due_on`, `refunded_cents`, `pix_refund_id`) |
| Compra contestada (v2, fase 4) | `card_disputes` (uma por compra; protocolo, motivo, relato, `amount_cents`, estado, `due_on`, `provisional_transaction_id`, `result_transaction_id`) |

Dinheiro sempre em coluna `*_cents` inteira. Taxa sempre inteira, em partes por milhão (`*_ppm`): 2,9% ao mês é 29.000; 0,0082% ao dia é 82. Potência do Price sai do `bcmath`, com arredondamento para o centavo num lugar só.

As colunas decimais antigas que não aceitam nulo (`wallet_holds.amount`, `withdrawal_requests.amount`) continuam preenchidas a partir dos centavos, por conversão de texto exata, num método do `Money`. A verdade é `amount_cents`.

## 6. Fluxos

**Abrir conta.** Registro (existe; o e-mail passa a ser validado só pelo formato, `email:rfc`, porque `email:dns` recusa `@example.com` e depende de internet) → tela de abertura confere nome, documento, celular e endereço → aceite → `UPDATE wallets SET opened_at, branch, number WHERE id = ? AND opened_at IS NULL` e, na mesma transação, nascem as contas `customer`, `held` e `pending` da carteira. O número é o id da carteira com zeros à esquerda mais dígito de módulo 11: único sem disputa. A busca de CEP do `AddressService` é ajuda opcional, com 3 segundos de limite somando os dois serviços: se falhar, a tela avisa, os campos de endereço continuam editáveis e a conta abre.

**Transferir.** Tela pede agência, número e valor → mostra o titular → a ação confere a confirmação recente (seção 9) → `Transfer`: um lançamento com duas pernas, `customer:origem` e `customer:destino`.

**Sacar.** Pedido, com confirmação recente: `customer` → `held`. Liquidação (simulador): `held` → `settlement`. Recusa ou cancelamento: `held` → `customer`. A troca de estado do pedido é condicional.

**Pix enviado.** Resolve a chave no diretório interno; se não achar, no banco externo simulado (lista de chaves fictícias no seed). Confirmação → a ação confere a confirmação recente → transação: `post` (cliente contra o destino interno ou contra `settlement`) → consome o limite do período → grava `pix_payments` com o identificador fim a fim.

**Pix recebido de fora.** Só pelo simulador: `settlement` → `customer`.

**Devolução.** Com confirmação recente, e na ordem da seção 4: `post` do caminho inverso, com `reverses_id` apontando o original; se vier repetido, devolve o registro e para; só então o `UPDATE` condicional de `refunded_cents`. Se o `UPDATE` não afetar linha, porque passaria do valor recebido, a transação inteira é desfeita.

**Empréstimo.** Simular é função pura. Contratar, com confirmação recente: `loans_receivable` → `customer` pelo principal e `customer` → `iof_payable` pelo IOF. Cada parcela guarda amortização, juros, multa e mora, e quanto de cada um já foi pago (`paid_amortization_cents`, `paid_interest_cents`, `paid_charges_cents`); o estado é `open`, `overdue`, `paid` ou `renegotiated`. Pagar quita o que falta dos três: `customer` → `loans_receivable` (amortização), `interest_income` (juros) e `late_fee_income` (multa e mora). O contrato é só para pessoa física na v1, e guarda as taxas de multa e mora com que nasceu. Atraso: do vencimento até o primeiro dia útil, a rotina do dia tenta debitar; passado esse dia sem pagamento, marca a parcela `overdue`, grava a multa e a data de onde a mora corre, que é o vencimento original. A mora não é somada dia a dia: é sempre o total, `arredonda(base × dias × taxa ÷ 30)`, sobre a amortização e os juros ainda não pagos, calculado na leitura. Quando a base diminui, a mora até ali fica guardada em `late_interest_cents` e a contagem recomeça da data em `late_since`. Os encargos só entram no livro-caixa quando são pagos ou quando um acordo é aceito.

**Consórcio.** As regras fecham a conta do grupo: o que entra no fundo comum ao longo do prazo é exatamente uma carta por cota que pagou tudo.

- Cota. O total é crédito × (1 + taxa de administração + fundo de reserva). Cada componente (fundo comum, reserva, taxa) é dividido pelo número de parcelas da cota, com o centavo que sobra na última. Quem adere com o grupo andando paga o mesmo total nas assembleias que faltam. Do dia do vencimento até a assembleia ninguém entra: o débito automático do dia já pode ter rodado.
- Parcela paga: `customer` → `consortium_fund`, `consortium_reserve` e `admin_fee_income`, pelos componentes dela. A v1 não cobra multa nem juros de parcela de consórcio atrasada: a cota em atraso só deixa de concorrer até pagar o que venceu.
- Lance. A pessoa oferta um número inteiro das últimas parcelas em aberto da cota, e o valor do lance é a soma delas: `customer` → `held`. Não existe lance em valor livre, então não existe sobra a repartir. Só entram parcelas de número maior que o da assembleia, e na última não há lance.
- Assembleia `n`, no dia seguinte ao vencimento da parcela `n`. Concorrem as cotas com titular, sem parcela vencida em aberto e ainda não contempladas. Se o livro-caixa recusar um crédito, a assembleia desse grupo é desfeita, o log diz qual grupo foi e a rotina segue; no dia seguinte ela tenta de novo.
  1. Sorteio: a semente gera a ordem de todas as cotas que concorrem. Se o fundo comum cobre uma carta, a primeira da ordem é contemplada.
  2. Lance: vale o maior valor entre as cotas que ainda concorrem, com empate decidido pela ordem do sorteio. Contempla se o fundo comum mais a parte do lance que cabe ao fundo cobrem a carta. O lance vencedor sai de `held` para `consortium_fund`, `consortium_reserve` e `admin_fee_income`, pelos componentes exatos das parcelas ofertadas, que ficam pagas. Os outros lances voltam: `held` → `customer`.
  3. Enquanto o fundo comum cobrir outra carta e houver cota concorrendo, a próxima da ordem é contemplada. Sem este passo sobra cota: com 48 cotas em 24 meses entram duas cartas por mês.
  4. Carta: `consortium_fund` → `customer`. A cota contemplada segue pagando.
- Encerramento, na assembleia de número igual ao prazo, no lugar dos passos 1 a 3. A ordem sorteada continua valendo:
  1. O fundo comum paga primeiro as restituições: cada cota em atraso e não contemplada recebe o que pagou ao fundo comum. Taxa e reserva não voltam. Se o fundo não chega, o banco adianta; a reserva não entra aqui, porque a Resolução BCB 285/2023, art. 22, não prevê esse uso.
  2. Depois vêm as cartas de todas as cotas em dia que restaram. O que falta no fundo comum, porque uma cota contemplada parou de pagar, sai do fundo de reserva: `consortium_reserve` → `consortium_fund`. Se a reserva também não cobre, o banco adianta: `consortium_receivable:{group}` → `consortium_fund`. Esse saldo é a dívida das cotas contempladas que pararam de pagar, mostrada na tela do grupo. Cobrá-la fica fora da v1.
  3. O fundo comum termina em zero.
  4. O que sobrou no fundo de reserva é rateado em partes iguais entre as cotas que pagaram todas as parcelas, com o centavo que sobra para a de menor número. Sem nenhuma cota nessa condição, a sobra fica na reserva e a tela do grupo mostra.
  5. O grupo fica `closed`. Cada efeito tem chave própria (`assembly:{group}:{n}:carta:{quota}`, `...:restituicao:{quota}`, `...:rateio:{quota}`), além do índice único `(group_id, number)` da assembleia.

**Renegociação.** Cobre todas as parcelas em atraso de um contrato na data da proposta. `A` é a amortização, `J` os juros e `E` os encargos (multa e mora) dessas parcelas; `D` é o desconto, nunca maior que `E`; `T = A + J + E − D` é o total do acordo. A conta é função pura; a proposta é gravada com data, valores e validade, e até ela é aceita como foi feita. Se a mora subir nesses dias, o aumento entra igual em `E` e em `D`, e `T` não muda. Se uma parcela coberta for paga antes, a proposta cai.

| Momento | Pernas (positivo é crédito na conta) |
|---|---|
| Aceite (`agreement:{id}:accept`) | `agreements_receivable` −T; `loans_receivable` +A; `interest_income` +J; `late_fee_income` +E; `discounts_granted` −D |
| Entrada, na mesma transação do aceite | `customer` −entrada; `agreements_receivable` +entrada |
| Parcela do acordo (principal `p`, juros do acordo `j`) | `customer` −(p + j); `agreements_receivable` +p; `interest_income` +j |
| Cumprimento | Nenhum lançamento: o a receber do acordo chegou a zero. As parcelas originais passam de `renegotiated` a `paid` |
| Quebra (`agreement:{id}:break`, com `reverses_id` no aceite) | `agreements_receivable` +(T − P); `discounts_granted` +D; `loans_receivable` −(A − Ap); `interest_income` −(J − Jp) − ja; `late_fee_income` −(E − Ep) |

No aceite a dívida é confessada: o que era encargo fora do livro-caixa vira valor a receber do acordo, e as parcelas originais ficam `renegotiated`, fora da rotina de atraso. Sem saldo para a entrada, nada é aceito.

O acordo é confissão da dívida, não dívida nova: o contrato original fica suspenso e volta a valer na quebra. A parcela do acordo não tem encargo por atraso. Do vencimento até o fim da tolerância a rotina do dia tenta debitar; se o último dia cair em dia sem banco, vale o próximo dia útil. Passou dele sem pagamento, o acordo quebra.

Na quebra, `P` é o principal do acordo já pago (a entrada mais os `p`), `ja` são os juros do acordo já pagos e `X = P + ja` é tudo o que a pessoa pagou. A conta é refeita como se o acordo não tivesse existido, percorrendo os pagamentos em ordem de data: soma a mora até a data, abate o pagamento e segue com a base menor. Cada pagamento abate da parcela mais antiga para a mais nova e, em cada uma, encargos, depois juros, depois amortização (Código Civil, arts. 354 e 355; pôr multa e mora na frente é regra do contrato). `Ep`, `Jp` e `Ap` são as somas abatidas, gravadas nas colunas `paid_*_cents` de cada parcela, que volta a `overdue`. `Ep` pode passar de `E`, porque inclui mora do período do acordo que já foi paga; a mora ainda não paga fica fora do livro-caixa, como em qualquer atraso. A soma das pernas é sempre zero, porque `Ap + Jp + Ep = P + ja`.

Exemplo. Uma parcela em atraso com amortização de R$ 800,00, juros de R$ 200,00 e encargos de R$ 100,00, com mora de 1% ao mês. Desconto de 50% dos encargos: R$ 50,00. Acordo de R$ 1.050,00, para simplificar sem juros: entrada de R$ 150,00 e 6 parcelas de R$ 150,00. A pessoa paga a entrada no dia do aceite e a primeira parcela 30 dias depois, e não paga mais.

| Dia | Encargos somados | Pagamento | Abate | Base que sobra |
|---|---|---|---|---|
| 0 | 100,00 | 150,00 | 100,00 de encargos e 50,00 de juros | 950,00 |
| 30 | 9,50 de mora (950,00 × 1%) | 150,00 | 9,50 de encargos e 140,50 de juros | 809,50 |
| 60 | 8,10 de mora (809,50 × 1%) | nenhum | | restam **R$ 817,60** |

| Lançamento | `agreements_receivable` | `loans_receivable` | `interest_income` | `late_fee_income` | `discounts_granted` | `customer` | Soma |
|---|---|---|---|---|---|---|---|
| Aceite | −1.050,00 | +800,00 | +200,00 | +100,00 | −50,00 | | 0 |
| Entrada | +150,00 | | | | | −150,00 | 0 |
| 1ª parcela | +150,00 | | | | | −150,00 | 0 |
| Quebra | +750,00 | −800,00 | −9,50 | +9,50 | +50,00 | | 0 |

Os R$ 300,00 pagos abateram R$ 109,50 de encargos e R$ 190,50 de juros, e essa é a receita que fica no livro-caixa. Volta a dívida de R$ 800,00 de amortização e R$ 9,50 de juros, que segue com mora. O desconto e o a receber do acordo voltam a zero. Se o acordo fosse cumprido, o a receber chegaria a zero com o desconto de R$ 50,00 mantido.

Se `X` passasse da dívida, a sobra voltaria para `customer` na mesma quebra. Com a taxa e o prazo vendidos isso não acontece: os juros do acordo cabem no principal da última parcela, que ficou sem pagar.

**Data contábil.** `BusinessDate::today()` é a data real mais um deslocamento guardado em `bank_settings`. `bank:run-day` processa cada dia entre o último processado e hoje, disparando `BusinessDayStarted` uma vez por dia. Cada fase tem um listener, e cada efeito tem chave própria, então repetir ou retomar não cobra duas vezes. O agendador roda o comando de hora em hora, para recuperar o dia se a máquina estava desligada; o simulador aumenta o deslocamento e roda o mesmo comando. Vencimento, assembleia e quebra usam data contábil. O limite noturno do Pix usa a hora real, em `America/Sao_Paulo`.

**Simulador.** Faz o papel do mundo de fora e do banco: depósito, Pix recebido de outro banco, liquidação ou recusa de saque, avançar dias, realizar assembleia. Cada ação mora na tela do assunto, num cartão marcado como simulação. O cartão só é desenhado com `BANKING_SIMULATOR=true`, e cada ação começa recusando com 404 quando a configuração está desligada: método público do Livewire é chamável pelo navegador mesmo sem botão na tela.

## 7. Decisões

| # | Decisão | Alternativa | Motivo |
|---|---|---|---|
| D1 | Subir para Laravel 13.49.0 e Livewire 4.4.13 | Ficar no 12 e no 3 | O pedido diz "atuais". O protótipo resolveu as dependências, rodou as 24 migrations e abriu as 14 telas com 200. Não testado no protótipo: clique em navegador e `npm run build`. A T1 cobre com o build e um teste de navegador que clica no que já existia (critério 4) |
| D2 | Trocar o motor da carteira por livro-caixa de partida dobrada; manter `Wallet`, a fachada `WalletService`, exceções, saque e tabelas de apoio | Consertar o motor atual; ou criar um módulo de conta ao lado e abandonar a carteira | O motor atual é lançamento simples em decimal, sem chave de idempotência, e perde a corrida: com R$ 100,00 e 20 processos, 3 transferências passaram e a origem ficou em R$ -200,00. Os três requisitos do dono pedem outro motor. Um módulo ao lado deixaria dois lugares com dinheiro |
| D3 | Saldo em cache na conta contábil, protegido por `CHECK` e mudado por `UPDATE` condicional | Somar as partidas a cada operação; ou trava de linha | Somar é lento e não trava. Trava de linha não existe no SQLite. O `UPDATE` condicional é igual nos três bancos e passou com 40 processos no SQLite e no PostgreSQL, sem erro |
| D4 | Nenhuma coluna existente alterada ou apagada nesta rodada; só acréscimo | Converter as colunas decimais para centavos | O pedido manda listar antes de alterar. O que ficou sem uso está na seção 12 e em `docs/decisoes.md`, à espera do dono |
| D5 | Valor com sinal numa coluna (`amount_cents`) | Colunas de débito e crédito, ou direção mais valor | A conferência vira "a soma é zero" numa consulta. A tela continua mostrando Débito e Crédito |
| D6 | Retenção é movimento no livro-caixa (`customer` → `held`) | Só um registro que desconta do disponível | O retido passa a ser saldo de verdade, auditável, e a proteção do saldo continua sendo uma regra só |
| D7 | Data contábil com deslocamento e rotina do dia | `Carbon::setTestNow` em produção; ou só a data real | Juros de atraso, assembleia e quebra dependem do tempo; sem avançar dias não há como demonstrar nem gravar o vídeo. O deslocamento é explícito e a rotina é a mesma do agendador |
| D8 | Ações do simulador dentro da tela de cada assunto | Uma tela única de simulador | Cada fase cuida das suas, sem arquivo compartilhado entre tarefas paralelas, e a pessoa vê a causa ao lado do efeito. Como não há rota para desligar, cada ação recusa com 404 quando o simulador está desligado (D16) |
| D9 | Contemplação credita a carta na conta | Carta que só paga um bem | O bem não existe no sistema. A tela e o README dizem que é simplificação |
| D10 | Taxas em partes por milhão, inteiras | Decimal ou float | Nenhum float no caminho do dinheiro |
| D11 | PHPUnit, Pint e Larastan só no código do banco; loja por baseline | Pest; reformatar tudo | Não reescrever o que funciona |
| D12 | Testes de corrida e unitários entram sem perguntar | Perguntar antes, como pede a `style-edsu` | O pedido do dono exige a prova com processos de verdade |
| D13 | Tela inicial depois do login passa a ser `/conta`; o Dashboard da loja continua no menu | Manter `/dashboard` | O sistema é um banco; a loja fica como está |
| D14 | Sem CSP estrita na v1 | `csp_safe` do Livewire 4 | As telas existentes usam expressões Alpine na marcação; mexer nelas é reescrever a loja. Fica em limites conhecidos |
| D15 | Fuso `America/Sao_Paulo` | UTC | O limite noturno do Pix depende da hora local |
| D16 | Confirmação recente, conta aberta e simulador conferidos no servidor, dentro da ação; o serviço de saída exige um `RecentConfirmation` como parâmetro | Só `password.confirm` na rota; ou `Livewire::addPersistentMiddleware` | O Livewire 4.4.13 só reaplica no POST uma lista fixa de middlewares (`PersistentMiddleware`), e `RequirePassword` não está nela: a revisão mediu GET 302 e POST 200 na mesma tela. O middleware persistente valeria para a tela inteira e não para a ação, responderia com redirecionamento a um pedido do Livewire e não cobre o simulador, que não tem rota. Parâmetro obrigatório não dá para esquecer |
| D17 | Janela de 15 minutos para saída de dinheiro e para trocar senha ou 2FA, em `config/banking.php`; abrir Configurações continua com 3 horas (T2.12) | Baixar o prazo geral | "Há pouco" precisa de número, e o que já funciona não muda |
| D18 | O consórcio contempla enquanto o fundo cobrir e encerra na última assembleia, com regra para atraso, falta e sobra | Um sorteio e um lance por mês | Com 48 cotas em 24 meses, um sorteio e um lance por mês deixam de 12 a 24 cotas sem carta e dinheiro parado no fundo |
| D19 | Lance em parcelas inteiras | Lance em valor livre, repartido em proporção | O lance inteiro no fundo comum deixava taxa e reserva faltando: R$ 4.576,27 num lance de R$ 30.000,00 com 18% de taxas. Em parcelas inteiras a repartição é a das próprias parcelas e não há centavo a decidir |
| D20 | A renegociação lança o acordo no aceite (a receber do acordo, receita e desconto) e desfaz na quebra o que não foi pago | Só mexer no livro-caixa quando o dinheiro entra | O desconto precisa de outra perna para existir no livro-caixa, e o critério 37 pede que ele seja desfeito por lançamento. As pernas e um exemplo que zera estão na seção 6 |
| D21 | Não há importação do saldo da carteira antiga na v1 | Comando `bank:import-legacy` | Só o `wallet:test` creditava a carteira antiga. A regra de importar erra com saque pendente, conta o pendente duas vezes (`calculateAvailableBalance()` já soma os depósitos pendentes) e esbarra em saldo negativo. Fica em limites conhecidos |
| D22 | Vídeo por quadros da página, montados com o `ffmpeg` da máquina | `recordVideo` do Playwright; `npx playwright install ffmpeg` | `recordVideo` falha sem o ffmpeg próprio do Playwright, e instalá-lo baixa binário para fora da pasta do projeto. O caminho é provado na T3 com um vídeo curto, não no fim |
| D23 | Chave de teste gerada na hora, em `tests/bootstrap.php` e no lançador dos servidores de teste; não existe `.env.testing` | Versionar `.env.testing` com chave; abrir exceção em `tools/conferir-publicacao.sh` | Chave em arquivo versionado reprova a conferência de publicação, e exceção no script é o tipo de regra que deixa passar a chave errada. O ambiente de teste já mora no `phpunit.xml` |
| D24 | O registro valida o e-mail com `email:rfc` | Manter `email:dns,rfc` | `example.com` publica MX nulo: o registro recusava os dados de exemplo do próprio plano e dependia de internet. Confirmar a posse do e-mail por código está fora da v1 |
| D25 | A antiga T1 virou T1 (base) e T2 (fio). Empréstimo e renegociação são uma tarefa só (T5), com duas entregas | Dez tarefas; ou a renegociação separada, num modelo mais simples | O limite é de 9 tarefas. A renegociação mexe nas parcelas e nos serviços do empréstimo e depende das colunas de valor pago: juntas ficam com um dono só |
| D26 | A lista de bancos do cadastro de conta bancária vem de `config/banks.php` | Manter a busca na BrasilAPI, com tempo limite e lista local de reserva | A revisão apontou a busca de CEP; conferindo o código, o cadastro da conta bancária do saque também chama a BrasilAPI pelo servidor. Sem rede a tela de Saques não cadastrava conta, e o teste de clique da T1 dependeria de internet. Uma fonte só, local, é menos código que duas. Os códigos de banco são dado público, com a fonte no arquivo |

## 8. Parâmetros com fonte

Cada parâmetro fica em `config/` como valor, fonte e data da conferência. Quem implementa confere a fonte oficial antes de fixar e registra em `docs/decisoes/T<n>.md`. A tela Parâmetros lista todos.

| Parâmetro | Valor de partida | Fonte | Conferido neste planejamento |
|---|---|---|---|
| IOF de crédito, diário | 0,0082% (82 ppm) sobre a amortização de cada parcela, teto de 365 dias, PF | Decreto 6.306/2007, art. 7º, I, b, 2, na redação do Decreto 8.392/2015, e § 1º | Sim, na T5, no texto compilado do Planalto |
| IOF de crédito, adicional | 0,38%, uma vez, sobre o principal | Mesmo decreto, art. 7º, § 15 | Sim, na T5 |
| Multa por atraso | 2% da parcela, uma vez | CDC, art. 52, §1º | Sim, na T5 |
| Juros de mora | 1% ao mês, por dia | Taxa combinada no contrato, até 1% ao mês (STJ, Súmula 379); Resolução CMN 4.882/2020, art. 2º, III | Sim, na T5 |
| Limite noturno do Pix | R$ 1.000,00, das 20h às 6h | Resolução BCB 142/2021 e alterações | Sim, por busca |
| Prazo para aumento de limite | 24 horas; redução imediata | Resolução BCB 142/2021 | Sim, por busca |
| Chaves por conta | 5 para PF, 20 para PJ | Regulamento do Pix (Resolução BCB 1/2020) | Não |
| Prazo de devolução | 90 dias | Regulamento do Pix | Não |
| Consórcio: regras de contemplação | Só cota em dia; sorteio antes do lance; depende de saldo do grupo | Lei 11.795/2008; Resolução BCB 285/2023 | Sim, em `docs/decisoes/T6.md` |
| Ordem de abatimento de pagamento parcial | Dívida mais antiga primeiro; encargos e juros antes do principal | Código Civil, arts. 354 e 355 | Não |
| Janela de confirmação para saída de dinheiro | 15 minutos | Definido pelo projeto | Não se aplica |
| Tentativas de confirmação por senha e 2FA | 5 por minuto por usuário | Definido pelo projeto | Não se aplica |
| Tempo limite da busca de CEP | 3 segundos somando os dois serviços | Definido pelo projeto | Não se aplica |
| Taxa do empréstimo, taxa de administração, fundo de reserva, desconto e tolerância do acordo, limite pré-aprovado | Valores de exemplo do produto | Definidos pelo projeto, ditos como exemplo | Não se aplica |

## 9. Segurança

- A conta sempre sai do usuário autenticado. Nenhum serviço aceita id de conta vindo do navegador; recurso de outra pessoa responde 404.
- **Middleware de rota não protege ação do Livewire.** O Livewire 4.4.13 só reaplica no POST de atualização uma lista fixa de middlewares (`PersistentMiddleware`), e `RequirePassword` não está nela. `password.confirm` na rota vale no GET e mais nada. Por isso tudo o que protege dinheiro é conferido no servidor, dentro da ação, por três métodos de `MovesMoney`:
  - `confirmation()`. Lê `auth.password_confirmed_at` da sessão e devolve um `RecentConfirmation` se a confirmação tem até 15 minutos (`banking.security.confirmation_minutes`, hora real). Os serviços de saída (transferência, Pix enviado, devolução de Pix, pedido de saque e contratação de empréstimo) exigem esse objeto como parâmetro, então não há como chamá-los sem conferir. Vencida: nada é lançado, a ação guarda a URL e leva para a tela de confirmação que já existe, com senha, código 2FA ou conta Google. A rota da tela usa `password.confirm` com o mesmo prazo, só para pedir a confirmação antes do formulário.
  - `account()`. Devolve a carteira aberta do usuário autenticado, nunca a de uma propriedade pública. Por baixo, as contas `customer`, `held` e `pending` só nascem em `OpenAccount`: sem elas o `LedgerService` recusa com `AccountNotOpen`. `EnsureAccountIsOpen` na rota só leva a pessoa para a abertura.
  - `simulator()`. `abort_unless(config('banking.simulator'), 404)`, na primeira linha de toda ação de simulador.
- Trocar senha ou 2FA dá um jeito novo de confirmar a identidade, então confere a mesma `confirmation()` (trait `ConfirmsIdentity`, que `MovesMoney` usa). O `GlobalModal`, presente em toda tela logada, só monta os modais de uma lista fixa.
- Confirmação com limite: 5 tentativas por minuto por usuário, somadas, em `POST /user/confirm-sudo-2fa` (middleware `throttle`) e na confirmação de senha (o mesmo limitador, `identity`, ligado em `config/fortify.php`). Sem isso, quem pega uma sessão aberta testa códigos de 6 dígitos até liberar a transferência.
- Quem entrou pelo Google e não tem senha confirma pela conta Google ou por 2FA: o `googleCallback` já grava a confirmação quando a conta Google é a do usuário logado, e isso continua valendo.
- Propriedade pública do Livewire é fronteira: valor passa pelo `Money`, com mínimo e máximo; chave e ids ficam em propriedade travada.
- Limite de tentativas por usuário nas ações de dinheiro e na consulta de chave Pix, para ninguém varrer o diretório. Documento de terceiro aparece mascarado.
- O banco é a última barreira: `CHECK`, índices únicos e gatilhos valem mesmo se o código errar.
- **Operador.** O papel é uma coluna de `users`, dada só pelo comando `bank:operator`. Quem não é operador recebe 404 em `/operador/*`, pela rota (`EnsureOperator`) e dentro do componente, a cada pedido (`ActsAsOperator`). Ninguém decide sobre a própria conta, e toda decisão exige motivo e confirmação recente.
- **Bloqueio de conta.** Conferido dentro de `LedgerService::post`, pelo tipo do lançamento e pelas pernas de débito em `customer:*` (`config/blocks.php`). Tipo novo que não esteja nas listas nasce barrado. A recusa estende `WalletException`, e a rotina do dia segue em frente.
- **Cartão.** Autorizar só reserva limite: o lançamento entra quando a loja confirma. Toda operação trava a linha do cartão antes de qualquer conta. O `WithBankInvariants` confere, para todo cartão, que o limite em uso é a soma das autorizadas menos o saldo de `card_receivable`, mais o que está em contestação, que ele nunca passa do limite, e que as linhas de fatura são o inverso desse saldo. Só existem os 4 dígitos finais.
- **Antifraude.** Transferência, Pix e compra no cartão passam pela triagem depois de travar a conta e antes do lançamento. Segurar é uma retenção comum, com prazo: quem não responde devolve, nunca aprova. A pessoa lê o prazo; a regra e os pontos só aparecem para o operador, no log `fraud` e na trilha. `BANKING_FRAUD_SCREENING=false` desliga a triagem, e o que já estava em análise continua na fila.
- **Pix contestado.** O caso separa o valor com um bloqueio de valor na conta de quem recebeu, e aceitar devolve só o que está separado, com `reverses_id` no Pix original e o mesmo `refunded_cents` da devolução comum. O `WithBankInvariants` confere que toda análise pendente tem a retenção do mesmo valor, que só a aprovada virou lançamento e que o bloqueio de cada contestação acaba junto com ela.
- **Compra contestada.** Abrir credita `card_receivable` contra `disputes_provisional`, numa linha da fatura aberta. A decisão zera essa conta: `settlement` paga se a pessoa ganha, `dispute_losses` se o prazo venceu, e `card_receivable` devolve, com `reverses_id`, se ela perde. Contestação e estorno dividem o `returned_cents` da compra. O limite só volta quando a pessoa ganha, e o crédito provisório não vai para a conta antes disso. O `WithBankInvariants` confere que `disputes_provisional` é a soma das que estão abertas.
- **Trilha de auditoria.** Decisão do banco e mudança de segurança gravam uma linha em `audit_events` na mesma transação, cada uma com o hash da anterior. O banco de dados recusa `UPDATE` e `DELETE`, e o `bank:audit` refaz a corrente. A trava de `audit_head` é sempre a última da transação.
- **Identificador.** Cada pedido web ganha um `request_id`, devolvido em `X-Request-Id`; cada comando, um `run_id`. Os dois entram em todo log, inclusive no dos jobs que o pedido pôs na fila.
- Canais de log `banking`, `operator`, `audit`, `cards` e `fraud`, em JSON, um arquivo por dia, mensagem fixa com `[INFO]`, `[WARN]`, `[ERRO]`, sem senha, token ou documento inteiro. Erro de banco de dados perde os valores do comando antes de ser gravado, em qualquer canal (`HideDatabaseValues`).
- Nenhum segredo no repositório: `APP_KEY` vazia no `.env.example`; os testes geram a chave na hora e não existe `.env.testing` (D23); `tools/conferir-publicacao.sh` reprova qualquer `APP_KEY` preenchida em arquivo versionado, além de caminho da máquina, e-mail e nome do dono.
- Pedidos a terceiros. As telas do banco não carregam nada de outro servidor (critério 43). Pelo servidor, a única chamada para fora no banco é a busca de CEP, opcional e com tempo limite; a lista de bancos do saque, que também vinha da BrasilAPI, passa a ser local (D26). O que já existia e só funciona com credenciais do dono fica como está: login pelo Google e arquivos da loja no S3. Todo teste roda com `Http::preventStrayRequests()`.
- Limite conhecido: sem CSP estrita (D14).

## 10. Falhas

| Falha | O que acontece |
|---|---|
| Dois pedidos disputam o mesmo saldo | Um passa; o outro recebe "saldo insuficiente". Nada fica pela metade |
| Pedido repetido | Devolve o resultado original; com dados diferentes, recusa |
| Banco ocupado (SQLite) | Espera até o `busy_timeout`; se estourar, a operação falha inteira e a tela pede para tentar de novo |
| Deadlock (MySQL, PostgreSQL) | A transação tenta até 3 vezes; depois falha inteira |
| Erro depois do lançamento, dentro do serviço | A transação externa desfaz o lançamento junto |
| Rotina do dia interrompida | Ao rodar de novo, retoma do último dia fechado; efeitos já aplicados são reconhecidos pela chave |
| Fundo do grupo não cobre a carta | Ninguém é contemplado naquele passo e o saldo fica para a próxima assembleia. Na última, a reserva cobre e, se faltar, o banco adianta (seção 6) |
| Tela de saída aberta com a confirmação vencida | A ação não lança nada e leva para a tela de confirmação; depois de confirmar, a pessoa volta e repete |
| Ação de simulador chamada com o simulador desligado | 404; nada é lançado |
| Limite de tentativas de confirmação estourado | 429 no código 2FA e senha recusada até a janela passar; a confirmação não é gravada |
| Busca de CEP fora do ar ou lenta | Desiste em 3 s, somando os dois serviços; a pessoa digita o endereço e abre a conta |
| Débito automático sem saldo | Nada é debitado em parte. Tenta de novo até o primeiro dia útil; depois dele a parcela atrasa, e quem escolhe quando pagar é a pessoa |
| Conta bloqueada na rotina do dia | O débito é recusado, a parcela atrasa pela regra de sempre, o dia fecha e a assembleia acontece |
| Trilha adulterada por fora | `bank:audit` sai diferente de 0 e diz o id do evento; a tela Auditoria mostra o mesmo |
| Banco de dados caído, livro que não soma zero ou rotina com dois dias de atraso | `/saude` responde 503 com `{"status":"falha"}`; o motivo vai só para o log |
| Saldos divergentes | `bank:audit` sai diferente de 0 e aponta a conta; o CI roda o comando depois de cada suíte |
| Dado antigo da carteira | Não é importado na v1 (D21): a conta começa em zero e as linhas antigas ficam em `wallet_transactions`, sem leitura. Está nos limites conhecidos do README |

## 11. Direção visual

**Ideia.** Folha de livro-caixa. O dinheiro aparece sempre em linha pautada, com colunas de Débito, Crédito e Saldo, tinta azul para o que entra e tinta vermelha para o que sai, como na escrituração. Cada operação termina num comprovante com borda picotada, que se destaca da folha. Trocar o nome não serve a outro projeto: a página é o próprio livro.

**O que fica da identidade atual.** O nome FinPay e o símbolo, Plus Jakarta Sans na interface, o azul `#1D4ED8` como cor de ação e o menu lateral em pílula. Os raios gigantes (3 a 4,5 rem) saem das áreas de dinheiro: papel tem canto discreto.

**Tipografia.** Títulos em Fraunces (OFL), grandes de verdade. Interface em Plus Jakarta Sans (OFL). Todo número de dinheiro, data e identificador em IBM Plex Mono (OFL), com `font-variant-numeric: tabular-nums`. Arquivos WOFF2 e licenças dentro do projeto.

**Tokens** (em `@theme`, `resources/css/app.css`). Contraste medido sobre `--color-paper`.

| Token | Valor | Uso | Contraste |
|---|---|---|---|
| `--color-paper` | `#F6F1E7` | Fundo | |
| `--color-paper-raised` | `#FCFAF5` | Folha, cartão, comprovante | |
| `--color-rule` | `#CFC5B0` | Pauta e divisórias (decorativo) | 1,5 |
| `--color-rule-strong` | `#8E8672` | Borda de campo | 3,2 |
| `--color-ink` | `#0B1F4B` | Texto, títulos, crédito | 14,2 |
| `--color-ink-soft` | `#3A4A72` | Texto secundário | 7,8 |
| `--color-ink-mute` | `#5A6788` | Legenda | 5,0 |
| `--color-action` | `#1D4ED8` | Botão, link, foco | 6,0 (texto branco sobre ele: 6,7) |
| `--color-debit` | `#A3271F` | Saída, erro | 6,5 |
| `--color-ok` | `#1F6B45` | Concluído | 5,7 |
| `--color-warn` | `#7A4F00` | Atraso, pendente | 6,3 |
| `--color-sim` | `#F2C94C` | Faixa do simulador, com texto em `ink` | 10,1 |

Medidas: base de 4 px; linha do extrato com 44 px no celular e 36 px no computador; raio 6 px em campo e botão, 10 px em folha; foco com anel de 2 px em `--color-action` e 2 px de afastamento; alvo de toque de 44 px.

**Componentes** (`resources/views/components/bank/`): folha de lançamentos, linha de lançamento, valor, campo de dinheiro, comprovante, resumo de saldo, cartão de simulador, aviso de estudo, etapas de confirmação, vazio, erro, carregando, selo de estado. Entrada e saída nunca só pela cor: sinal e coluna dizem o mesmo.

**Extrato.** Computador: tabela com Data, Histórico, Débito, Crédito e Saldo, valores à direita, um cabeçalho pautado por dia. Celular: cada linha vira duas (histórico em cima; valor e saldo embaixo, à direita), sem rolagem lateral. Impressão: folha branca, sem menu.

**Movimento com função.** Depois de uma operação, a linha nova entra na folha e o saldo conta até o valor novo: mostra causa e efeito. No simulador, avançar o dia vira a página. Com `prefers-reduced-motion`, a linha só aparece. CSS e WAAPI, sem biblioteca.

**Celular.** Barra inferior com Conta, Extrato, Pix e Mais; o Mais abre a lista completa, com a loja. O menu lateral continua a partir de 1024 px.

**Página do projeto** (`site/`). Primeira dobra: a folha de extrato funcionando, com lançamentos de uma execução real exportados em JSON, entrando um a um com o saldo correndo. Depois, prints e vídeo reais. HTML e CSS sem build, mesmos tokens.

**Prova.** Cada tela em 375, 768 e 1440 px, com `tools/midia/prints.mjs`, olhada e guardada em `docs/evidencias/design/`.

## 12. Pendências para o dono

- Autorizar apagar o que ficou sem uso: tabela `wallet_transactions`; colunas `wallets.available_balance`, `wallets.pending_balance`, `wallet_holds.amount`, `withdrawal_requests.amount`, `withdrawal_requests.transaction_id`.
- Decidir o nome público (FinPay na tela, `banking` no repositório).
- Gerar uma `APP_KEY` própria em cada ambiente.
- Avisar se algum ambiente tem saldo real na carteira antiga: a v1 não importa (D21).
- Testar o login e a confirmação pelo Google com credenciais reais: aqui só rodam com o Socialite simulado.
