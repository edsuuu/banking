# Teste final

Os 45 critérios de `docs/objetivo.md`, um por um. As provas são da corrida [51982264971](https://github.com/edsuuu/banking/actions/runs/51982264971) do CI, em Linux, numa cópia limpa montada só com os comandos do README.

| Trabalho | O que rodou | Saída |
|---|---|---|
| `sqlite` | `composer setup`, `composer check` | 828 testes, 5587 verificações, estilo e análise sem erro |
| `sqlite` | `composer corrida` | 58 testes passaram; 2 de ordem de trava só valem nos outros bancos |
| `sqlite` | `php artisan db:seed`, `php artisan bank:audit` | "278 lançamentos conferidos. O livro-caixa fecha." |
| `sqlite` | `npm run e2e`, no Chrome | 55 testes passaram |
| `telas` | `prints.mjs todos` e `video.mjs jornada` | 285 prints e o vídeo |
| `postgresql` | Corrida, funcionalidade, seed e `bank:audit`, em PostgreSQL 18 | 60 e 622 testes; 278 lançamentos, o livro fecha |
| `mysql` | Corrida, funcionalidade, seed e `bank:audit`, em MySQL 8.4 | 60 e 622 testes; 278 lançamentos, o livro fecha |

## O banco usado por uma pessoa e por quem cuida dele

`tests/e2e/jornada.spec.ts` faz a história inteira em 375, 768 e 1440 px. O sistema não tem painel de operador, que ficou fora da v1: o papel do banco é do simulador e da rotina do dia.

| Quem | O que fez |
|---|---|
| Cliente | Cadastro, abertura da conta com o CEP fora do ar, chave Pix, Pix enviado e devolvido em parte, conta para saque, dois saques, consórcio com lance, empréstimo, parcela paga com atraso, acordo |
| Banco | Creditou o depósito, recusou um saque e liquidou outro, recebeu um Pix de fora, fez a assembleia, avançou os dias até ela e mais 131, e quebrou o acordo que não foi pago |
| Auditoria | `php artisan bank:audit` no banco que o navegador usou: "O livro-caixa fecha.", nas três larguras |

As 39 fotos da jornada foram olhadas nesta corrida, em 375, 768 e 1440 px. Os prints de conta, Pix, empréstimo, consórcio e dívidas foram olhados na corrida 51971161812, a segunda deste PR. Nas páginas longas, foi olhada a parte de cima.

## Critérios

**Sim** quer dizer que a prova rodou e passou. O nome é da classe ou do arquivo de teste.

### Base e conta

| # | Critério | Prova | Resultado |
|---|---|---|---|
| 1 | Subir pelo README e abrir conta, sem internet | Comandos do README no CI, `http://127.0.0.1:4500/register` respondendo, `RegisterTest`, `fio.spec.ts` com a saída do servidor para a internet cortada | Sim |
| 2 | Agência, número com dígito, uma conta por titular | `OpenAccountTest`, `AccountNumberTest`, `AccountRaceTest` com 20 aberturas juntas | Sim |
| 3 | Sem conta aberta, nada move dinheiro | `ActionMatrixTest`, 51 ações chamadas direto | Sim |
| 4 | As telas de antes respondem e funcionam ao clique | `PagesTest`, `legado.spec.ts` | Sim |

### Livro-caixa

| # | Critério | Prova | Resultado |
|---|---|---|---|
| 5 | `bank:audit` confere tudo e acusa violação | `BankAuditTest`, com cada violação plantada; o comando depois do seed nos três bancos e no fim da jornada | Sim |
| 6 | Lançamento só acrescenta | `LedgerConstraintsTest`, nos três bancos | Sim |
| 7 | Nenhuma coluna nova em decimal, nenhum `float` | `MoneyColumnsTest`, `NoFloatTest` | Sim |
| 8 | Corrida: um passa nos últimos R$ 100,00, anel de 1.200 conserva o total | `LedgerRaceTest`, `MixedRaceTest`, nos três bancos | Sim |
| 9 | A mesma chave aplica uma vez; outros dados e chave vazia são recusados | `LedgerRaceTest`, `EmptyKeyTest` com 18 operações | Sim |
| 10 | A corrida falha com ler, decidir e gravar | `LedgerRaceTest`, `test_the_naive_way_loses_money_in_the_same_race` | Sim |

### Extrato

| # | Critério | Prova | Resultado |
|---|---|---|---|
| 11 | Período, filtros e conta que fecha | `StatementServiceTest`, `StatementScreenTest` | Sim |
| 12 | Alinhado, sem rolagem em 375 px, CSV e impressão | `base.spec.ts`, prints `extrato-*` | Sim |
| 13 | Comprovante com código; o de outra conta dá 404 | `ReceiptTest`, `IsolationTest` | Sim |

### Entrada, saída e transferência

| # | Critério | Prova | Resultado |
|---|---|---|---|
| 14 | Depósito só pelo simulador, e 404 com ele desligado | `SimulatorTest`, `ActionMatrixTest` | Sim |
| 15 | Saque retém, conclui ou devolve; 40 juntos não passam do saldo | `WithdrawalScreenTest`, `AccountRaceTest`, `fio.spec.ts`, `jornada.spec.ts` | Sim |
| 16 | Transferência mostra o titular e recusa o que não vale | `TransferScreenTest`, `base.spec.ts` só com o teclado | Sim |
| 17 | Identidade confirmada há 15 minutos, conferida na ação; 5 tentativas por minuto | `ActionMatrixTest`, `ConfirmIdentityTest`, `AccountRaceTest` com 40 confirmações juntas | Sim. O Google só com respostas falsas |

### Pix

| # | Critério | Prova | Resultado |
|---|---|---|---|
| 18 | Chaves do titular, com limite, únicas e removíveis | `PixKeyServiceTest`, `PixScreensTest`, `PixTest` | Sim |
| 19 | Nome e documento mascarado antes de confirmar | `SendScreenTest`, `PixPaymentTest` | Sim. O CNPJ aparece inteiro (T4.6) |
| 20 | Copia e cola e QR, com CRC16 | `BrCodeTest` com os exemplos do manual; `pix.spec.ts` lê o QR da tela com o `zbarimg` | Sim |
| 21 | Limites de dia e de noite; de 40 Pix passam 5 | `PixLimitTest`, `PixTest` | Sim |
| 22 | Devolução em partes, até 90 dias, sem passar do valor | `PixRefundTest`, `PixTest` com 20 devoluções juntas | Sim |
| 23 | Identificador fim a fim único | `EndToEndIdTest`, `PixPaymentTest` | Sim |

### Empréstimo

| # | Critério | Prova | Resultado |
|---|---|---|---|
| 24 | Price e SAC ao centavo, com IOF e CET | `AmortizationScheduleTest`, com tabelas feitas fora do sistema | Sim |
| 25 | Contratar uma vez, dentro do limite, sem atraso | `LoanServiceTest`, `LoansTest` com 20 processos | Sim |
| 26 | Parcela paga uma vez, à mão ou no vencimento | `LoansDailyRoutineTest`, `LoansTest` com 20 processos | Sim |
| 27 | Multa uma vez e mora por dia, sem cobrar de novo | `LoansDailyRoutineTest`, `RateTest` | Sim |
| 28 | A última parcela encerra e zera | `LoanServiceTest`, `LoansTest` | Sim |

### Consórcio

| # | Critério | Prova | Resultado |
|---|---|---|---|
| 29 | Última cota para um só; parcela sem sobra de centavo | `ConsortiumTest` com 20 pessoas, `QuotaPlanTest` | Sim |
| 30 | Parcela repartida em fundo, reserva e taxa | `ConsortiumServiceTest` | Sim |
| 31 | Sorteio que se refaz com a semente | `AssemblyDrawTest`, `AssemblyServiceTest`, `consortium.spec.ts` | Sim |
| 32 | Lance em parcelas, retido e devolvido a quem perde | `BidServiceTest`, `AssemblyServiceTest` | Sim |
| 33 | Assembleia uma vez por mês e grupo que encerra em zero | `GroupUntilTheEndTest`, `ConsortiumTest` com 20 processos | Sim |

### Renegociação

| # | Critério | Prova | Resultado |
|---|---|---|---|
| 34 | Dívidas com multa e juros até hoje | `DebtScreensTest`, `debts.spec.ts` | Sim |
| 35 | Proposta à vista ou parcelada, desconto só nos encargos | `AgreementQuoteTest`, `AgreementServiceTest` | Sim |
| 36 | Aceite suspende, cumprimento encerra e zera | `AgreementServiceTest`, `DebtsTest` | Sim |
| 37 | Quebra desfaz o desconto e abate na ordem | `AgreementBreakTest`, `PaymentImputationTest`, `jornada.spec.ts` | Sim |

### Geral

| # | Critério | Prova | Resultado |
|---|---|---|---|
| 38 | Aviso de sistema de estudo em toda tela | `OpenAccountScreenTest`, prints | Sim |
| 39 | Números em `config/`, com fonte e data, na tela Parâmetros | `ParametersTest` | Sim. As fontes não foram abertas de novo neste teste |
| 40 | Identificador de outra pessoa dá 404 | `IsolationTest` | Sim |
| 41 | Rotina uma vez por dia, repetida ou interrompida | `RunBankDayTest`, `InterruptionTest`, `AccountRaceTest` | Sim |
| 42 | Telas em três larguras, contraste, teclado e movimento reduzido | `acessibilidade.spec.ts`, `base.spec.ts` e os `.spec.ts` de cada área; prints olhados nas três larguras | Sim. Leitor de tela não foi testado |
| 43 | Nada de outro servidor; CEP em 3 segundos | Todo `.spec.ts` reprova com pedido para fora; `OpenAccountScreenTest` | Sim |
| 44 | Dados inventados e nenhum segredo | `tools/conferir-publicacao.sh` e o teste que planta vazamentos | Sim no que o script confere |
| 45 | Documentos, licença, CI e página com prints e vídeo | `site.spec.ts` e conferência dos arquivos | Sim no repositório. A página não foi publicada |

## O que este teste achou e corrigiu

- **Saque disputado em MySQL.** A pessoa podia receber erro de banco travado. O saldo ficava certo. Corrigido (T7.3).
- **Data do aceite do acordo.** Depois de avançar os dias, a tela dizia que o acordo foi aceito antes de o empréstimo existir. Agora mostra o dia do banco (T7.14).
- **Operações que se travavam.** Em MySQL, contratar empréstimo ou pagar parcela enquanto um acordo era aceito podia dar erro, sem mover dinheiro. A assembleia tinha o mesmo problema. Corrigido (T7.15).
- **Auditoria sem dados.** Em PostgreSQL e MySQL, o CI auditava um banco vazio. Agora audita o banco semeado e reprova se não houver lançamento (T7.13).
- **Cota em atraso do exemplo.** Uma vez em dez, o sorteio pagava a dívida dela. Corrigido (T7.12).
- **Suíte à noite.** Das 20h às 6h a corrida mista reprovava pelo limite noturno. Corrigido (T7.10).

- **Pagamento de parcela em MySQL.** Achado depois da entrega, na `main`. Vários pedidos de pagar a mesma parcela, sem saldo, podiam se travar, e um deles recebia erro de banco em vez de "saldo insuficiente". Nenhum dinheiro se movia. Corrigido no ponto por onde passa todo lançamento (T7.16). A assembleia tinha uma trava larga demais, também corrigida (T7.17).
- **Confirmação de identidade em MySQL.** Muitos pedidos juntos da mesma pessoa podiam dar erro em vez de esperar a vez. Corrigido (T7.18).

### A corrida em MySQL, repetida

O erro do pagamento de parcela era intermitente, então uma corrida verde não prova nada. A corrida inteira rodou em 20 máquinas ao mesmo tempo, antes e depois:

| Código | Corrida | Passaram | O que reprovou |
|---|---|---|---|
| Antes, `698ae2d` | [51990849706](https://github.com/edsuuu/banking/actions/runs/51990849706) | 14 de 20 | 5 no pagamento de parcela, 1 na confirmação de identidade |
| Com os consertos, `738368d` | [51992323130](https://github.com/edsuuu/banking/actions/runs/51992323130) | 19 de 20 | 1 na contraprova, que esperava pouco para um CI lento (T7.19) |
| Com os consertos e a contraprova, `ef8dca8` | [51993664651](https://github.com/edsuuu/banking/actions/runs/51993664651) | 20 de 20 | Nada |

A corrida mista passou nas 40 rodadas com o conserto. O MySQL anotou 487 impasses no livro-caixa nas 20 rodadas de antes e nenhum nas 40 de depois.

## Detalhes que ficaram

- A lista de Pix, a de saques e "Registrado em" mostram a hora do relógio, não o dia do banco. Só se nota depois de avançar os dias no simulador. A data que vale é a contábil, no extrato e no comprovante.
- Em aviso estreito, "R$" e o valor podem cair em linhas diferentes.
- Em 768 px, a etiqueta de estado cai para a linha de baixo em algumas listas de contratos e acordos.

## Não testado

- Entrar, criar conta e confirmar identidade no Google com credenciais reais.
- Busca de CEP nos serviços de verdade.
- Safari, Firefox, Windows e celular de verdade.
- Câmera de celular lendo o QR, leitor de tela e impressão em papel.
- A página no GitHub Pages, que não foi ligada.
- Muitas pessoas usando ao mesmo tempo pela internet. A corrida usa até 40 processos na mesma máquina.
