# banking: objetivo

Pedido do dono (23/12/2026): "Termina o meu sistema bancário. Quero que ele tenha tudo: criação de conta, extratos, entrada, saída, empréstimo, consórcio, negociação de dívidas, transferências, Pix". O pedido completo, com limites, está em `../programa/pedidos/banking.md` e vale mais que este documento.

## Para quem é

Quem estuda como um banco funciona por dentro e quer um sistema que roda, com as regras à vista: o dono do projeto e quem chegar pelo repositório. Não é um banco: não liga ao Pix real nem ao Banco Central, e todo dinheiro é de exemplo.

## O que a pessoa consegue

Segue o README, sobe o sistema, cria um usuário e abre uma conta com agência e número. Recebe dinheiro pelo simulador, vê o extrato linha a linha com o saldo depois de cada lançamento, transfere para outra conta, manda e recebe Pix por chave e por copia e cola, ajusta limites e devolve um Pix. Simula e contrata um empréstimo Price ou SAC, paga parcelas, deixa uma atrasar e vê multa e juros. Entra num grupo de consórcio, paga a parcela, dá lance e acompanha a assembleia. Renegocia a dívida atrasada, cumpre o acordo ou o vê quebrar. Avança os dias pelo simulador para ver o tempo passar.

Por baixo, cada centavo está num livro-caixa de partida dobrada que só acrescenta, e um comando prova que nada foi criado nem sumiu, mesmo com 40 processos disputando o mesmo saldo.

O que já existe continua: login, 2FA, sessões, webhooks, saque com conta bancária e as telas da loja (produtos, cupons, links, cobranças, clientes), que ficam como estão.

## Critérios de aceite

Cada item é conferível com sim ou não. A prova de cada um vai para `docs/validacao.md` na T9.

### Base e conta

1. Uma pessoa que nunca viu o projeto segue o README, sobe o sistema em `127.0.0.1:4500`, registra-se e abre uma conta. O registro aceita e-mail `@example.com` e nada no caminho depende de internet.
2. Abrir conta confere os dados do titular, pede o aceite e devolve agência `0001` e número com dígito verificador válido. Um titular tem uma conta só; repetir o pedido (clique duplo ou a mesma chave) não cria outra nem muda o número.
3. Sem conta aberta, toda tela de dinheiro leva para a abertura, e nenhuma ação de dinheiro chamada direto pelo navegador move valor.
4. As 14 telas que existiam antes continuam respondendo 200 depois da subida para Laravel 13 e Livewire 4, e o que já funcionava nelas continua respondendo ao clique num navegador: criar webhook, abrir o modal de categoria, ativar e confirmar o 2FA, encerrar outra sessão e cadastrar a conta bancária do saque.

### Livro-caixa

5. Todo movimento é um lançamento de partida dobrada em centavos inteiros. `php artisan bank:audit` confere e sai com 0: cada lançamento fecha em zero; a soma de todos os saldos é zero; o saldo guardado de cada conta é a soma das partidas dela; o saldo corrido de cada linha é a soma até ela; nenhuma conta de cliente é negativa. Com qualquer violação, sai diferente de 0 e diz qual.
6. Lançamento só acrescenta: `UPDATE` e `DELETE` em `ledger_transactions` e `ledger_entries` são recusados pelo banco em SQLite, PostgreSQL e MySQL. Estorno é lançamento novo que aponta o original.
7. Nenhuma coluna de dinheiro nova é decimal ou de ponto flutuante: um teste lê o esquema e falha se achar. Nenhum `float` em `app/Domain` nem nos serviços de dinheiro.
8. Corrida com processos de verdade: 40 processos disputam os últimos R$ 100,00 e exatamente 1 passa; 1.200 transferências cruzadas conservam o total; nenhum erro de trava; `bank:audit` passa no fim. Em SQLite e PostgreSQL nesta máquina, e em MySQL no CI.
9. Idempotência: a mesma chave em 40 processos aplica uma vez só e devolve o mesmo resultado; a mesma chave com outros dados é recusada com mensagem clara; operação sem chave não entra.
10. Contraprova: o teste da corrida falha quando a trava é trocada por ler, decidir e gravar.

### Extrato

11. Extrato por período (hoje, 7 dias, 30 dias, intervalo), com filtro de entrada, saída e tipo. Mostra saldo inicial, saldo final e o saldo depois de cada linha, e a conta fecha: inicial + entradas − saídas = final.
12. Valores alinhados à direita com algarismos de largura fixa; em 375 px não há rolagem horizontal. Exporta CSV com os mesmos números e imprime em folha limpa.
13. Cada lançamento abre um comprovante com data, partes, valor, identificador e código de autenticação. Comprovante de outra conta responde 404.

### Entrada e saída

14. Entrada: um depósito feito pelo simulador credita a conta e aparece no extrato. O simulador só existe com `BANKING_SIMULATOR=true` e aparece marcado como simulação. Com ele desligado o cartão não aparece, e a ação chamada direto pelo navegador responde 404 sem creditar nada.
15. Saída: pedir saque retém o valor (o disponível cai, o retido sobe); a liquidação conclui; a recusa ou o cancelamento devolve. Saque acima do disponível é recusado, e 40 pedidos simultâneos nunca retêm mais que o saldo. Usa a tela de Saques que já existe.

### Transferência

16. Transferir para outra conta por agência e número: a tela mostra o nome do titular de destino antes de confirmar; débito e crédito saem no mesmo lançamento. Conta inexistente, a própria conta, valor zero ou negativo e valor acima do saldo são recusados com mensagem.
17. Toda saída de dinheiro (transferência, Pix enviado, devolução de Pix, pedido de saque e contratação de empréstimo) exige identidade confirmada nos últimos 15 minutos, por senha, código 2FA ou conta Google, pelo mecanismo que o projeto já tem. A conferência é feita no servidor, dentro da ação: tela que ficou aberta com a confirmação vencida não move dinheiro. A confirmação por senha e por 2FA aceita 5 tentativas por minuto por usuário.

### Pix

18. Chaves: CPF ou CNPJ (só o do titular), e-mail e celular (só os do cadastro) e aleatória. Há limite de chaves por conta, a chave é única no diretório e pode ser removida.
19. Enviar por chave: a tela mostra nome e documento mascarado do destino antes de confirmar. Chave de conta do sistema credita na hora; chave do banco externo simulado debita contra a conta de liquidação; chave inexistente é recusada.
20. Copia e cola: gerar código com e sem valor, com QR. O código passa na conferência de CRC16 e bate com os exemplos do manual do BR Code. Colar um código preenche destino e valor; código com CRC errado é recusado.
21. Limites diurno e noturno (20h às 6h). Reduzir vale na hora; aumentar só vale depois de 24 horas. Pix acima do limite que resta é recusado, e de 40 Pix simultâneos de R$ 100,00 com limite de R$ 500,00 passam exatamente 5.
22. Devolução: quem recebeu devolve tudo ou parte, em até 90 dias, e a soma das devoluções nunca passa do valor recebido, nem com 20 devoluções simultâneas. Repetir a mesma devolução com a mesma chave conta uma vez só. A devolução aparece ligada ao Pix original nos dois extratos.
23. Todo Pix tem identificador fim a fim único no formato do Banco Central, com ISPB fictício.

### Empréstimo

24. Simular Price e SAC: a tabela mostra amortização, juros e saldo de cada parcela. A soma das amortizações é o principal ao centavo; no Price as parcelas são iguais e só a última ajusta; no SAC a amortização é constante. As tabelas batem com exemplos fixos conferidos fora do sistema. A simulação mostra taxa mensal, IOF e custo efetivo total.
25. Contratar credita o valor líquido na conta e cria contrato e parcelas. Há limite pré-aprovado; quem tem dívida em atraso não contrata; repetir a contratação com a mesma chave não libera duas vezes.
26. Parcela paga pelo saldo, à mão ou por débito automático no vencimento. A mesma parcela nunca é paga duas vezes, nem com 20 processos.
27. Atraso: parcela vencida e não paga recebe multa uma vez e juros de mora por dia. Rodar a rotina do mesmo dia duas vezes não cobra de novo.
28. Pagar a última parcela encerra o contrato e zera o que o banco tinha a receber dele.

### Consórcio

29. Grupos listados com crédito, prazo, taxa de administração, fundo de reserva e cotas livres. Aderir ocupa uma cota livre; de duas pessoas na última cota, uma leva. A parcela é crédito × (1 + taxas) ÷ número de parcelas da cota, sem sobra de centavo. O número de parcelas é o prazo do grupo ou, para quem entra com o grupo andando, as assembleias que faltam.
30. Cada parcela paga é repartida no livro-caixa entre fundo comum, fundo de reserva e taxa de administração.
31. Assembleia do mês: sorteia a ordem das cotas ativas, em dia e ainda não contempladas, e contempla a primeira se o fundo comum cobre a carta. Depois do lance, segue contemplando pela mesma ordem enquanto o fundo cobrir outra carta. Guarda participantes, semente, ordem e resultado; com a mesma semente, a mesma ordem.
32. Lance: a pessoa oferta um número inteiro das últimas parcelas da cota, e o valor delas fica retido até a assembleia. Vence o maior valor, com empate decidido pela ordem do sorteio, e só contempla se o fundo comum mais a parte do lance que cabe ao fundo cobrem a carta. O lance vencedor quita as parcelas ofertadas, repartido entre fundo comum, fundo de reserva e taxa exatamente como elas, sem sobra de centavo. Quem perde tem o valor liberado. Cota em atraso não participa.
33. A contemplação credita a carta na conta e a cota segue pagando. Rodar a assembleia do mesmo mês duas vezes não contempla duas vezes. Na última assembleia o grupo encerra: toda cota em dia que restar é contemplada; a cota em atraso e não contemplada recebe de volta o que pagou ao fundo comum; o fundo comum termina em zero e a sobra do fundo de reserva é rateada entre as cotas em dia. Isso vale com lance todo mês, sem nenhum lance e com um participante inadimplente.

### Renegociação

34. A tela de dívidas lista o que está em atraso, com multa e juros até hoje, e o total.
35. Proposta: à vista com desconto nos encargos, ou entrada mais parcelas com a taxa do acordo. Mostra dívida original, desconto, total e parcelas. O desconto nunca passa dos encargos.
36. Aceitar o acordo, pagando a entrada, suspende os encargos da dívida original, lança no livro-caixa o valor a receber do acordo e o desconto, e cria as parcelas do acordo. Cumprir todas encerra a dívida e zera o a receber do acordo.
37. Quebra: parcela do acordo vencida além do prazo de tolerância quebra o acordo. O desconto é desfeito por lançamento novo. O que foi pago abate a dívida original, da parcela mais antiga para a mais nova e, em cada uma, primeiro encargos, depois juros, depois principal. O que resta volta a correr com encargos, e cada parcela mostra quanto já foi pago. A tela mostra data e motivo.

### Geral

38. O aviso "sistema de estudo: não liga ao Pix real nem ao Banco Central" aparece em toda tela do banco e no README.
39. Juros, multa, mora, IOF, limites e prazos vêm de `config/`, cada um com valor, fonte e data da conferência, e a tela Parâmetros lista todos.
40. Ninguém lê nem move conta, chave, contrato, cota ou acordo de outra pessoa: trocar o identificador responde 404.
41. Avançar o dia pelo simulador roda a rotina de cada dia pulado, uma vez por dia, mesmo se o comando for repetido ou interrompido no meio.
42. Cada tela do banco foi aberta em 375, 768 e 1440 px, com vazio, carregando, erro, sucesso, texto longo e muitos dados; sem rolagem horizontal, com contraste AA, uso por teclado e `prefers-reduced-motion`. Imagens em `docs/evidencias/design/`.
43. Nenhuma fonte, ícone, imagem ou script vem de outro servidor: o teste de navegador falha se houver pedido para fora. Pelo servidor, a única chamada para fora nas telas do banco é a busca de CEP, que é opcional: sem resposta em 3 segundos, a pessoa digita o endereço e abre a conta do mesmo jeito.
44. Dados de exemplo inventados (documentos válidos só no formato, e-mails `@example.com`) e nenhum segredo, `APP_KEY` preenchida, caminho da máquina ou dado do dono em arquivo, print, vídeo ou commit: `tools/conferir-publicacao.sh` passa.
45. O repositório tem README em português e `README.en.md`, licença MIT, guia de contribuição, código de conduta, política de segurança, modelos de issue e PR, CI, `docs/primeiras-tarefas.md` e `site/` com prints e vídeo do produto rodando.

## V2: cartão, reembolso, bloqueio, fraude e auditoria

Pedido do dono (26/12/2026): "do banking, e se tiver o reembolso, compra cancelada no cartao, bloqueio de conta, fraude etcc, observalidade, logs, auditoria".

A pessoa pede um cartão, compra, vê a fatura, cancela, recebe estorno e contesta uma compra. Contesta um Pix que mandou por golpe. Acha tudo o que voltou, ou pode voltar, na tela Reembolsos. Se o banco bloqueia a conta ou segura uma operação, ela lê por quê e até quando.

Do outro lado há um operador. Ele bloqueia e libera contas, decide o que o antifraude segurou, os Pix e as compras contestadas, lê a trilha de auditoria e abre a tela Saúde para saber se o banco está inteiro.

Tudo continua simulado. Os 48 critérios estão em `docs/plano-v2.md`, seção 16, e a prova de cada um em `docs/validacao.md`.

## Fora da v1

O cartão, a contestação de Pix e o operador entraram na v2, em versão de estudo.


- Ligação real: SPI, DICT, Banco Central, TED, boleto, cartão. Nunca nesta rodada.
- Pix: QR dinâmico, agendado, automático, saque e troco, MED, portabilidade e reivindicação de chave, confirmação de posse de e-mail e celular por código.
- Conta: mais de uma conta por titular, conta conjunta, encerramento, envio de documentos.
- Importar o saldo da carteira antiga (`wallet_transactions`). Quem já tinha a carteira começa com saldo zero no livro-caixa; as linhas antigas ficam no banco, sem leitura. Só o comando de teste `wallet:test` creditava a carteira antiga, e o protótipo mostrou que ela chega a ficar negativa.
- Empréstimo: quitação e amortização antecipadas, análise de crédito de verdade, garantias, portabilidade.
- Consórcio: reajuste do crédito, lance embutido, lance fixo e lance em valor livre (a v1 aceita lance em parcelas inteiras), multa e juros na parcela atrasada, cobrança da cota contemplada que parou de pagar, restituição ao excluído antes do encerramento, cancelamento e transferência de cota, uso da carta na compra de um bem (a v1 credita a carta na conta e diz isso na tela).
- Renegociação de parcela de consórcio. A v1 renegocia empréstimo. Multa e juros sobre parcela do acordo em atraso: dentro da tolerância ela é paga pelo valor; além dela, o acordo quebra.
- Disparo de webhooks para eventos do banco. As telas de webhook ficam como estão.
- Painel de operador com papéis e permissões. O papel do banco e do mundo de fora é feito pelo simulador e pela rotina do dia.
- Tema escuro, outras moedas, aplicativo.
- CSP estrita: as telas que já existem usam expressões Alpine na marcação.
- Push, PR, merge, GitHub Pages e CI rodando: dependem do dono.

## O que depende de terceiros ou do dono

- Push, PR, merge e publicação da página.
- A prova em MySQL só existe quando o CI rodar, depois do push.
- Apagar o que ficou sem uso (`wallet_transactions`, `wallets.available_balance`, `wallets.pending_balance`, `wallet_holds.amount`, `withdrawal_requests.amount`): listado em `docs/decisoes.md`, espera o dono.
- `livewire/flux` (consta como proprietária no Packagist) saiu na T3: nenhuma tela usava.
- O nome na tela é FinPay e o repositório é `banking`: fica assim até o dono decidir.
