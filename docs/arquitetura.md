# banking: arquitetura

Leia antes `docs/objetivo.md`. Os números medidos aqui vêm de `docs/prototipo/README.md`.

## 1. O que existe e o que se faz com cada parte

Conferido na branch `feat/core-banking` (mesmo commit da `main`), em 23/12/2026.

| Parte | Estado | Destino |
|---|---|---|
| Login, registro, Google, 2FA, sessões, confirmação de senha (Fortify) | Funciona | Fica. A confirmação recente de senha ou 2FA passa a proteger as saídas de dinheiro |
| `Business` (titular, PF ou PJ) e `User` | Funciona | Fica. O titular da conta é o `Business`, como hoje |
| `Wallet` (uma por `Business`) | Funciona como cadastro | Fica e vira a conta: ganha agência, número e data de abertura por migration que só acrescenta |
| `WalletService` e as cinco interfaces | A fachada serve; o motor perde dinheiro | A fachada e os nomes ficam. O motor de baixo é trocado pelo livro-caixa (decisão D2) |
| `wallet_transactions` (lançamento simples, decimal) | Substituída | Para de ser escrita. Fica no banco; apagar depende do dono |
| `wallet_holds` (saldo retido) | Serve como registro | Fica, com `amount_cents` e o lançamento ligado |
| `withdrawal_requests`, `bank_accounts` e as telas de Saques | Funcionam | Ficam. A retenção e a baixa passam pelo livro-caixa |
| Tabelas de apoio (`transaction_types`, `transaction_statuses`, `hold_statuses`, `withdrawal_methods`) | Funcionam | Ficam. Cada fase acrescenta os tipos dela em `transaction_types` |
| Webhooks (cadastro, eventos, logs) | Só telas; nada dispara | Ficam como estão. Disparo fica fora da v1 |
| Loja: produtos, categorias, cupons, links, cobranças, clientes, planos | Telas | Ficam como estão |
| Layout | Sem menu no celular (o cabeçalho móvel está comentado); fontes, ícones e uma máscara vêm de CDN | Refeito na T2, mantendo nome, azul e Plus Jakarta Sans |
| `.env.example` | Traz `APP_KEY` preenchida e senha `root` | Esvaziados na T1 |
| Seed | E-mails em domínio que pode ser de terceiro, CPF zerado | Trocados por dados inventados em `@example.com` |
| Testes | Só os dois de exemplo | Suíte nova |
| CI, licença, `docs/`, `site/` | Não existem | T8 |

## 2. Stack

| Peça | Hoje | v1 | Motivo |
|---|---|---|---|
| PHP | `^8.2` | 8.4 (`config.platform.php` 8.4.0) | É o que há na máquina e o que o Laravel 13 pede |
| Laravel | 12.48 | 13.49.0 | "Laravel e Livewire atuais" (D1) |
| Livewire | 3.7 | 4.4.13 | Idem |
| Flux | 2.11 | 2.22.0 | Acompanha o Livewire 4 |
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
| Navegador de teste | | Playwright com o Chrome instalado | e2e, prints e vídeo sem baixar navegador |
| Banco | MySQL no `.env.example` | SQLite em desenvolvimento (WAL, `busy_timeout`, `transaction_mode` IMMEDIATE); PostgreSQL 18 e MySQL 8.4 no CI; PostgreSQL 18.7 local só para a corrida (`embedded-postgres` 18.7.0-beta.19 em `tools/pg/`) | Pedido do dono |

`jenssegers/agent` (sem versão desde 2020) continua: resolve com o Laravel 13 e a tela de sessões usa. O script de máscara do Alpine por CDN sai: o Livewire já traz o plugin.

Portas, só em `127.0.0.1`: 4500 aplicação em desenvolvimento, 4501 PostgreSQL da corrida, 4502 servidor do teste de navegador, 4504 Vite, 4505 servidor estático de `site/`. As outras, até 4509, ficam livres.

## 3. Módulos

```
app/Domain/            PHP puro, sem framework, sem banco, sem relógio
  Money                centavos inteiros; lê "1.234,56", escreve "R$ 1.234,56"
  Ledger/Posting       pernas de um lançamento; recusa soma diferente de zero
  Accounts/AccountNumber   número e dígito verificador
  Pix/{PixKey,BrCode,EndToEndId}
  Loans/{AmortizationSchedule,IofCalculator,LateCharges,EffectiveCost}
  Consortium/{QuotaPlan,AssemblyDraw,BidRanking}
  Debts/AgreementQuote

app/Services/          regra com banco; cada operação é uma classe ou um método
  Ledger/{LedgerService,LedgerAudit}     único lugar que escreve no livro-caixa
  Bank/BusinessDate                      data contábil
  Accounts/OpenAccount
  Wallet/...                             fachada existente, agora sobre o Ledger
  Pix/  Loans/  Consortium/  Debts/

app/Livewire/<Area>/   telas: Account, Statement, Transfer, Pix, Loans, Consortium, Debts, Simulator, Parameters
app/Console/Commands/  bank:audit, bank:run-day, bank:import-legacy
app/Listeners/         cada fase escuta BusinessDayStarted
routes/bank/*.php      um arquivo por fase, carregados pelo web.php
config/{banking,pix,loans,consortium,debts}.php   parâmetros com fonte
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
| `discounts_granted` | Descontos de acordo | Sim |
| `consortium_fund:{group}`, `consortium_reserve:{group}` | Fundo comum e fundo de reserva | Não |

Conta interna nasce por `firstOrCreate` no primeiro uso. Como tudo é crédito positivo, a soma de todos os saldos é sempre zero: é a conferência mais barata do `bank:audit`.

### Como um lançamento entra

`LedgerService::post(chave, tipo, pernas, memo, metadados)`:

1. Recusa chave vazia, perna zero e soma diferente de zero, antes de tocar o banco.
2. Abre transação e insere `ledger_transactions`. A chave repetida bate no índice único.
3. Para cada conta, em ordem crescente de id: `UPDATE ledger_accounts SET balance_cents = balance_cents + ? WHERE id = ? AND (allow_negative = 1 OR balance_cents + ? >= 0)`. Zero linhas afetadas é saldo insuficiente: desfaz tudo.
4. Lê o saldo novo e insere a partida com `balance_after_cents`.
5. Se a chave já existia: compara a impressão digital do pedido. Igual, devolve o lançamento original marcado como repetido. Diferente, lança `IdempotencyConflict`.

A ordem do passo 3 (saldos antes das partidas, sempre em ordem crescente) existe para o MySQL: a chave estrangeira da partida pega trava compartilhada na conta, e dois processos nessa situação se travam. A transação tenta até 3 vezes em caso de deadlock.

### Operação com registro próprio

Pix, parcela, lance e acordo têm tabela própria. O serviço abre uma transação, chama `post` primeiro e só depois grava o resto. Se `post` devolver "repetido", o serviço carrega o registro pelo `ledger_transaction_id` e devolve, sem fazer mais nada. Qualquer falha depois do `post` desfaz o lançamento junto.

### Uma regra para todo estado

Toda decisão que depende de estado é um `UPDATE` condicional seguido da conferência de linhas afetadas. Nunca ler, decidir no PHP e gravar. `lockForUpdate()` não é garantia: no SQLite não existe, e o código atual mostra o que acontece.

| O que protege | Forma |
|---|---|
| Saldo | `WHERE balance_cents + ? >= 0` |
| Limite do Pix | `UPDATE pix_limit_usages SET used_cents = used_cents + ? WHERE ... AND used_cents + ? <= ?` |
| Devolução | `UPDATE pix_payments SET refunded_cents = refunded_cents + ? WHERE id = ? AND refunded_cents + ? <= amount_cents` |
| Parcela paga uma vez | `UPDATE ... SET status = 'paid' WHERE id = ? AND status IN ('open','overdue')` |
| Última cota | `UPDATE consortium_quotas SET wallet_id = ? WHERE id = ? AND wallet_id IS NULL` |
| Saque, acordo, assembleia | Troca de estado com o estado anterior no `WHERE`; assembleia também com índice único `(group_id, number)` |

### Chave de idempotência

- Na tela: o componente gera um UUID no `mount()`, em propriedade travada, e troca depois do sucesso. Clique duplo e reenvio levam a mesma chave. O serviço prefixa com a conta.
- No sistema: chave determinística, como `loan:{id}:disbursement`, `late-fee:{installment}`, `assembly:{group}:{number}:draw`.

## 5. Dados novos

Só migrations que acrescentam. Nenhuma coluna existente é alterada ou apagada (D4).

| Fase | Tabelas |
|---|---|
| Conta e livro-caixa (T1) | `wallets` ganha `branch`, `number` único e `opened_at`; `wallet_holds` ganha `amount_cents` e `ledger_transaction_id`; `withdrawal_requests` ganha `amount_cents` e `ledger_transaction_id`; `ledger_accounts`, `ledger_transactions`, `ledger_entries`, `bank_settings` |
| Pix (T3) | `pix_keys` (`key` única), `pix_payments` (`e2e_id` único, direção, contraparte, `amount_cents`, `refunded_cents`, `txid`), `pix_refunds`, `pix_limits` (limites e aumento pendente com `effective_at`), `pix_limit_usages` (conta, dia, período, `used_cents`) |
| Empréstimo (T4) | `loans`, `loan_installments` |
| Consórcio (T5) | `consortium_groups`, `consortium_quotas`, `consortium_installments`, `consortium_assemblies` (único `(group_id, number)`), `consortium_bids` |
| Renegociação (T6) | `debt_agreements`, `debt_agreement_installments` |

Dinheiro sempre em coluna `*_cents` inteira. Taxa sempre inteira, em partes por milhão (`*_ppm`): 2,9% ao mês é 29.000; 0,0082% ao dia é 82. Potência do Price sai do `bcmath`, com arredondamento para o centavo num lugar só.

As colunas decimais antigas que não aceitam nulo (`wallet_holds.amount`, `withdrawal_requests.amount`) continuam preenchidas a partir dos centavos, por conversão de texto exata, num método do `Money`. A verdade é `amount_cents`.

## 6. Fluxos

**Abrir conta.** Registro (existe) → tela de abertura confere nome, documento, celular e endereço (o `AddressService` já busca o CEP) → aceite → `UPDATE wallets SET opened_at, branch, number WHERE id = ? AND opened_at IS NULL`. O número é o id da carteira com zeros à esquerda mais dígito de módulo 11: único sem disputa.

**Transferir.** Tela pede agência, número e valor → mostra o titular → confirmação recente de senha → `Transfer`: um lançamento com duas pernas, `customer:origem` e `customer:destino`.

**Sacar.** Pedido: `customer` → `held`. Liquidação (simulador): `held` → `settlement`. Recusa ou cancelamento: `held` → `customer`. A troca de estado do pedido é condicional.

**Pix enviado.** Resolve a chave no diretório interno; se não achar, no banco externo simulado (lista de chaves fictícias no seed). Confirmação → transação: `post` (cliente contra o destino interno ou contra `settlement`) → consome o limite do período → grava `pix_payments` com o identificador fim a fim.

**Pix recebido de fora.** Só pelo simulador: `settlement` → `customer`.

**Devolução.** Aumenta `refunded_cents` de forma condicional e lança o caminho inverso, com `reverses_id` apontando o original.

**Empréstimo.** Simular é função pura. Contratar: `loans_receivable` → `customer` pelo principal e `customer` → `iof_payable` pelo IOF. Parcela: `customer` → `loans_receivable` (amortização) e `interest_income` (juros). Atraso: a rotina do dia marca a parcela, calcula multa e mora; os encargos entram no livro-caixa quando pagos.

**Consórcio.** Parcela: `customer` → `consortium_fund`, `consortium_reserve` e `admin_fee_income`. Lance: `customer` → `held`. Assembleia: sorteio e melhor lance; carta: `consortium_fund` → `customer`; lance vencedor: `held` → `consortium_fund`, e as últimas parcelas da cota são abatidas; lances perdedores: `held` → `customer`.

**Renegociação.** A proposta é função pura sobre as parcelas em atraso. Aceitar: entrada paga, parcelas originais ficam `renegotiated`, desconto vai para `discounts_granted`. Quebra: lançamento que desfaz o desconto, parcelas voltam a `overdue` com encargos recalculados desde o vencimento original, menos o que foi pago.

**Data contábil.** `BusinessDate::today()` é a data real mais um deslocamento guardado em `bank_settings`. `bank:run-day` processa cada dia entre o último processado e hoje, disparando `BusinessDayStarted` uma vez por dia. Cada fase tem um listener, e cada efeito tem chave própria, então repetir ou retomar não cobra duas vezes. O agendador roda o comando todo dia; o simulador aumenta o deslocamento e roda o mesmo comando. Vencimento, assembleia e quebra usam data contábil. O limite noturno do Pix usa a hora real, em `America/Sao_Paulo`.

**Simulador.** Faz o papel do mundo de fora e do banco: depósito, Pix recebido de outro banco, liquidação ou recusa de saque, avançar dias, realizar assembleia. Cada ação mora na tela do assunto, num cartão marcado como simulação, e só existe com `BANKING_SIMULATOR=true`.

## 7. Decisões

| # | Decisão | Alternativa | Motivo |
|---|---|---|---|
| D1 | Subir para Laravel 13.49.0 e Livewire 4.4.13 | Ficar no 12 e no 3 | O pedido diz "atuais". O protótipo resolveu as dependências, rodou as 24 migrations e abriu as 14 telas com 200. Não testado: clique em navegador e `npm run build`; a T1 cobre |
| D2 | Trocar o motor da carteira por livro-caixa de partida dobrada; manter `Wallet`, a fachada `WalletService`, exceções, saque e tabelas de apoio | Consertar o motor atual; ou criar um módulo de conta ao lado e abandonar a carteira | O motor atual é lançamento simples em decimal, sem chave de idempotência, e perde a corrida: com R$ 100,00 e 20 processos, 3 transferências passaram e a origem ficou em R$ -200,00. Os três requisitos do dono pedem outro motor. Um módulo ao lado deixaria dois lugares com dinheiro |
| D3 | Saldo em cache na conta contábil, protegido por `CHECK` e mudado por `UPDATE` condicional | Somar as partidas a cada operação; ou trava de linha | Somar é lento e não trava. Trava de linha não existe no SQLite. O `UPDATE` condicional é igual nos três bancos e passou com 40 processos no SQLite e no PostgreSQL, sem erro |
| D4 | Nenhuma coluna existente alterada ou apagada nesta rodada; só acréscimo | Converter as colunas decimais para centavos | O pedido manda listar antes de alterar. O que ficou sem uso está na seção 12 e em `docs/decisoes.md`, à espera do dono |
| D5 | Valor com sinal numa coluna (`amount_cents`) | Colunas de débito e crédito, ou direção mais valor | A conferência vira "a soma é zero" numa consulta. A tela continua mostrando Débito e Crédito |
| D6 | Retenção é movimento no livro-caixa (`customer` → `held`) | Só um registro que desconta do disponível | O retido passa a ser saldo de verdade, auditável, e a proteção do saldo continua sendo uma regra só |
| D7 | Data contábil com deslocamento e rotina do dia | `Carbon::setTestNow` em produção; ou só a data real | Juros de atraso, assembleia e quebra dependem do tempo; sem avançar dias não há como demonstrar nem gravar o vídeo. O deslocamento é explícito e a rotina é a mesma do agendador |
| D8 | Ações do simulador dentro da tela de cada assunto | Uma tela única de simulador | Cada fase cuida das suas, sem arquivo compartilhado entre tarefas paralelas, e a pessoa vê a causa ao lado do efeito |
| D9 | Contemplação credita a carta na conta | Carta que só paga um bem | O bem não existe no sistema. A tela e o README dizem que é simplificação |
| D10 | Taxas em partes por milhão, inteiras | Decimal ou float | Nenhum float no caminho do dinheiro |
| D11 | PHPUnit, Pint e Larastan só no código do banco; loja por baseline | Pest; reformatar tudo | Não reescrever o que funciona |
| D12 | Testes de corrida e unitários entram sem perguntar | Perguntar antes, como pede a `style-edsu` | O pedido do dono exige a prova com processos de verdade |
| D13 | Tela inicial depois do login passa a ser `/conta`; o Dashboard da loja continua no menu | Manter `/dashboard` | O sistema é um banco; a loja fica como está |
| D14 | Sem CSP estrita na v1 | `csp_safe` do Livewire 4 | As telas existentes usam expressões Alpine na marcação; mexer nelas é reescrever a loja. Fica em limites conhecidos |
| D15 | Fuso `America/Sao_Paulo` | UTC | O limite noturno do Pix depende da hora local |

## 8. Parâmetros com fonte

Cada parâmetro fica em `config/` como valor, fonte e data da conferência. Quem implementa confere a fonte oficial antes de fixar e registra em `docs/decisoes/T<n>.md`. A tela Parâmetros lista todos.

| Parâmetro | Valor de partida | Fonte | Conferido neste planejamento |
|---|---|---|---|
| IOF de crédito, diário | 0,0082% (82 ppm), teto de 365 dias, PF e PJ | Decreto 6.306/2007, art. 7º, na redação do Decreto 12.499/2025 (ver ADC 96) | Sim, no texto compilado do Planalto, por busca. Fontes antigas ainda citam 0,0041% |
| IOF de crédito, adicional | 0,38% | Mesmo decreto | Sim, idem |
| Multa por atraso | 2% | CDC, art. 52, §1º | Não |
| Juros de mora | 1% ao mês, por dia | Código Civil, art. 406, e CTN, art. 161, §1º; ver Lei 14.905/2024 | Não |
| Limite noturno do Pix | R$ 1.000,00, das 20h às 6h | Resolução BCB 142/2021 e alterações | Sim, por busca |
| Prazo para aumento de limite | 24 horas; redução imediata | Resolução BCB 142/2021 | Sim, por busca |
| Chaves por conta | 5 para PF, 20 para PJ | Regulamento do Pix (Resolução BCB 1/2020) | Não |
| Prazo de devolução | 90 dias | Regulamento do Pix | Não |
| Consórcio: regras de contemplação | Só cota em dia; depende de saldo do grupo | Lei 11.795/2008; Resolução BCB 285/2023 | Não |
| Taxa do empréstimo, taxa de administração, fundo de reserva, desconto e tolerância do acordo, limite pré-aprovado | Valores de exemplo do produto | Definidos pelo projeto, ditos como exemplo | Não se aplica |

## 9. Segurança

- A conta sempre sai do usuário autenticado. Nenhum serviço aceita id de conta vindo do navegador; recurso de outra pessoa responde 404.
- Saída de dinheiro exige `password.confirm` (senha ou 2FA recente), que o projeto já tem.
- Propriedade pública do Livewire é fronteira: valor passa pelo `Money`, com mínimo e máximo; chave e ids ficam em propriedade travada.
- Limite de tentativas por usuário nas ações de dinheiro e na consulta de chave Pix, para ninguém varrer o diretório. Documento de terceiro aparece mascarado.
- O banco é a última barreira: `CHECK`, índices únicos e gatilhos valem mesmo se o código errar.
- Canal de log `banking`, mensagem fixa com `[INFO]`, `[WARN]`, `[ERRO]`, sem senha, token ou documento inteiro.
- Simulador desligado por `.env` some com as rotas (404).
- Nenhum segredo no repositório: `APP_KEY` vazia no `.env.example`; `tools/conferir-publicacao.sh` varre por caminho da máquina, e-mail e nome do dono.
- Sem pedido a terceiros em tempo de execução.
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
| Fundo do grupo não cobre a carta | A assembleia registra "sem contemplação" e o saldo fica para a próxima |
| Débito automático sem saldo | A parcela fica em atraso; nada é debitado em parte |
| Saldos divergentes | `bank:audit` sai diferente de 0 e aponta a conta; o CI roda o comando depois de cada suíte |
| Dado antigo da carteira | `bank:import-legacy` lança o saldo de cada carteira antiga como saldo inicial, uma vez (chave `legacy-opening:{wallet}`) |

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

- Push, PR, merge, Pages e a primeira execução do CI (é ela que prova o MySQL).
- Autorizar apagar o que ficou sem uso: tabela `wallet_transactions`; colunas `wallets.available_balance`, `wallets.pending_balance`, `wallet_holds.amount`, `withdrawal_requests.amount`, `withdrawal_requests.transaction_id`.
- Conferir a licença do `livewire/flux` antes de publicar.
- Decidir o nome público (FinPay na tela, `banking` no repositório).
- Trocar a `APP_KEY` de qualquer ambiente que tenha usado a que estava no `.env.example`.
