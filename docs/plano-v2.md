# banking: plano da v2

Pedido do dono: "do banking, e se tiver o reembolso, compra cancelada no cartao, bloqueio de conta, fraude etcc, observalidade, logs, auditoria".

Leia antes `docs/objetivo.md`, `docs/arquitetura.md` e `docs/decisoes.md`. Este plano não repete o que está lá: só diz o que entra, onde encosta no que existe e como se prova. Tudo é simulado. Nenhuma ligação com bandeira de cartão, Pix ou Banco Central de verdade.

## 1. O que existe hoje, lido no código

| Peça | Onde | Como a v2 usa |
|---|---|---|
| Livro-caixa de partida dobrada, só acréscimo | `LedgerService::post`, gatilhos nas tabelas | Todo dinheiro novo passa por ele. Nenhum outro lugar escreve saldo |
| Chave de idempotência e impressão digital | `LedgerService`, `MovesMoney::$operationKey` | Mesma regra em toda operação nova. O que não tem lançamento (autorização de compra, pedido segurado) ganha chave própria com índice único |
| Ordem única de travas: cliente antes do banco, por id | `LedgerService::accountIds`, T7.15 | Seção 8 estende a mesma ordem, sem exceção |
| `UPDATE` condicional para todo estado | Arquitetura, seção 4 | Limite do cartão, valor devolvido da compra, estado de cada caso |
| Retenção como movimento `customer` → `held` | `HoldService`, `wallet_holds` | Antifraude e bloqueio de valor usam `HoldService` como está. Não nasce conta contábil nova para reter |
| `RecentConfirmation` (15 minutos) | `ConfirmsIdentity`, `MovesMoney` | Exigida também em toda decisão de operador |
| `BusinessDate` e rotina do dia | `bank:run-day`, `BusinessDayStarted` | Prazos de fatura, contestação, análise e retenção contam em dia contábil, para o simulador conseguir avançar |
| Simulador | cartão amarelo em cada tela, `simulator()` | Faz o papel da loja no cartão |
| `bank:audit` | `LedgerAudit` | Passa a conferir também a trilha de auditoria |
| Devolução de Pix total e parcial | `PixRefundService`, `pix_payments.refunded_cents` | O Pix contestado por golpe devolve pelo mesmo contador e pela mesma tabela `pix_refunds` |
| Matriz de ações, isolamento, chave vazia | `ActionMatrixTest`, `IsolationTest`, `EmptyKeyTest` | Toda tela nova entra nas três. A matriz já reprova ação pública fora da lista |
| Design system | `resources/views/components/bank/`, tokens em `app.css` | Reaproveitado. O sistema só tem tema claro: a v2 não cria tema escuro |

Não existe: cartão, bloqueio de conta, antifraude, contestação, papel de operador, trilha de quem fez o quê, identificador de pedido nos logs, indicadores.

Código porco que a v2 encosta e conserta de passagem, só onde mexe:

- `app/Livewire/Settings/Security/Password.php`: mensagem de log começa com `getMessage()`, variável `$e`, sem `strict_types`. A fase 1 grava ali o evento de troca de senha e arruma o log.
- `AuthController::confirmSudo2FA`: loga confirmação de identidade no canal `daily`. Vai para `auth`.
- Tela da conta diz "Retido em saques", mas o lance do consórcio já mora na mesma conta `held`. Com antifraude e bloqueio de valor a frase fica errada de vez. Vira "Retido", com a divisão por motivo.

## 2. Decisões de desenho

| # | Decisão | Alternativa e motivo |
|---|---|---|
| V1 | O bloqueio de conta é conferido dentro de `LedgerService::post`, olhando o tipo do lançamento e as pernas de débito em `customer:*` | Conferir em cada serviço: a rotina do dia, o acordo e a assembleia debitam por caminhos diferentes, e um deles ficaria de fora. É a mesma ideia do `RecentConfirmation`: o que não dá para esquecer |
| V2 | Só débito em `customer:*` é barrado. Crédito entra sempre. O que já estava em `held` antes do bloqueio segue o destino dele | Barrar débito em `held`: o lance retido de uma conta bloqueada faria o livro recusar, e a assembleia do grupo inteiro seria desfeita todo dia (regra atual da assembleia) |
| V3 | A exceção de bloqueio estende `WalletException` | As quatro rotinas do dia já capturam `WalletException` e seguem. Exceção nova pararia o dia no meio |
| V4 | Bloqueio de valor e retenção do antifraude movem o dinheiro para `held` pelo `HoldService` | Guardar só um número "reservado": o retido deixaria de ser saldo de verdade, e a conferência "retido = o que está esperando" dos testes pararia de valer |
| V5 | Decidir um valor retido é: liberar a retenção e executar a operação, na mesma transação | Lançamento direto de `held` para o destino: pediria tipo novo e mudaria `PixPaymentService`. Liberar e executar usa os dois caminhos que já existem. O extrato mostra as três linhas, que é o que aconteceu |
| V6 | Autorização de compra não é lançamento. Reserva limite em `cards.used_cents`, por `UPDATE` condicional | Lançar em conta de compensação: nenhum dinheiro andou. A regra "dinheiro só por partida dobrada" vale a partir da confirmação |
| V7 | A loja de fora é a conta `settlement`, que já é "o mundo de fora" | Conta de lojistas a pagar: não há lojista no sistema |
| V8 | Estorno sempre vira crédito na fatura aberta. Parcela que ainda não fechou é anulada na própria fatura dela | Reabrir fatura fechada ou paga: fatura fechada não muda, como o livro-caixa |
| V9 | O cartão simulado não tem número completo nem CVV. Só os 4 dígitos finais, sorteados, e a bandeira "Simulada" | Gerar número com dígito verificador: é guardar dado que parece de cartão sem nenhum uso. Compra nasce no simulador, não de número digitado |
| V10 | Cancelamento e estorno são atos da loja (simulador). O caminho do cliente é a contestação. **Mudou em 26/12/2026, a pedido do dono:** o cliente também cancela, até a loja confirmar (V2.18 em `docs/decisoes/V2.md`) | Botão "cancelar compra" para o cliente: portador não cancela autorização nem estorna; ele contesta. É assim no cartão de verdade |
| V11 | Papel é uma coluna `users.role`. Operador nasce por comando, não por tela | Tabela de papéis e permissões: são dois papéis. Tela de promover operador é a mais perigosa do sistema e ninguém pediu |
| V12 | Trilha de auditoria em tabela própria, encadeada por hash, com uma linha de cabeça travada a cada acréscimo | Pacote de auditoria: dependência nova, e nenhum encadeia. Ler a última linha sem trava: dois acréscimos juntos bifurcam a corrente |
| V13 | Antes e depois são gravados como texto JSON canônico (chaves em ordem), não em coluna JSON | O PostgreSQL reordena as chaves do JSONB, e o hash recalculado não bateria |
| V14 | A trilha grava decisões e mudanças de segurança. Pagamento de cliente não entra: já está no livro-caixa, e o log liga o pedido ao lançamento | Um evento por lançamento: dobraria as escritas e poria os 40 processos da corrida na fila da cabeça da corrente |
| V15 | Identificador de pedido pelo `Context` do Laravel | Processor próprio do Monolog: o `Context` já entra em todo log e já viaja para a fila, sem código |
| V16 | Log em JSON pelo `JsonFormatter` que vem com o Monolog, no formato nativo dele | Formatter próprio para renomear campos: código para manter sem ganho |
| V17 | Antifraude por pontos, com cada regra e cada limiar em `config/fraud.php` e na tela Parâmetros | Regras em tabela, editáveis por tela: é outro produto. Modelo estatístico: não é explicável |
| V18 | A triagem roda dentro de `TransferService` e `PixPaymentService`, antes do lançamento | Na tela: a ação do Livewire é chamável pelo navegador, e outro chamador pularia a regra |
| V19 | "Troca recente de senha" é lida da trilha de auditoria | Coluna `users.password_changed_at`: a trilha já tem o evento e é à prova de alteração |
| V20 | Reembolsos é uma leitura de quatro tabelas que já existem, juntada em PHP | Tabela `refunds` unificada: segundo lugar com a mesma verdade |
| V21 | Pix contestado só entre contas deste banco | Simular a resposta do outro banco: é inventar o comportamento de quem não existe. Fica nos limites |
| V22 | `/saude` é rota própria, em JSON, que só diz `ok` ou `falha` | Usar `/up`: não olha o banco de dados e, com `APP_DEBUG`, a página de erro mostra dado interno |

## 3. Tabelas novas

Só acréscimo. Uma coluna em tabela existente: `users.role`. Cada fase copia a lista dela para `docs/decisoes.md`.

| Fase | Tabela | Colunas que importam | Garantia no banco |
|---|---|---|---|
| 1 | `users` (acréscimo) | `role` `customer` ou `operator`, padrão `customer` | |
| 1 | `audit_events` | `occurred_at` (texto ISO em UTC), `actor_type` (`user`, `system`), `actor_id`, `actor_role`, `event`, `subject_type`, `subject_id`, `wallet_id`, `reason`, `before`, `after` (texto JSON canônico), `ip`, `request_id`, `previous_hash`, `hash` | `previous_hash` e `hash` únicos; gatilho recusa `UPDATE` e `DELETE`, nos três bancos, como no livro-caixa |
| 1 | `audit_head` | `last_event_id`, `last_hash`. Uma linha só, nascida com o hash de origem | |
| 1 | `account_blocks` | `wallet_id`, `type` (`total`, `outbound`, `amount`), `status` (`active`, `released`), `reason_code`, `internal_note`, `amount_cents`, `pending_cents`, `origin_type`, `origin_id`, `created_by`, `released_by`, `released_at`, `release_note` | `CHECK (pending_cents >= 0)`; índice `(wallet_id, status)` |
| 1 | `account_block_holds` | `account_block_id`, `wallet_hold_id` único | Liga o bloqueio de valor às retenções que ele fez |
| 2 | `cards` | `wallet_id` único, `last4`, `status` (`active`, `blocked`), `limit_cents`, `used_cents`, `closing_day` | Sem coluna de número nem de CVV |
| 2 | `card_purchases` | `card_id`, `request_key`, `merchant_name`, `amount_cents`, `installments`, `status` (`authorized`, `captured`, `cancelled`, `expired`, `declined`), `decline_reason`, `returned_cents`, `authorized_on`, `captured_on`, `capture_transaction_id` | Único `(card_id, request_key)`; `CHECK (returned_cents BETWEEN 0 AND amount_cents)` |
| 2 | `card_invoices` | `card_id`, `number`, `closes_on`, `due_on`, `status` (`scheduled`, `open`, `closed`, `paid`, `overdue`), `paid_transaction_id` | Único `(card_id, number)` |
| 2 | `card_invoice_items` | `card_invoice_id`, `card_purchase_id`, `installment_number`, `kind`, `amount_cents` com sinal, `description`, `ledger_transaction_id` | Só acréscimo, por gatilho |
| 2 | `card_refunds` | `card_purchase_id`, `amount_cents`, `ledger_transaction_id` único | |
| 3 | `fraud_reviews` | `wallet_id`, `request_key`, `operation` (`transfer`, `pix`, `card_purchase`), `amount_cents`, `payload` (destino e dados do pedido, sem dado sensível), `score`, `hits`, `status` (`pending`, `approved`, `rejected`, `expired`, `denied`), `wallet_hold_id` único, `expires_on`, `decided_by`, `decided_at`, `decision_note`, `result_transaction_id` | Único `(wallet_id, request_key)` |
| 3 | `pix_med_cases` | `protocol` único, `pix_payment_id` único, `payer_wallet_id`, `receiver_wallet_id`, `situation`, `description`, `requested_cents`, `account_block_id`, `status`, `analysis_due_on`, `refunded_cents`, `pix_refund_id`, `decided_by`, `decided_at`, `decision_note` | Um caso por Pix, para sempre |
| 4 | `card_disputes` | `protocol` único, `card_purchase_id` único, `reason`, `description`, `amount_cents`, `status` (`open`, `won`, `lost`, `won_by_timeout`), `due_on`, `provisional_transaction_id` único, `result_transaction_id` único, `decided_by`, `decided_at`, `decision_note` | Uma contestação por compra, para sempre |

Plano de contas, três naturezas novas em `AccountKind`:

| Código | Natureza | Pode ficar negativa | Fase |
|---|---|---|---|
| `card_receivable:{card}` | O que o portador deve ao banco. Positiva quando o banco é que deve (crédito de estorno) | Sim | 2 |
| `disputes_provisional` | Crédito provisório adiantado, à espera do resultado | Sim | 4 |
| `dispute_losses` | Contestação que o banco pagou do bolso | Sim | 4 |

Tipos novos em `transaction_types`: `card_purchase`, `card_refund`, `card_invoice_payment`, `card_credit_cashout` (fase 2); `card_dispute_provisional`, `card_dispute_won`, `card_dispute_lost` (fase 4). Bloqueio de valor, antifraude e Pix contestado não criam tipo: usam `hold`, `hold_release`, `transfer`, `pix` e `pix_refund`.

## 4. Fluxos, passo a passo

Em todo fluxo com lançamento vale a ordem da arquitetura: `post`, parar se vier repetido, e só então o `UPDATE` condicional do registro. Zero linhas afetadas desfaz tudo.

### 4.1 Bloqueio de conta (fase 1)

Bloquear: operador abre a conta → escolhe o tipo, o motivo público (lista fechada) e escreve a nota interna → confirma a identidade → transação: trava a conta `customer` da carteira → grava `account_blocks` → no tipo `amount`, retém `min(saldo, valor)` com `HoldService` e guarda o que faltou em `pending_cents` → grava o evento na trilha. Resultado: a conta passa a recusar o que a tabela abaixo diz, e a pessoa vê o aviso na tela da conta.

Desbloquear: operador escreve o motivo → transação: trava a conta → `UPDATE account_blocks SET status = 'released' WHERE id = ? AND status = 'active'` → libera cada retenção do bloqueio → evento. Bloqueio que nasceu de um caso (Pix contestado) não se desbloqueia por aqui: sai pelo resultado do caso.

Conferência, em `LedgerService::post`: depois de a conta do cliente estar travada e antes de gravar a chave, para cada perna de débito em `customer:{carteira}`, lê os bloqueios ativos da carteira com leitura travada (no MySQL a leitura comum enxerga a foto de antes da espera). Recusa com `AccountBlockedException`, sem dizer o motivo interno.

| O que a pessoa faz | Sem bloqueio | Só saída (`outbound`) | Total (`total`) | Valor (`amount`) capturado inteiro | Valor com parte faltando |
|---|---|---|---|---|---|
| Receber (depósito, Pix, transferência, carta, estorno) | Sim | Sim | Sim, e fica parado | Sim | Sim, e a rotina captura o que falta |
| Transferir, Pix, saque, lance, compra no cartão, contratar empréstimo | Sim | Não | Não | Sim, com o saldo livre | Não |
| Pagar dívida na mão (parcela, acordo, fatura) | Sim | Sim | Não | Sim | Não |
| Débito automático da rotina do dia | Sim | Sim | Não: a parcela atrasa e os encargos correm | Sim | Não |
| Devolver um Pix recebido | Sim | Sim | Sim | Sim | Sim |
| O que já estava retido (saque pedido, lance, operação segurada) | Segue | Segue | Segue | Segue | Segue |
| Entrar, ver saldo, extrato e o aviso do bloqueio | Sim | Sim | Sim | Sim | Sim |

Os tipos de lançamento de cada linha ficam em `config/blocks.php` (`debt_kinds`, `always_kinds`). Tipo que não está em nenhuma lista é saída voluntária: lançamento novo nasce barrado, não liberado.

Captura do que falta: a rotina do dia, antes de qualquer outra, e a abertura do caso pelo operador retêm o que entrou desde então, até completar o valor. Simplificação: a captura não acontece no instante do crédito. Enquanto falta, nada sai da conta, então o dinheiro não escapa; o custo é a conta ficar sem saída até a próxima captura.

O que a pessoa vê: "Sua conta está com bloqueio de saída desde 26/12/2026. Motivo: conferência de segurança. Você continua recebendo e pagando suas dívidas. Transferência, Pix, saque e compra no cartão ficam parados até a conferência terminar." Nunca aparece a nota interna, o nome do operador, a regra que disparou nem o protocolo do caso de outra pessoa.

### 4.2 Cartão (fase 2)

Pedir cartão: conta aberta, um cartão por conta → nasce `active`, com limite de exemplo de `config/cards.php`, os 4 dígitos finais e a primeira fatura `open`.

Compra (simulador, papel da loja): loja, valor e parcelas de 1 a 12 → confere bloqueio da conta, cartão `active`, nenhuma fatura `overdue` → `UPDATE cards SET used_cents = used_cents + ? WHERE id = ? AND status = 'active' AND used_cents + ? <= limit_cents` → grava a compra `authorized`. Zero linhas: grava a compra `declined` com o motivo ("limite insuficiente", "cartão bloqueado"). Nenhum lançamento.

Cancelamento antes da confirmação (cliente ou simulador): `UPDATE card_purchases SET status = 'cancelled' WHERE id = ? AND status = 'authorized'` → devolve o limite. Nenhum lançamento, nada na fatura.

Autorização que ninguém confirma: a rotina do dia a expira depois de 7 dias e devolve o limite.

Confirmação (simulador): trava a linha da compra → `post` `card_purchase` (`card_receivable` contra `settlement`) → compra `captured` → uma linha por parcela: a primeira na fatura aberta, as outras nas seguintes, que nascem `scheduled`. O centavo que sobra da divisão vai na última parcela, como no consórcio. Cartão bloqueado depois da autorização não impede a confirmação.

Estorno total ou parcial (simulador), só de compra `captured`: `post` `card_refund` (`settlement` contra `card_receivable`) → `UPDATE card_purchases SET returned_cents = returned_cents + ? WHERE id = ? AND returned_cents + ? <= amount_cents` → `card_refunds` → devolve o limite → linhas na fatura: percorre as parcelas da última para a primeira; parcela em fatura `scheduled` ou `open` ganha uma linha negativa na mesma fatura; o que cair em fatura `closed`, `paid` ou `overdue` soma numa linha de crédito na fatura aberta. Vale igual para compra à vista.

Fechamento (rotina do dia, no começo do dia `closes_on`): fatura `open` → `closed`, a seguinte vira `open`. Total zero ou negativo: fecha como `paid`; o negativo é levado para a seguinte por duas linhas que se anulam (mais na que fecha, menos na que abre), sem lançamento.

Pagamento: só o total da fatura `closed` ou `overdue`, com confirmação recente → `post` `card_invoice_payment` (`customer` contra `card_receivable`) → linha de pagamento → fatura `paid` → devolve o limite. Passou de `due_on` sem pagar: a rotina marca `overdue` e o cartão não autoriza compra nova. A v2 não cobra juros nem multa de fatura.

Crédito parado: quando `card_receivable` fica positiva e a pessoa não compra mais, "Receber crédito na conta" lança `card_credit_cashout` (`card_receivable` contra `customer`) pelo saldo credor inteiro.

Bloquear e desbloquear o cartão (cliente): `UPDATE cards SET status = ? WHERE id = ? AND status = ?`, com evento na trilha. Desbloquear pede confirmação recente; bloquear não, porque quem perdeu o cartão tem pressa.

### 4.3 Antifraude (fase 3)

Entra em transferência, Pix enviado e compra no cartão. Saque fica de fora: já fica retido até o banco liquidar.

1. O serviço confere o bloqueio da conta. Bloqueada, recusa antes de avaliar.
2. Procura `fraud_reviews` pela chave do pedido. Achou: devolve a mesma resposta de antes, sem avaliar de novo e sem segunda retenção.
3. Soma os pontos das regras da seção 9.
4. Abaixo de `hold_at`: segue para o lançamento normal. Nada é gravado, só o log.
5. De `hold_at` até abaixo de `deny_at`: retém o valor com `HoldService`, consome o limite do Pix, grava `fraud_reviews` `pending` com prazo, evento `fraud.held`. A tela mostra "Seguramos esta operação para conferência. Você tem resposta até 28/12/2026. O valor está separado na sua conta e não some." Na compra do cartão não há o que reter: vira recusa.
6. A partir de `deny_at`: grava `fraud_reviews` `denied` em transação própria, para o registro ficar mesmo com a operação desfeita, evento `fraud.denied`, e recusa com "Não foi possível concluir esta operação."

Decisão do operador, com motivo e confirmação recente:

- Aprovar: trava o registro → `UPDATE fraud_reviews SET status = 'approved' WHERE id = ? AND status = 'pending'` → libera a retenção → executa a operação original com a chave original, sem nova triagem. Tudo numa transação. Se a conta foi bloqueada nesse meio, se o destino fechou ou se a chave Pix trocou de dono, a aprovação é recusada e só resta rejeitar.
- Rejeitar: muda o estado → libera a retenção. O dinheiro volta para o disponível.
- Prazo vencido: a rotina do dia rejeita com o motivo "prazo vencido". Nunca aprova sozinha.

### 4.4 Pix contestado por golpe (fase 3)

Fonte: Banco Central, Guia de implementação dos procedimentos de devolução no Pix, com ênfase no Mecanismo Especial de Devolução, versão 4.4 (seções 4.2.3, 4.2.4, 4.2.5 e 6), lido em 26/12/2026 (seção 15).

1. Quem pagou abre o comprovante do Pix e escolhe "Contestar por golpe". Só Pix entre contas deste banco, de até 80 dias, com valor ainda não devolvido, sem caso anterior.
2. Escolhe a situação: golpe, invasão de conta, coerção, acesso fraudulento ou outro. "Outro" pede descrição de até 2.000 caracteres. Sem pedir documento e sem análise de mérito nesta hora.
3. Transação: grava o caso `analysing` com protocolo e prazo de 7 dias → bloqueio de valor (seção 4.1) na conta de quem recebeu, pelo que resta devolver do Pix → evento `pix.med_opened`. A pessoa vê protocolo, prazo e o aviso de que a devolução depende de haver saldo na conta de quem recebeu.
4. Quem recebeu vê, na conta dele, que há um valor bloqueado por contestação de um Pix recebido, qual Pix e até quando. Não vê quem analisa nem o relato de quem pagou. Enquanto o caso está aberto, ele não devolve esse Pix por conta própria: a devolução sai pelo resultado.
5. O operador analisa em até 7 dias corridos e decide com motivo.
   - Aceita: encerra o bloqueio → libera as retenções → `post` `pix_refund` de quem recebeu para quem pagou, pelo que estava retido, com `reverses_id` no Pix original → `UPDATE pix_payments SET refunded_cents = refunded_cents + ?` condicional → `pix_refunds`. Tudo numa transação. Estado: `refunded` se devolveu tudo, `partially_refunded` se devolveu parte, `no_balance` se não havia nada.
   - Rejeita: encerra o bloqueio e libera as retenções. Estado `rejected`.
6. Quem pagou pode desistir enquanto está em análise: estado `cancelled`, bloqueio liberado.
7. Sete dias sem decisão: a rotina libera o bloqueio. Estado `expired`. O painel conta isso como falha do banco.

Onde simplifica, em relação ao Guia:

| No Pix de verdade | Aqui |
|---|---|
| O banco de quem pagou abre uma Recuperação de Valores no DICT; o banco de quem recebeu responde | Um banco só faz os dois papéis; não há DICT |
| Rastreia e bloqueia também nas contas para onde o dinheiro seguiu | Só a conta que recebeu o Pix original |
| Depois de aceita, o banco de quem pagou tem 72 horas para pedir a devolução, e o de quem recebeu, 6 horas para devolver | Aceitar já devolve, na mesma transação |
| Crédito novo durante a análise é bloqueado na hora | É capturado na rotina do dia e quando o operador abre o caso; até lá a conta fica sem saída |
| Aceitar gera marcação de fraude no DICT | Vira regra do antifraude: destino com caso aceito é recusado. Bloquear a conta é decisão separada do operador |
| Quem recebeu pode contestar a devolução | Não entra |
| Vale para Pix entre bancos | Só entre contas deste banco |
| Erro de digitação e desacordo comercial não são caso de MED | A tela diz isso antes de abrir; quem julga o mérito é o operador |

### 4.5 Contestação de compra (fase 4)

**Mudou em 27/12/2026, por decisão do dono:** o limite não volta na abertura, só quando a pessoa ganha (V4.2, V4.21 e V4.22 em `docs/decisoes/V4.md`).

1. O cliente abre a compra `captured`, em até 90 dias da confirmação, e escolhe o motivo: não reconheço, não recebi, cobrança em dobro, valor errado, cancelei e não fui estornado. Descrição de até 500 caracteres. Valor: de 1 centavo até o que resta da compra.
2. Transação: `UPDATE card_purchases SET returned_cents = returned_cents + ?` condicional → `post` `card_dispute_provisional` (`disputes_provisional` contra `card_receivable`) → linha negativa "Crédito provisório" na fatura aberta, com o limite ainda tomado → caso `open` com protocolo e prazo de 30 dias → evento.
3. Operador decide, com motivo:
   - A favor: `post` `card_dispute_won` (`settlement` contra `disputes_provisional`) → devolve o limite. O crédito fica.
   - Contra: `post` `card_dispute_lost`, com `reverses_id` no provisório (`card_receivable` contra `disputes_provisional`) → linha positiva "Crédito provisório desfeito" na fatura aberta → `returned_cents` volta. O limite não muda.
4. Trinta dias sem decisão: a rotina fecha a favor do cliente, e o custo é do banco (`dispute_losses` contra `disputes_provisional`). O limite volta. Estado `won_by_timeout`.

Enquanto a contestação está aberta, o estorno da loja só cabe no que sobrou da compra: o mesmo contador `returned_cents` serve aos dois.

### 4.6 Reembolsos (fase 4)

Tela de leitura do cliente, com os últimos 90 dias, em ordem de data:

| Linha | De onde vem | Estado e prazo |
|---|---|---|
| Pix devolvido a você | `pix_refunds` de Pix que a pessoa pagou | Concluído, com link para o comprovante |
| Pix contestado por golpe | `pix_med_cases` em que a pessoa é quem pagou | Em análise até a data; devolvido; devolvido em parte, com o valor; sem saldo; rejeitado; cancelado; prazo vencido |
| Compra cancelada | `card_purchases` `cancelled` ou `expired` | Limite devolvido |
| Estorno de compra | `card_refunds` | Crédito na fatura, com o número dela |
| Contestação de compra | `card_disputes` | Crédito provisório até a data; a seu favor; contra você, com o crédito desfeito |

### 4.7 Auditoria e observabilidade (fases 1 e 4)

Acréscimo na trilha (`AuditTrail::record`), sempre o último passo da transação de quem chama: trava a linha de `audit_head` → monta o texto canônico → `hash = sha256(previous_hash + texto)` → insere → atualiza a cabeça → escreve a mesma linha no log `audit`. Se a transação de fora desfaz, o evento some junto: a ação não aconteceu.

`bank:audit`: depois do livro-caixa, percorre `audit_events` por id, recalcula cada hash, confere o encadeamento e compara o último com a cabeça. A linha "N lançamentos conferidos. O livro-caixa fecha." continua igual, porque o CI procura por ela; vem depois "N eventos de auditoria conferidos. A trilha fecha." Qualquer falha diz o id e sai com erro.

Identificador de pedido: um middleware no começo do grupo `web` põe `request_id` (UUID gerado no servidor) no `Context` e devolve em `X-Request-Id`. Depois da autenticação entra `user_id`. Em comando do Artisan entra `run_id`; a rotina do dia acrescenta `business_date` a cada dia. O `Context` viaja sozinho para a fila. Cabeçalho `X-Request-Id` que chega de fora é ignorado.

## 5. Lançamentos de cada caso

Positivo é crédito na conta, negativo é débito. Toda linha soma zero.

**Cartão.** Compra de R$ 300,00 em 3 vezes no cartão 7, da conta 12.

| # | Momento | `card_receivable:7` | `settlement` | `customer:12` | Limite em uso depois |
|---|---|---|---|---|---|
| 1 | Autorização | | | | 300,00 |
| 2 | Confirmação | −300,00 | +300,00 | | 300,00 |
| 3 | Paga a fatura 1 | +100,00 | | −100,00 | 200,00 |
| 4 | Estorno total, com a fatura 1 já paga | +300,00 | −300,00 | | −100,00 |
| 5 | Recebe o crédito na conta | −100,00 | | +100,00 | 0,00 |

Depois do passo 4 o banco deve R$ 100,00 à pessoa. As faturas ficam assim:

| Fatura | Linhas | Total |
|---|---|---|
| 1, paga | Parcela 1 de 3 +100,00; pagamento −100,00 | 0,00 |
| 2, aberta | Parcela 2 de 3 +100,00; estorno da parcela 2 −100,00; crédito do estorno da parcela 1 −100,00; crédito recebido na conta +100,00 | 0,00 |
| 3, agendada | Parcela 3 de 3 +100,00; estorno da parcela 3 −100,00 | 0,00 |

Sem o passo 5, a fatura 2 fecharia em −R$ 100,00, como paga, e o crédito seguiria para a 3.

Estorno parcial de R$ 150,00 na mesma compra, com a fatura 1 fechada: `settlement` −150,00, `card_receivable:7` +150,00. Linhas: −100,00 na fatura 3 e −50,00 na fatura 2. A parcela 1 não é tocada.

Cancelamento antes da confirmação: nenhum lançamento; o limite em uso volta de 300,00 para 0,00.

**Contestação.** Compra à vista de R$ 250,00, fatura já paga.

| Momento | `card_receivable:7` | `disputes_provisional` | `settlement` | `dispute_losses` |
|---|---|---|---|---|
| Crédito provisório | +250,00 | −250,00 | | |
| Ganha | | +250,00 | −250,00 | |
| Perde (desfaz o provisório) | −250,00 | +250,00 | | |
| Prazo vence sem decisão | | +250,00 | | −250,00 |

Depois de perder, `card_receivable:7` volta ao que era, `disputes_provisional` zera, e a fatura aberta ganha +R$ 250,00.

**Pix contestado.** Pix de R$ 500,00 da conta 12 para a conta 30. Na hora do pedido a conta 30 tem R$ 200,00; no dia seguinte recebe R$ 150,00.

| # | Momento | `customer:30` | `held:30` | `customer:12` |
|---|---|---|---|---|
| 1 | Pedido: retém o que há | −200,00 | +200,00 | |
| 2 | Captura do crédito novo | −150,00 | +150,00 | |
| 3 | Aceita: libera as duas retenções | +350,00 | −350,00 | |
| 4 | Aceita: devolve | −350,00 | | +350,00 |

`pix_payments.refunded_cents` vai a 350,00 e o caso fica `partially_refunded`. Rejeitada: só a linha 3. Conta zerada do começo ao fim: nenhum lançamento e caso `no_balance`.

**Antifraude.** Transferência de R$ 5.000,00 da conta 12 para a 30, segurada.

| Momento | `customer:12` | `held:12` | `customer:30` |
|---|---|---|---|
| Segura | −5.000,00 | +5.000,00 | |
| Aprova: libera | +5.000,00 | −5.000,00 | |
| Aprova: transfere | −5.000,00 | | +5.000,00 |
| Rejeita ou vence | +5.000,00 | −5.000,00 | |

**Bloqueio de valor.** R$ 400,00 numa conta com R$ 250,00: retém 250,00 (`customer` −250,00, `held` +250,00) e ficam faltando 150,00. Entram R$ 500,00: a captura retém mais 150,00. Desbloqueio: duas liberações, de 250,00 e de 150,00.

## 6. Estados e transições

Toda troca é `UPDATE ... WHERE status = <anterior>`. Estado final não muda.

| Registro | Transições |
|---|---|
| `account_blocks` | `active` → `released` |
| `cards` | `active` ⇄ `blocked` |
| `card_purchases` | `authorized` → `captured`, `cancelled` ou `expired`. `declined` nasce final |
| `card_invoices` | `scheduled` → `open` → `closed` → `paid`; `closed` → `overdue` → `paid`; `open` → `paid` quando fecha em zero ou crédito |
| `fraud_reviews` | `pending` → `approved`, `rejected` ou `expired`. `denied` nasce final |
| `pix_med_cases` | `analysing` → `refunded`, `partially_refunded`, `no_balance`, `rejected`, `cancelled` ou `expired` |
| `card_disputes` | `open` → `won`, `lost` ou `won_by_timeout` |

## 7. Papéis e permissões

| Ação | Cliente | Operador | Simulador | Rotina do dia |
|---|---|---|---|---|
| Mover o próprio dinheiro, pedir cartão, pagar fatura | Sim | Só na própria conta, como cliente | | |
| Bloquear e desbloquear o próprio cartão | Sim | | | |
| Contestar compra; contestar Pix por golpe; desistir do caso | Sim, das próprias | | | |
| Cancelar compra que a loja não confirmou | Sim, das próprias | | Sim | |
| Ver Reembolsos | Só os próprios | | | |
| Comprar, confirmar e estornar no cartão | | | Sim | Expira autorização |
| Buscar e abrir conta de cliente | | Sim; cada abertura vai para a trilha | | |
| Bloquear e desbloquear conta | | Sim, menos a própria | | Captura o que falta |
| Decidir operação segurada, contestação e Pix contestado | | Sim, menos quando a própria conta é parte | | Só o que vence |
| Ver a trilha de auditoria, saúde e indicadores | | Sim | | |
| Tornar alguém operador | | Não | | Só por `php artisan bank:operator` |

Regras do operador, conferidas dentro de cada ação (o Livewire não reaplica o middleware da rota):

- Quem não é operador recebe 404 em `/operador/*` e em toda ação dos componentes de lá, não 403.
- Toda decisão exige motivo de 10 a 500 caracteres e confirmação de identidade de até 15 minutos.
- Operador não decide nada em que a conta dele é parte: dono da conta, pagador ou recebedor do caso. Não bloqueia nem desbloqueia a si mesmo.
- O papel é lido do banco a cada ação: quem perdeu o papel com a tela aberta é recusado no clique seguinte.
- Operador não move dinheiro de cliente, não vê senha e vê documento mascarado.

## 8. Ordem de travas

Uma ordem só, para toda transação nova:

1. A linha do registro que está sendo decidido (compra, caso, análise, bloqueio), quando há mais de um interessado. É a regra do saque (T7.3).
2. As contas de cliente, `customer` e `held`, em ordem crescente de id.
3. A leitura travada de `account_blocks` da carteira.
4. As contas do banco, em ordem crescente de id.
5. A chave de idempotência e as partidas.
6. Os `UPDATE` condicionais: `cards`, `card_purchases`, `card_invoices`, `pix_payments`, estado do caso.
7. `audit_head`, sempre por último.

Quem faz mais de um lançamento na mesma transação (aprovar operação segurada, aceitar Pix contestado, desbloquear, capturar) trava no começo todas as contas de cliente que vai tocar, como o aceite de acordo e a assembleia já fazem. Bloquear e desbloquear travam a conta `customer` antes de gravar `account_blocks`: é isso que põe o bloqueio e o débito em fila.

A branch `work/impasse` muda este trecho de `LedgerService` (trava as contas antes da chave, e cria `lockAccounts`). Se ela estiver em `origin/main` quando a fase 1 começar, entra por merge e os passos 2 a 4 usam `lockAccounts`. Se não estiver, a conferência do bloqueio vem logo depois do `UPDATE` de saldo da conta do cliente, que é o que a trava na `main` de hoje. A fase que encontrar a `work/impasse` na `main` faz o merge antes de continuar.

## 9. Regras antifraude

Valores de exemplo, em `config/fraud.php`, com fonte "Definido pelo projeto", listados na tela Parâmetros.

| Regra | Dispara quando | Pontos |
|---|---|---|
| `unusual_amount` | O valor passa de 3 vezes a média das saídas dos últimos 30 dias e de R$ 1.500,00. Conta sem saída nos 30 dias: acima de R$ 2.000,00 | 40 |
| `velocity` | 5 ou mais saídas nos últimos 10 minutos, contando as seguradas | 50 |
| `velocity_burst` | 10 ou mais saídas nos últimos 10 minutos | 100 |
| `new_destination` | Nunca houve envio para essa conta ou chave | 20 |
| `night` | Das 20h às 6h, hora real, a mesma janela do limite noturno do Pix | 20 |
| `recent_credential_change` | Senha ou 2FA trocados nas últimas 24 horas (lido da trilha) | 50 |
| `flagged_destination` | O destino tem Pix contestado aceito | 100 |

| Soma | Decisão |
|---|---|
| Até 59 | Libera |
| De 60 a 99 | Segura para análise, por 1 dia contábil |
| 100 ou mais | Recusa |

Exemplos: destino novo à noite, 40: libera. Valor fora do hábito para destino novo, 60: segura. Senha trocada hoje e destino novo, 70: segura. Senha trocada, valor fora do hábito e destino novo, 110: recusa. Dez envios em dez minutos: recusa.

Cada decisão guarda as regras que dispararam com o número medido ("valor 4,2 vezes a média", "6 saídas em 10 minutos"). O operador vê isso; o cliente não.

A triagem tem uma chave, `BANKING_FRAUD_SCREENING`, ligada por padrão. No `phpunit.xml` ela fica desligada: os testes de corrida mandam 40 transferências da mesma conta em segundos, e qualquer regra de velocidade as seguraria. Os testes do antifraude ligam a chave, e uma corrida nova roda com ela ligada. No servidor do teste de navegador ela fica ligada, e os valores de exemplo acima têm de deixar passar a jornada que já existe (ela move até R$ 1.000,00). Quem implementa mede antes de fixar.

## 10. Eventos auditados

Antes e depois são montados campo a campo por quem grava, nunca com `toArray()` do modelo.

| Evento | Quem | Antes e depois |
|---|---|---|
| `role.granted`, `role.revoked` | Sistema (comando) | Papel |
| `auth.operator_login` | Operador | |
| `security.password_changed`, `security.password_reset`, `security.two_factor_enabled`, `security.two_factor_disabled` | Cliente | Só o fato, nunca o valor |
| `operator.account_viewed` | Operador | |
| `account.block_created`, `account.block_released` | Operador ou sistema | Tipo, motivo público, valor, quanto foi retido |
| `card.created`, `card.blocked`, `card.unblocked` | Cliente | Estado e final do cartão |
| `card.purchase_cancelled` | Cliente, ou sistema quando foi a loja | Compra, valor, quem cancelou |
| `card.dispute_opened` | Cliente | Compra, valor, motivo |
| `card.dispute_decided` | Operador ou sistema | Estado |
| `pix.med_opened`, `pix.med_cancelled` | Cliente | Pix, valor pedido, quanto foi retido |
| `pix.med_decided` | Operador ou sistema | Estado, valor devolvido |
| `fraud.held`, `fraud.denied` | Sistema | Operação, valor, pontos, regras |
| `fraud.approved`, `fraud.rejected`, `fraud.expired` | Operador ou sistema | Estado |

Nunca entra: senha, segredo de 2FA, token, documento inteiro, chave Pix inteira de terceiro, descrição livre do cliente, nota interna de outro caso. O IP entra, porque "de onde" é parte do pedido.

Limite honesto: a corrente acusa linha alterada, linha removida do meio e linha removida do fim enquanto a cabeça ou o log `audit` discordarem. Quem tem acesso de escrita ao banco, aos gatilhos e aos logs refaz tudo. Para fechar isso, o último hash teria de ser guardado fora da máquina; o `bank:audit` imprime esse hash para quem quiser guardar.

## 11. Formato do log

Canais, todos diários e em JSON de uma linha: `banking` (dinheiro, já existe e muda de texto para JSON), `cards`, `fraud`, `operator`, `audit`. O `auth` continua como está.

```json
{"message":"[WARN] operação segurada para análise","context":{"fraud_review_id":9,"wallet_id":12,"operation":"pix","amount_cents":250000,"score":60,"rules":["unusual_amount","new_destination"]},"level":300,"level_name":"WARNING","channel":"fraud","datetime":"2026-12-26T14:03:11.412345-03:00","extra":{"request_id":"0196f0c2-6b1e-7c3a-9d0e-5b7a1c2d3e4f","user_id":41}}
```

- A mensagem é fixa e começa com `[INFO]`, `[WARN]` ou `[ERRO]`. O que varia vai em `context`.
- `extra.request_id` em todo pedido web; `extra.run_id` em todo comando; `extra.business_date` dentro da rotina do dia; `extra.user_id` quando há sessão.
- Todo log de operação com lançamento leva `ledger_transaction_id`. É a ponte entre o pedido e o livro-caixa.
- Fora do log: senha, token, documento inteiro, chave Pix inteira, corpo de formulário, nota interna, relato do cliente.

## 12. Telas

Tema claro, que é o que o sistema tem. Componentes de `components/bank/`. Alvo de toque de 44 px, foco visível, estado nunca só pela cor, nenhuma rolagem lateral. Em toda tela: vazio (`x-bank.empty`), carregando (`wire:loading` no botão e na lista), erro no campo, sucesso com `x-bank.notice`.

| Tela | Rota | 375 px | 768 px | 1440 px |
|---|---|---|---|---|
| Aviso de bloqueio, na Conta | `/conta` | Faixa acima do saldo, texto inteiro, sem cortar | Igual | Igual, com a largura da folha |
| Cartão | `/cartao` | Cartão desenhado no topo, limite em barra com números, botão de bloquear; faturas e compras em lista de duas linhas | Cartão e limite lado a lado; compras em tabela | Duas colunas: cartão, limite e ações à esquerda; fatura aberta e compras à direita |
| Fatura | `/cartao/faturas/{invoice}` | Linhas em duas linhas (descrição; valor à direita), total e vencimento fixos no fim | Tabela Data, Descrição, Valor | Tabela pautada como o extrato, com o resumo ao lado |
| Contestar compra | `/cartao/compras/{purchase}/contestar` | Etapas: motivo, valor e relato, conferência, protocolo | Mesmo fluxo, em folha central | Igual, com a compra resumida ao lado |
| Contestar Pix | `/pix/contestar/{payment}` | Etapas: situação, relato, conferência, protocolo, com o aviso sobre saldo | Igual | Igual, com o comprovante ao lado |
| Reembolsos | `/reembolsos` | Cartões empilhados: o quê, valor, selo de estado, prazo | Lista de uma linha por item | Tabela Data, O quê, Valor, Estado, Prazo |
| Operação segurada | nas telas de Transferir e Pix | Etapa "Em conferência" no lugar do comprovante, com prazo | Igual | Igual |
| Painel do operador | `/operador` | Quatro contadores empilhados (análises, contestações, Pix contestados, bloqueios) e a saúde em uma linha | Grade de duas colunas | Grade de quatro colunas e as filas mais antigas embaixo |
| Contas | `/operador/contas`, `/operador/contas/{wallet}` | Busca; resultado em cartões; detalhe em seções empilhadas (saldo, bloqueios, cartão, eventos) | Detalhe em duas colunas | Detalhe em três: dados e saldo, bloqueios e ações, eventos da conta |
| Fila de análise | `/operador/analises` | Cartão por operação: valor, regras, prazo; decidir abre folha de baixo com o motivo | Tabela, decisão em folha lateral | Tabela à esquerda e o caso aberto à direita |
| Contestações | `/operador/contestacoes` | Abas Cartão e Pix; cartão por caso | Tabela | Tabela e caso aberto ao lado |
| Auditoria | `/operador/auditoria` | Filtros recolhidos; evento em cartão, com antes e depois ao tocar | Tabela Quando, Quem, O quê, Conta | Tabela e o evento aberto ao lado, com o estado da corrente no topo |
| Saúde | `/operador/saude` | Indicadores empilhados, cada um com número e frase | Grade de duas colunas | Grade de três colunas |

Indicadores da tela de saúde: lançamentos de hoje e dos últimos 7 dias, por tipo; recusas do antifraude e do cartão; valor retido, dividido em saques, lances, antifraude e bloqueios; cada fila com o total e a idade do mais antigo; fila de jobs e jobs falhos; erros de hoje por canal (contador em cache de arquivo, alimentado pelo evento de log); última rotina do dia e quantos dias de atraso; resultado do `bank:audit`, com botão "Conferir agora".

`/saude`, sem login: `{"status":"ok"}` com 200, ou `{"status":"falha"}` com 503. Olha se o banco de dados responde, se a soma dos saldos é zero e se a rotina do dia não está mais de um dia atrasada. Não diz qual das três falhou, nem versão, nem contagem. Limite de 30 pedidos por minuto por IP.

O menu ganha Cartão e Reembolsos, dentro de "Mais" no celular. O operador vê um grupo "Operação" no mesmo layout.

## 13. Casos que o pedido não previu

| # | Caso | O que acontece |
|---|---|---|
| 1 | Estorno maior que a compra, ou parciais que somados passam | O `UPDATE` de `returned_cents` não afeta linha; tudo é desfeito e a tela diz quanto resta |
| 2 | Estorno e contestação na mesma compra | Dividem o mesmo contador. Juntos não passam do valor da compra |
| 3 | Estorno com fatura paga e nenhuma compra depois | Saldo credor, levado de fatura em fatura, que a pessoa pode receber na conta |
| 4 | Autorização que a loja nunca confirma | Expira em 7 dias e devolve o limite |
| 5 | Confirmação chega com o cartão bloqueado | Entra. O bloqueio impede compra nova, não a já autorizada |
| 6 | Loja confirma e cancela ao mesmo tempo | A troca de estado é condicional: uma vence, a outra é recusada |
| 7 | Estorno parcial que não fecha em parcela inteira | Abate da última parcela para a primeira, e a parcela do meio fica com o resto |
| 8 | Fatura fecha em zero ou em crédito | Fecha como paga; o crédito segue para a próxima |
| 9 | Fatura vencida | Cartão não autoriza compra nova. Sem juros nesta versão |
| 10 | Compra no dia do fechamento | A rotina fecha no começo do dia: a compra cai na fatura seguinte |
| 11 | Contestar duas vezes, compra não confirmada, depois de 90 dias, ou acima do que resta | Recusado, com o motivo em cada caso |
| 12 | Perde a contestação com a fatura paga | O valor volta como débito na fatura aberta. O limite não muda |
| 13 | Contestação sem decisão em 30 dias | O cliente ganha e o banco paga |
| 14 | Golpe com a conta de destino zerada | Nada é retido. O caso segue; se entrar dinheiro, é capturado. Aceito sem saldo: `no_balance`, e quem pagou lê "não havia saldo para devolver" |
| 15 | Quem recebeu devolve por conta própria durante a análise | Recusado: a devolução sai pelo resultado |
| 16 | Pix já devolvido em parte | O caso pede só o resto. Devolvido inteiro: não abre |
| 17 | Mesmo Pix contestado duas vezes, ou depois de 80 dias | Recusado; a tela mostra o protocolo que já existe ou o prazo vencido |
| 18 | Quem pagou desiste | Caso cancelado, bloqueio liberado |
| 19 | Operador bloqueando ou desbloqueando a si mesmo | Recusado dentro da ação |
| 20 | Operador é parte do caso (dono, pagador ou recebedor) | Não decide; outro operador decide |
| 21 | Bloqueio durante valor retido | O retido segue. Operação segurada não pode ser aprovada com a conta bloqueada: rejeitar devolve o dinheiro, que fica parado pelo bloqueio |
| 22 | Dois bloqueios na mesma conta | Vale o mais forte. Liberar um não mexe no outro |
| 23 | Bloqueio de valor maior que o saldo | Retém o que há; o resto é capturado depois, e até lá nada sai |
| 24 | Desbloquear o bloqueio de um Pix contestado em análise | Recusado: sai pelo resultado do caso |
| 25 | Conta com bloqueio total e parcela vencendo | Não é debitada; atrasa e os encargos correm. Para a dívida seguir, o operador usa "só saída" |
| 26 | Dois operadores decidem o mesmo caso juntos | Um vence; o outro lê "este caso já foi decidido" |
| 27 | Operação segurada e a chave Pix troca de dono | Não aprova; só rejeita |
| 28 | Reenvio do pedido segurado, com a mesma chave | Mesma resposta, sem segunda retenção |
| 29 | Pessoa tenta de novo, com outra chave, o que foi segurado | Nova avaliação; a segurada conta na regra de velocidade |
| 30 | Limite do Pix consumido por operação depois rejeitada | Não volta naquele dia. Dito na tela |
| 31 | Dois eventos de auditoria ao mesmo tempo | Fila na cabeça da corrente; nenhum se perde nem bifurca |
| 32 | Recusa do antifraude dentro de transação desfeita | O registro e o evento são gravados em transação própria |
| 33 | Identificador de pedido mandado pelo navegador | Ignorado; o servidor gera o dele |
| 34 | Rotina do dia parada | `/saude` responde falha e o painel mostra os dias de atraso |
| 35 | Operador perde o papel com a tela aberta | Recusado no clique seguinte |
| 36 | Seed novo muda o número de conta de quem os testes de navegador usam | Os seeds novos rodam depois dos atuais e só criam conta nova |

## 14. O que foi cortado

| Cortado | Motivo |
|---|---|
| Número completo de cartão, CVV, validade, cartão virtual, segunda via | Nada no pedido usa |
| Juros, multa, rotativo, pagamento parcial ou antecipado de fatura, ajuste de limite | O pedido é cancelamento e estorno. Pagar o total basta para existir "fatura já paga" |
| Pix contestado com outro banco, rastreamento em contas seguintes, contestação da devolução | V21 e seção 4.4 |
| Antifraude no saque | Já fica retido até a liquidação |
| Cliente bloquear a própria conta | O pedido fala do cartão pelo cliente; da conta, pelo operador |
| Dois operadores para aprovar (quatro olhos) | Não pedido; a regra pedida é não decidir a própria conta |
| Tela para criar operador, permissões finas | V11 |
| Um evento de auditoria por pagamento | V14 |
| Tema escuro | O sistema não tem |
| Métricas em Prometheus, tracing distribuído, painel externo | Um servidor só; o identificador de pedido e o JSON bastam |
| Notificação por e-mail ou push | O aviso fica na tela da conta e em Reembolsos |

## 15. Fonte conferida

- Banco Central do Brasil, "Guia de implementação dos procedimentos de devolução no Pix, com ênfase no Mecanismo Especial de Devolução", versão 4.4, com histórico de revisão até 26/10/2026. `https://www.bcb.gov.br/content/estabilidadefinanceira/pix/Guia_MED.pdf`. Lido em 26/12/2026.
- Tirado de lá: contestação de transação de até 80 dias (seções 4.2.4 e 6); bloqueio imediato do valor pedido, ou do saldo inteiro quando é menor, somando créditos novos até completar (4.2.4, passo 3); aviso a quem recebeu (passo 4); 7 dias corridos de análise (passo 5); devolução total, parcial ou rejeitada por falta de saldo (passo 12); fim do monitoramento da conta depois da devolução (4.2.4); o banco não devolve do próprio bolso quando não há saldo (4.2.5); casos que não cabem, como desacordo comercial, terceiro de boa-fé e envio por engano (4.2.3); autoatendimento com as situações, o relato de até 2.000 caracteres, o protocolo e a consulta do andamento (seção 6).
- Não relido artigo por artigo: o Regulamento do Pix (Resolução BCB 1/2020, capítulo XI), que o Guia cita como base.
- Prazos do cartão (7 dias de autorização, 90 dias para contestar, 30 dias de análise) e todos os valores do antifraude são exemplos do projeto, sem norma por trás. Entram em `config/` com a fonte "Definido pelo projeto".

## 16. Fases

Quatro, em sequência, na branch `work/v2`, cada uma continuando o commit da anterior. Cada fase termina verde: `composer check`, `composer corrida`, CI nos três bancos pelo pull request, e os prints de 375, 768 e 1440 px baixados do artefato `telas` do GitHub Actions e olhados um a um. Navegador não roda na máquina de desenvolvimento.

### Fase 1: base (auditoria, identificador nos logs, papéis, bloqueio de conta)

Entra: merge da `work/impasse` se já estiver na `main`; `users.role`, `bank:operator`, middleware e trait do operador; `audit_events`, `audit_head`, `AuditTrail`, conferência no `bank:audit`; middleware do `request_id`, `run_id` nos comandos, canais em JSON; `/saude`; `account_blocks`, conferência em `LedgerService`, captura na rotina; telas do operador Painel, Contas e Auditoria; aviso de bloqueio na Conta; "Retido" com a divisão por motivo; eventos de senha e 2FA.

Aceite:

1. Alterar uma linha de `audit_events`, apagar uma do meio ou apagar a última faz o `bank:audit` sair com erro e dizer o id. Sem mexer, ele imprime as duas linhas e sai com 0. Provado nos três bancos.
2. `UPDATE` e `DELETE` em `audit_events` são recusados pelo banco, nos três.
3. Quarenta processos gravando eventos ao mesmo tempo deixam quarenta linhas numa corrente que fecha.
4. Nenhum evento gravado numa jornada completa tem senha, token, documento inteiro ou sequência de 13 a 19 dígitos: um teste varre a tabela.
5. Todo log de um pedido web tem o mesmo `request_id`, igual ao cabeçalho `X-Request-Id` da resposta; um cabeçalho mandado pelo cliente não muda o valor.
6. Um job posto na fila durante um pedido loga com o `request_id` daquele pedido. Os logs de um `bank:run-day` têm o mesmo `run_id` e a data contábil de cada dia.
7. Cliente recebe 404 em toda rota `/operador/*` e em toda ação pública dos componentes do operador. A matriz de ações cobre.
8. Com bloqueio `total`: transferência, Pix, saque, lance, contratação, pagamento de parcela e débito automático são recusados; depósito e Pix recebido entram; devolução de Pix passa. Com `outbound`: as saídas são recusadas; parcela, acordo e débito automático passam. Um teste por célula da tabela da seção 4.1.
9. Bloqueio `amount` de R$ 400,00 em conta com R$ 250,00 deixa R$ 250,00 em `held`; depois de um crédito de R$ 500,00 e da rotina, R$ 400,00 em `held` e R$ 350,00 livres. Desbloqueado, `held` volta ao que era.
10. A rotina do dia termina com uma conta bloqueada em cada grupo de consórcio e com parcela vencendo: o dia fecha, a assembleia acontece.
11. Operador não bloqueia nem desbloqueia a própria conta; decisão sem motivo ou sem confirmação recente é recusada.
12. A pessoa bloqueada vê tipo, data, motivo público, o que parou e o que continua. A nota interna e o nome do operador não aparecem no HTML.
13. `/saude` responde `{"status":"ok"}`; com a soma dos saldos diferente de zero ou a rotina dois dias atrasada, responde 503 com `{"status":"falha"}` e mais nada.
14. Corrida: 20 processos tentam transferir enquanto um bloqueia a conta. Nenhuma transferência passa depois de o bloqueio estar gravado, e o livro fecha. Nos três bancos.
15. Toda a suíte que já existia passa sem alteração de asserção.

### Fase 2: cartão

Entra: `config/cards.php`; `cards`, `card_purchases`, `card_invoices`, `card_invoice_items`, `card_refunds`; `card_receivable` no plano de contas; serviços de autorização, confirmação, cancelamento, estorno, fechamento, pagamento e saque do crédito; listener da rotina do dia; telas Cartão e Fatura com o cartão do simulador; bloqueio do cartão; seed de exemplo.

Aceite:

16. Compra autorizada toma limite e não gera lançamento. Cancelada antes da confirmação, o limite volta e a fatura não ganha linha.
17. Compra acima do limite, com cartão bloqueado, com fatura vencida ou com a conta bloqueada é recusada e fica registrada como `declined`, com o motivo.
18. Confirmada, a compra de R$ 300,00 em 3 vezes gera um lançamento que fecha e uma linha de R$ 100,00 em cada uma de três faturas. R$ 100,00 em 3 vezes gera 33,33, 33,33 e 33,34.
19. Os cinco passos do exemplo da seção 5 dão os saldos e as faturas das tabelas, centavo a centavo.
20. Estorno parcial de R$ 150,00 abate da última parcela para a primeira. Um segundo estorno de R$ 200,00 é recusado com "resta R$ 150,00".
21. Para todo cartão: `used_cents` é a soma das autorizadas menos o saldo de `card_receivable`, e a soma das linhas de fatura é o inverso desse saldo. A conferência entra em `WithBankInvariants` e roda na corrida.
22. Fatura que fecha em crédito fica paga, e o crédito aparece na seguinte. "Receber crédito na conta" zera `card_receivable`.
23. Autorização sem confirmação some no oitavo dia e devolve o limite. Fatura vencida vira `overdue` na rotina.
24. Corrida: 40 processos compram no mesmo cartão e o limite nunca é ultrapassado; confirmar e cancelar a mesma compra juntos deixa um estado só; 40 estornos parciais não passam do valor da compra. Nos três bancos.
25. O cliente bloqueia e desbloqueia o próprio cartão; cartão de outra pessoa responde 404. Os dois eventos estão na trilha.
26. Não existe coluna de número completo nem de CVV, e nenhum log ou evento traz mais que os 4 dígitos finais.

### Fase 3: antifraude e Pix contestado

Entra: `config/fraud.php`; `fraud_reviews`; triagem em `TransferService`, `PixPaymentService` e na autorização do cartão; expiração na rotina; etapa "Em conferência" em Transferir e Pix; fila de análise do operador; `pix_med_cases`; tela de contestar Pix; decisão do operador; parâmetros do Pix contestado em `config/pix.php`, com a fonte.

Aceite:

27. Cada regra tem um teste que dispara e um que não dispara, no limiar exato. Cada exemplo da seção 9 dá a decisão escrita lá.
28. Operação segurada: o valor sai do disponível, aparece em "Retido" e o total da conta não muda. A tela mostra prazo e não mostra regra nem pontos.
29. Aprovar gera a transferência ou o Pix com a chave original; repetir a aprovação não repete o envio. Rejeitar devolve o valor. Um dia contábil sem decisão: a rotina rejeita.
30. Aprovar é recusado se a conta foi bloqueada, se o destino mudou ou se o operador é o dono da conta.
31. O mesmo pedido reenviado devolve a mesma resposta, com uma retenção só.
32. Operação recusada deixa `fraud_reviews` `denied` e o evento, e nenhum lançamento.
33. Corrida com a triagem ligada: 40 envios da mesma conta em segundos terminam em liberados, segurados e recusados; `held` bate com o que está pendente e o livro fecha. Nos três bancos.
34. A suíte antiga passa com a triagem desligada no `phpunit.xml`; os testes de navegador antigos passam com ela ligada.
35. Os três desfechos do exemplo da seção 5 (parcial, rejeitado, conta zerada) dão os saldos da tabela e o estado certo.
36. Pix de 81 dias, Pix já contestado, Pix devolvido inteiro, Pix de outra pessoa e Pix com outro banco não abrem caso, cada um com a frase dele.
37. Quem recebeu vê o valor bloqueado e o prazo, sem o relato nem o nome de quem analisa; não consegue devolver esse Pix nem tirar o valor.
38. Sete dias sem decisão liberam o bloqueio e marcam `expired`. Desistência de quem pagou libera na hora.
39. Depois de um caso aceito, um envio para a mesma conta é recusado pela regra `flagged_destination`.

### Fase 4: contestação de compra, reembolsos, saúde e fecho

Entra: `card_disputes`; `disputes_provisional` e `dispute_losses`; tela de contestar compra; aba de cartão em Contestações; rotina do prazo; tela Reembolsos; tela Saúde com os indicadores; contador de erros; jornada de navegador da v2 em três larguras, terminando em `bank:audit`; README, `docs/arquitetura.md`, `docs/decisoes.md` e `docs/validacao.md` atualizados; seção da v2 em `site/` só se o dono pedir.

Aceite:

40. Os quatro desfechos da tabela de contestação da seção 5 dão os saldos escritos, e `disputes_provisional` termina em zero em todos.
41. Contestação perdida com a fatura paga põe o valor na fatura aberta e desfaz o crédito por lançamento com `reverses_id`.
42. Segunda contestação da mesma compra, contestação acima do que resta e estorno da loja acima do que sobrou são recusados.
43. Trinta dias sem decisão: a rotina fecha a favor do cliente, com o custo em `dispute_losses`.
44. Reembolsos mostra, para uma pessoa com os cinco tipos, as cinco linhas com estado e prazo certos; não mostra nada de outra pessoa; vazio tem a frase de vazio.
45. Cada indicador da tela Saúde bate com uma consulta direta no banco, num teste com dados conhecidos. Com a rotina atrasada, a tela diz quantos dias.
46. A jornada da v2 passa no GitHub Actions em 375, 768 e 1440 px: bloqueio, compra, estorno, contestação, golpe e decisão do operador, e termina com `bank:audit` em 0.
47. A conferência de acessibilidade que já existe passa nas telas novas, e nenhuma rola para o lado.
48. `tools/conferir-publicacao.sh` passa; nenhuma dependência nova no `composer.json` nem no `package.json`.

## 17. Crítica do próprio plano

- **O ponto mais arriscado é mexer em `LedgerService::post`.** É o código que a corrida de 40 processos prova, e a `work/impasse` mexe no mesmo trecho. Por isso a conferência do bloqueio é uma leitura só, no lugar exato da seção 8, e o aceite 14 existe. Se a leitura travada criar impasse no MySQL, o recuo é ler sem trava e repetir a conferência depois do `UPDATE` de saldo, não tentar mais vezes.
- **Desligar a triagem no `phpunit.xml` parece afrouxar teste.** Nenhuma asserção antiga muda, e a corrida nova roda com ela ligada. Mesmo assim é decisão para o dono olhar.
- **A cabeça da corrente é uma fila global.** Serve porque só decisões e mudanças de segurança passam por ela. Se um dia cada pagamento for auditado, ela vira gargalo: aí a corrente tem de ser por conta.
- **A captura atrasada do bloqueio de valor trava a conta além do necessário.** Escolhido porque a alternativa é um segundo lançamento dentro de `post`, com conta `held` entrando na trava depois das contas do banco, contra a ordem única. Se incomodar, o caminho é incluir a `held` da carteira bloqueada na lista de contas travadas no começo do `post`.
- **Aprovar pelo caminho "libera e executa" mostra três linhas no extrato.** É verdade contábil, mas é mais ruído para o cliente. O memo de cada linha tem de explicar.
- **Bloqueio total deixa a dívida atrasar por ato do banco.** É simples e está dito na tela, mas é injusto com quem foi bloqueado por engano. Alternativa mais cara: parar os encargos enquanto durar o bloqueio, o que mexe no cálculo de mora do empréstimo.
- **A fase 1 é a maior.** Se não couber verde, o que sai dela para a fase 4 é a tela de Auditoria, nunca a trilha.

## 18. Checklist

Fase 1
- [x] Merge da `work/impasse`, se estiver na `main`
- [x] `users.role`, `bank:operator`, operador de exemplo no seed
- [x] Trilha encadeada, gatilhos nos três bancos, conferência no `bank:audit`
- [x] `request_id`, `run_id`, canais em JSON, `/saude`
- [x] Bloqueio total, só saída e de valor, com a tabela da seção 4.1 inteira testada
- [x] Painel, Contas e Auditoria do operador; aviso na Conta
- [x] Matriz de ações, isolamento e chave vazia com as telas novas
- [x] Corrida de bloqueio e de trilha nos três bancos
- [x] Prints das telas novas olhados em 375, 768 e 1440 px
- [x] Migrations listadas em `docs/decisoes.md`; decisões em `docs/decisoes/V1.md`

Fase 2
- [x] Cartão, compra, confirmação, cancelamento, expiração
- [x] Faturas, parcelas, fechamento, pagamento, vencimento
- [x] Estorno total e parcial, com fatura aberta, fechada e paga
- [x] Crédito parado e recebimento na conta
- [x] Bloqueio do cartão pelo cliente
- [x] Invariantes do cartão em `WithBankInvariants`; corrida nos três bancos
- [x] Prints olhados; decisões em `docs/decisoes/V2.md`

Fase 3
- [x] Regras, pontos e limiares em `config/fraud.php` e na tela Parâmetros
- [x] Segurar, aprovar, rejeitar, vencer; fila do operador
- [x] Triagem medida contra a jornada de navegador que já existe
- [x] Pix contestado: pedido, bloqueio, captura, análise, devolução total, parcial e sem saldo
- [x] Parâmetros do Pix contestado com a fonte do Banco Central
- [x] Corrida com a triagem ligada, nos três bancos
- [x] Prints olhados; decisões em `docs/decisoes/V3.md`

Fase 4
- [x] Contestação de compra, com os quatro desfechos
- [x] Reembolsos
- [x] Saúde e indicadores
- [x] Jornada da v2 no GitHub Actions, com `bank:audit` no fim
- [x] README, arquitetura, decisões e validação atualizados
- [x] Pull request aberto, sem juntar

## 19. Para o dono decidir

1. A triagem antifraude fica desligada nos testes antigos e ligada nos dela. Aceita?
2. Bloqueio total também para o pagamento de dívida, e o atraso corre. Ou os encargos param enquanto durar?
3. Operador nasce por comando e só precisa da confirmação de 15 minutos. Exigir 2FA ligado para ser operador?
4. Contestação de compra sem decisão em 30 dias dá ganho ao cliente, com custo do banco. Pix contestado sem decisão em 7 dias libera o bloqueio. São os dois lados certos?
5. Cartão sem número completo, sem juros de fatura e só com pagamento do total. Basta?
6. O `banking.log` passa de texto para JSON. Quem lê pelo visualizador de logs precisa conferir se ele abre.
7. A trilha de auditoria não grava cada pagamento de cliente, só decisões e mudanças de segurança. Basta?
8. Os valores do antifraude e os prazos do cartão são exemplos. Trocar algum?
