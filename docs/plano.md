# banking: plano de implementação

> Para quem executa: tarefa por tarefa, com teste primeiro. Leia antes `../programa/pedidos/banking.md` (vale mais que este plano), `docs/objetivo.md` e `docs/arquitetura.md`. Este plano não repete o que está lá.

**Objetivo:** terminar o sistema bancário de estudo que já existe: conta, extrato, entrada, saída, transferência, Pix, empréstimo, consórcio e renegociação, sobre um livro-caixa de partida dobrada em que nenhuma corrida cria ou some com dinheiro.

**Stack:** PHP 8.4, Laravel 13.49.0, Livewire 4.4.13, Flux 2.22.0, wire-elements/modal 4.0.0, Fortify 1.45.0, Tailwind 4, Vite 7, SQLite 3.54 em desenvolvimento. PostgreSQL 18.7 local só para a corrida (`embedded-postgres` 18.7.0-beta.19 em `tools/pg/`); PostgreSQL 18 e MySQL 8.4 no CI. Teste: PHPUnit 12.5.50, Larastan 3.16.0, Pint 1.33.0, Playwright com o Chrome instalado.

**Skills:** `ponytail`, `clean-code`, `clean-architecture`, `system-design`, `style-edsu` (leia o bloco antes de tocar nele), `laravel-best-practices`. Nas telas e na página, `front-end-design-system`.

## Fluxo

T1 fio completo → T2 identidade e telas da conta → (T3 Pix ∥ T4 empréstimo ∥ T5 consórcio) → T6 renegociação → (T7 testes cruzados ∥ T8 repositório e página) → T9 QA

A T6 só depende da T4 e pode começar assim que ela terminar.

Resultado esperado: os 45 critérios de `docs/objetivo.md` com comando e saída em `docs/validacao.md`, e `site/` com prints e vídeo do produto rodando.

## Cenários que o pedido não previu

- Quem se registrou pelo Google não tem senha: para mover dinheiro precisa de senha ou 2FA. A tela diz isso e leva para as configurações.
- Quem registra com CPF ganha um `Business` sem `tax_id`: o documento do titular vem do usuário.
- Vencimento em dia 29, 30 ou 31 cai no último dia do mês curto.
- Centavo que sobra de divisão vai para a última parcela, nunca some.
- Avançar 60 dias de uma vez processa dia por dia, em ordem.
- Pix às 19h59 e às 20h00 contam em períodos diferentes.
- Devolver um Pix sem ter saldo é recusado.
- Transferir ou mandar Pix para a própria conta é recusado.
- Banco de quem já usava a carteira antiga: `bank:import-legacy` traz o saldo.

## Regras globais

- Três prefixos, usados nas provas. Servidor não usa `vez`. Rode com `CARGO_BUILD_JOBS=2 GOMAXPROCS=2` no ambiente.
  - `PESADO` = `python3 ../programa/bin/vez pesado 3`: `composer install`, `composer check`, `composer corrida` (SQLite em pasta de `mktemp`, uma por execução), `npm ci`.
  - `BANCO` = `python3 ../programa/bin/vez banking 1 python3 ../programa/bin/vez pesado 3`: `npm run build`, `npm run e2e` e `composer corrida:pg`. Uma vaga só para o projeto, porque escrevem em `public/build` e usam as portas 4501 e 4502.
  - `TELA` = `python3 ../programa/bin/vez banking 1 python3 ../programa/bin/vez tela 1`: prints e vídeo, sempre com navegador sem janela e perfil em pasta temporária.
- Portas só em `127.0.0.1`: 4500 desenvolvimento, 4501 PostgreSQL da corrida, 4502 servidor do teste de navegador, 4504 Vite, 4505 `site/`. Como `BANCO` e `TELA` dão uma vaga só, duas tarefas paralelas nunca usam a mesma porta ao mesmo tempo.
- O servidor do teste de navegador cria o SQLite numa pasta de `mktemp` a cada execução e não reaproveita servidor de pé. Quem sobe servidor, PostgreSQL ou navegador encerra pelo PID, em `finally` ou `trap`, mesmo quando o teste falha, e confere no fim.
- Temporários só em `mktemp -d /private/tmp/banking-XXXXXX`. Apagar só pelo caminho escrito por extenso.
- Nenhuma dependência além da stack. Versões exatas; `composer.lock` e `package-lock.json` versionados.
- Dinheiro é `int` em centavos, em coluna `*_cents`. Taxa é `int` em partes por milhão, em coluna ou chave `*_ppm`. Nenhum `float` no caminho do dinheiro.
- Só o `LedgerService` escreve no livro-caixa. Toda operação leva chave de idempotência. Estado só muda por `UPDATE` condicional com conferência de linhas afetadas; `lockForUpdate()` não é garantia.
- Teste de corrida não usa `RefreshDatabase` nem `:memory:`: banco em arquivo ou PostgreSQL, com `migrate:fresh`, processos de verdade, e `bank:audit` no fim.
- Migrations só acrescentam. Alterar ou apagar coluna existente: não faça; registre em `docs/decisoes/T<n>.md` e nas pendências.
- O que é da loja (produtos, categorias, cupons, links, cobranças, clientes, planos, webhooks) não é reescrito.
- Estilo `style-edsu`: `declare(strict_types=1)`, classes `final`, retorno cedo, sem abreviação, `Log::channel('banking')` com mensagem fixa, rota de tela com `Route::view()` e Blade intermediária, `mount()` primeiro e `render()` por último, sem `@php` na Blade, classe condicional com `@class`, código em inglês e tela em português. Arquivo novo mora onde os iguais já moram.
- Testes rodam com `.env.testing`. Dado de exemplo é inventado: documento válido só no formato, e-mail `@example.com`. Nada de caminho da máquina, e-mail ou nome do dono em arquivo, print, vídeo ou commit.
- Toda tela do banco mostra o aviso de sistema de estudo. Ação de simulador fica em cartão marcado e só existe com `BANKING_SIMULATOR=true`.
- Parâmetro novo entra em `config/` com valor, fonte e data da conferência. Confira a fonte oficial antes de fixar.
- Decisão tomada na tarefa vai em `docs/decisoes/T<n>.md`, um arquivo por tarefa.
- Commits locais na branch `feat/core-banking`, pequenos, uma linha (`feat: ...`, `fix: ...`), só com os seus arquivos (`git commit -- <arquivos>`), sem coautoria de IA. Sem push, PR ou merge.
- Simplificação consciente leva comentário `ponytail:` com o teto e a saída.
- O que não foi executado é escrito como não testado.
- Quem entrega tela roda `tools/midia/prints.mjs <grupo>`, olha as imagens em 375, 768 e 1440 px, corrige e guarda em `docs/evidencias/design/`.

## Como as tarefas paralelas não se pisam

A T1 deixa as convenções prontas, para nenhuma fase editar arquivo comum:

- `routes/web.php` carrega todo `routes/bank/*.php` dentro do grupo com `auth` e conta aberta.
- `DatabaseSeeder` roda, em ordem alfabética, todo seeder de `database/seeders/Bank/`.
- A rotina do dia dispara `BusinessDayStarted`; cada fase tem o seu listener em `app/Listeners/`, descoberto sozinho.
- Cada fase insere os seus tipos em `transaction_types` na própria migration e tem o seu `config/<fase>.php`.
- O cenário de corrida é uma classe em `tests/Corrida/Scenarios/<Fase>/`, chamada pelo nome.
- O menu da T2 já traz todos os itens; cada um aparece quando a rota existe.

| Par | Cada uma mexe só em |
|---|---|
| T3 ∥ T4 ∥ T5 | A fase `<F>` (Pix, Loans, Consortium): `config/<f>.php`, migrations das tabelas dela, `app/Domain/<F>/**`, `app/Services/<F>/**`, modelos dela, `app/Livewire/<F>/**`, `app/Listeners/<F>*.php`, `resources/views/{banking,livewire}/<f>/**`, `routes/bank/<f>.php`, `database/seeders/Bank/<F>Seeder.php`, `tests/{Unit,Feature}/<F>/**`, `tests/Corrida/Scenarios/<F>/**`, `tests/Corrida/<F>Test.php`, `tests/e2e/<f>.spec.ts`, `tools/midia/grupos/<f>.json`, `docs/decisoes/T<n>.md` |
| T7 ∥ T8 | T7: `tests/**` menos `tests/e2e/site.spec.ts`, `docs/checklist-de-teste.html`, `package.json` e correções em `app/**`. T8: `site/**`, `README.md`, `README.en.md`, `LICENSE`, `NOTICE`, arquivos de comunidade, `.github/**`, `docs/primeiras-tarefas.md`, `docs/roteiro-do-dono.md`, `tools/conferir-publicacao.sh`, `tools/midia/video.mjs`, `tests/e2e/site.spec.ts` |

Depois da T2 ficam congelados: `resources/css/app.css`, `resources/views/layouts/**` e `resources/views/components/bank/**`. Faltou componente: crie na pasta da sua fase e registre. `composer.json` e `package.json` só mudam na T1, na T2 e na T7. Falha de estilo, análise ou teste em arquivo de outra tarefa paralela não é sua: confira com `git status` e rode a prova de novo no fim.

## Tarefas

### T1: fio completo, do registro ao extrato com dois lados

- **Papel, modelo, effort:** dev-back, opus, xhigh. **Depende de:** nada.
- **Arquivos:** `composer.json` e `composer.lock` (versões da seção 2 da arquitetura; sai `lucascudo/laravel-pt-br-localization`); `package.json` (Playwright, script `e2e`); `.env.example` (SQLite, `APP_KEY` vazia, `BANKING_SIMULATOR`), `.env.testing`; `config/{app,database,logging,fortify,banking}.php` (fuso, SQLite com WAL, `busy_timeout` e `transaction_mode` IMMEDIATE trocado na linha que já existe, canal `banking`, tela inicial `/conta`); `phpunit.xml`, `pint.json`, `phpstan.neon` e baseline da loja; migrations: livro-caixa em SQL portátil com `CHECK` e gatilhos por banco, colunas novas em `wallets`, `wallet_holds` e `withdrawal_requests`, `bank_settings`, tipos novos em `transaction_types`; `app/Domain/{Money,Ledger/Posting,Accounts/AccountNumber}.php`; `app/Services/Ledger/{LedgerService,LedgerAudit}.php`, `app/Services/Bank/BusinessDate.php`, `app/Services/Accounts/OpenAccount.php`; `app/Services/Wallet/**` religado ao livro-caixa (depósito, transferência, retenção, saque, estorno, saldo a liberar) com centavos e chave; modelos `LedgerAccount`, `LedgerTransaction`, `LedgerEntry` e ajustes em `Wallet`, `WalletHold`, `WithdrawalRequest`; `app/Events/BusinessDayStarted.php`; `app/Http/Middleware/EnsureAccountIsOpen.php`; `app/Console/Commands/{BankAudit,RunBankDay,ImportLegacyWallets}.php` e `WalletTestCommand` ajustado; `app/Livewire/{Account,Statement,Transfer,Simulator}/**` e `Withdrawals/{Index,Form}` ajustados, com as views e as Blades intermediárias, ainda no visual atual; `routes/web.php`, `routes/bank/core.php`; `database/seeders/**` (dados inventados, três titulares com conta); `tools/pg/**`; `tests/{Unit,Feature,Corrida}/**` com o lançador de processos; `playwright.config.ts`, `tests/e2e/fio.spec.ts`; `docs/decisoes/T1.md`.
- **Resultado:** num sistema recém-instalado, a pessoa se registra, abre a conta e recebe agência e número, credita um depósito pelo simulador, transfere para outra conta vendo o nome do destino, e as duas contas mostram a linha no extrato com o saldo corrido. O saque que já existia retém, liquida e devolve pelo livro-caixa. Saída de dinheiro pede senha ou 2FA recente. `bank:audit` confere as cinco invariantes. `bank:run-day` fecha os dias e dispara o evento. As 14 telas antigas continuam abrindo. As convenções da seção anterior estão no lugar.
- **Testes que não podem faltar:** `Money` (ler e escrever, sem float, limites); lançamento desbalanceado, perna zero e chave vazia recusados; 40 processos nos últimos R$ 100,00; anel de 1.200 transferências; mesma chave em 40 processos e mesma chave com outros dados; 40 saques simultâneos; a contraprova do modo ingênuo; `UPDATE` e `DELETE` em lançamento recusados; `CHECK` recusa saldo negativo; `bank:audit` acusa cada violação injetada; esquema sem coluna de dinheiro decimal nova; abertura repetida não muda o número; dígito verificador; rotina do dia repetida e interrompida; as 14 telas antigas com 200; conta de outra pessoa com 404.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO composer corrida:pg && BANCO npm run e2e -- fio`
- **Critérios:** 1 a 10, 14, 15, 16, 17 (transferência e saque), 41, 44, e o esqueleto de 11, 38 e 40.

### T2: identidade, menu no celular e telas da conta

- **Papel, modelo, effort:** dev-front, opus, high. **Depende de:** T1.
- **Arquivos:** `package.json` (`@fontsource` de Fraunces, Plus Jakarta Sans e IBM Plex Mono, `@material-symbols/font-400`, versões exatas); `resources/css/app.css` (tokens da arquitetura em `@theme`), `resources/js/app.js`; `resources/views/layouts/{app,guest}.blade.php` (sem CDN, barra inferior no celular, menu com todos os itens do banco e a loja agrupada, aviso de estudo); `resources/views/components/bank/**`; rota e view de `/design-system` (só local); views e classes de `Account` (início e abertura), `Statement` (período, filtros, saldo inicial e final, CSV, impressão), `Transfer` (etapas e confirmação), `Simulator`, `Parameters` e `Receipt`, com `routes/bank/core.php`; ajuste visual de `Withdrawals`; `tools/midia/prints.mjs`, `tools/midia/grupos/base.json`; `tests/Feature/{Statement,Receipt,Parameters}/**`, `tests/e2e/base.spec.ts`; `docs/evidencias/design/**`; `docs/decisoes/T2.md`.
- **Resultado:** o banco ganha a folha de livro-caixa: extrato pautado com Débito, Crédito e Saldo alinhados, comprovante picotado, saldo que conta até o valor novo quando a linha entra. No celular há barra inferior e nenhuma tela rola para o lado. Todas as telas da T1 têm vazio, carregando, erro, sucesso, texto longo e muitos dados. Os componentes cobrem o que as fases vão precisar: folha, linha, valor, campo de dinheiro, comprovante, etapas, cartão de simulador, estados. A tela Parâmetros lista valor, fonte e data de cada parâmetro. As telas da loja abrem no layout novo sem quebrar.
- **Testes que não podem faltar:** inicial + entradas − saídas = final; CSV com a mesma soma da tela; comprovante de outra conta com 404; código de autenticação muda se o valor mudar; o e2e falha com qualquer pedido para outro servidor e com rolagem horizontal em 375 px; navegação só por teclado da transferência; `prefers-reduced-motion` sem animação.
- **Prova:** `PESADO composer check && BANCO npm run e2e -- base && TELA node tools/midia/prints.mjs base`, mais os prints olhados um a um: início, abertura, extrato (vazio, 3 linhas, 400 linhas), comprovante, transferência (cada etapa e erro), saques, parâmetros e uma tela da loja, em 375, 768 e 1440 px.
- **Critérios:** 11, 12, 13, 38, 39, 42 (base), 43.

### T3: Pix

- **Papel, modelo, effort:** dev-back, opus, high. **Depende de:** T2.
- **Arquivos:** os da fase `Pix` (tabela de paralelas): `config/pix.php`; migrations de `pix_keys`, `pix_payments`, `pix_refunds`, `pix_limits`, `pix_limit_usages`; `app/Domain/Pix/{PixKey,BrCode,EndToEndId}.php`; `app/Services/Pix/**` (diretório interno, banco externo simulado, enviar, receber, devolver, limites); telas de enviar, receber, chaves, limites e devolução, com o cartão de simulador "receber de outro banco"; seed com chaves fictícias.
- **Antes de escrever, conferir e registrar em `docs/decisoes/T3.md`:** o leiaute do BR Code e os exemplos do manual do Banco Central, o formato do identificador fim a fim, a quantidade de chaves por conta, o prazo de devolução e a regra de limites em vigor.
- **Resultado:** a pessoa cadastra e remove chaves; manda Pix por chave vendo nome e documento mascarado; gera código copia e cola com QR, com e sem valor; cola um código e paga; ajusta limite diurno e noturno, com redução na hora e aumento depois de 24 horas; devolve um Pix recebido, inteiro ou em parte. Tudo aparece no extrato com identificador fim a fim e comprovante.
- **Testes que não podem faltar:** CRC16 e campos do BR Code contra os exemplos do manual; ida e volta gerar e ler; código adulterado recusado; chave de CPF de outra pessoa recusada; chave duplicada em 20 processos fica com um dono; 40 Pix de R$ 100,00 com limite de R$ 500,00 passam 5; virada das 20h e das 6h; aumento de limite não vale antes do prazo; 20 devoluções parciais simultâneas não passam do valor; devolução fora do prazo e sem saldo recusadas; Pix para si mesmo recusado; consulta de chave limitada por minuto.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO composer corrida:pg && BANCO npm run e2e -- pix && TELA node tools/midia/prints.mjs pix`
- **Critérios:** 18 a 23, e a parte de Pix de 17, 40 e 42.

### T4: empréstimo

- **Papel, modelo, effort:** dev-back, opus, high. **Depende de:** T2.
- **Arquivos:** os da fase `Loans`: `config/loans.php`; migrations de `loans` e `loan_installments`; `app/Domain/Loans/{AmortizationSchedule,IofCalculator,LateCharges,EffectiveCost}.php`; `app/Services/Loans/**` (simular, contratar, pagar parcela, débito automático, atraso); `app/Listeners/LoansDailyRoutine.php`; telas de simulação, contratação, contrato e parcelas; `tests/fixtures/loans/**` com tabelas conferidas fora do sistema.
- **Antes de escrever, conferir e registrar em `docs/decisoes/T4.md`:** alíquotas de IOF no texto compilado do Decreto 6.306/2007, multa e juros de mora, e a forma de arredondar cada parcela.
- **Resultado:** a pessoa simula Price e SAC lado a lado, vê parcela a parcela, taxa, IOF e custo efetivo total, contrata e recebe o valor líquido. Paga parcela à mão ou por débito automático no vencimento. Parcela não paga entra em atraso com multa e mora, calculadas pela rotina do dia. A última parcela encerra o contrato. O estado `renegotiated` já existe e a rotina o ignora, para a T6.
- **Testes que não podem faltar:** tabelas Price e SAC iguais às fixas, ao centavo; soma das amortizações igual ao principal para 200 combinações geradas; IOF por parcela com teto de 365 dias; vencimento em mês curto; contratação repetida com a mesma chave libera uma vez; limite pré-aprovado e recusa com atraso; mesma parcela paga por 20 processos debita uma vez; rotina do mesmo dia duas vezes não cobra de novo; 60 dias avançados de uma vez dão o mesmo resultado que um a um; contrato quitado zera o a receber.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO composer corrida:pg && BANCO npm run e2e -- loans && TELA node tools/midia/prints.mjs loans`
- **Critérios:** 24 a 28, e a parte de empréstimo de 17, 40 e 42.

### T5: consórcio

- **Papel, modelo, effort:** dev-back, opus, high. **Depende de:** T2.
- **Arquivos:** os da fase `Consortium`: `config/consortium.php`; migrations de `consortium_groups`, `consortium_quotas`, `consortium_installments`, `consortium_assemblies`, `consortium_bids`; `app/Domain/Consortium/{QuotaPlan,AssemblyDraw,BidRanking}.php`; `app/Services/Consortium/**` (aderir, pagar parcela, ofertar e cancelar lance, realizar assembleia); `app/Listeners/ConsortiumDailyRoutine.php`; telas de grupos, cota, parcelas, lance e assembleias, com o cartão de simulador "realizar assembleia"; seed com um grupo em andamento (48 cotas, 24 meses, participantes fictícios com conta e saldo) e um em formação.
- **Antes de escrever, conferir e registrar em `docs/decisoes/T5.md`:** as regras de contemplação da Lei 11.795/2008 e da Resolução BCB 285/2023, e o que foi simplificado.
- **Resultado:** a pessoa vê os grupos, adere a uma cota livre, paga a parcela repartida entre fundo comum, reserva e taxa, oferta lance com o valor retido e acompanha a assembleia: sorteio com semente registrada, melhor lance, contemplação só com saldo no grupo, carta creditada na conta, lance vencedor abatendo as últimas parcelas e perdedores liberados. A tela diz que creditar a carta na conta é simplificação.
- **Testes que não podem faltar:** parcela sem sobra de centavo; duas pessoas na última cota, em 20 processos, uma leva; repartição da parcela fecha no livro-caixa; mesma semente, mesmo sorteado; cota em atraso ou já contemplada fora do sorteio; empate de lance; fundo insuficiente não contempla; assembleia do mesmo mês em 20 processos contempla uma vez; lance retido e liberado sem diferença de centavo; grupo levado até o fim: todas as cotas contempladas e os fundos fecham.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO composer corrida:pg && BANCO npm run e2e -- consortium && TELA node tools/midia/prints.mjs consortium`
- **Critérios:** 29 a 33, e a parte de consórcio de 40 e 42.

### T6: renegociação de dívida

- **Papel, modelo, effort:** dev-back, sonnet, high. **Depende de:** T4.
- **Arquivos:** os da fase `Debts`: `config/debts.php`; migrations de `debt_agreements` e `debt_agreement_installments`; `app/Domain/Debts/AgreementQuote.php`; `app/Services/Debts/**` (listar dívidas, propor, aceitar, pagar parcela do acordo, quebrar); `app/Listeners/DebtsDailyRoutine.php`; telas de dívidas, proposta e acordo; ajustes pequenos em `app/Services/Loans/**` para suspender e devolver parcelas.
- **Resultado:** a pessoa vê o que deve com encargos até hoje, compara pagar à vista com desconto ou entrada mais parcelas, aceita pagando a entrada e acompanha o acordo. Cumprido, a dívida encerra. Com parcela vencida além da tolerância, a rotina do dia quebra o acordo: o desconto é desfeito por lançamento novo, o que foi pago abate a dívida original e ela volta a correr.
- **Testes que não podem faltar:** proposta igual a exemplos fixos; aceitar duas vezes cria um acordo só; encargos da dívida original param enquanto o acordo vale; acordo cumprido zera o a receber; quebra no dia certo e uma vez só, mesmo com a rotina repetida; depois da quebra, dívida original menos o pago, com encargos desde o vencimento original; novo acordo depois da quebra; acordo de outra pessoa com 404.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO npm run e2e -- debts && TELA node tools/midia/prints.mjs debts`
- **Critérios:** 34 a 37, e a parte de renegociação de 40 e 42.

### T7: testes cruzados e de ponta a ponta

- **Papel, modelo, effort:** tester, sonnet, high. **Depende de:** T3, T5, T6.
- **Arquivos:** `tests/**` menos `tests/e2e/site.spec.ts`; `package.json` (`@axe-core/playwright`, versão exata); `docs/checklist-de-teste.html`; correções em `app/**`, cada uma com o teste que a pegou; `docs/decisoes/T7.md`.
- **Resultado:** uma suíte que tenta quebrar o dinheiro com tudo ligado, e a jornada inteira provada no celular e no computador. O que falhar é corrigido ou escrito como defeito aberto, com o comando que reproduz.
- **Testes que não podem faltar:** corrida mista: 40 processos por 60 segundos sorteando transferência, Pix, devolução, saque, parcela, lance e avanço de dia, com `bank:audit` passando no fim, em SQLite e PostgreSQL; processos mortos com `SIGKILL` no meio e `bank:audit` passando; matriz de isolamento de todos os recursos (404); toda operação pública recusa chave vazia; jornada completa em 375 e 1440 px: registro, conta, depósito, transferência, Pix nos dois sentidos, devolução, empréstimo com atraso, acordo e quebra, consórcio com lance e assembleia; conferência de acessibilidade em cada tela do banco; nenhuma tela pede nada a outro servidor; checklist feliz, falha e borda em HTML.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO composer corrida:pg && BANCO npm run e2e`
- **Critérios:** reforça 5, 8, 9, 40, 41, 42 e 43; fecha o que sobrou de 17.

### T8: repositório, CI e página

- **Papel, modelo, effort:** dev-front, opus, medium. **Depende de:** T3, T5, T6.
- **Arquivos:** `README.md` (substitui o do esqueleto do Laravel: o que é, aviso de estudo, instalar e usar em passos, limites conhecidos, o que foi provado em cada banco) e `README.en.md` curto; `LICENSE` (MIT), `NOTICE` (fontes OFL, ícones Apache-2.0, Flux); `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`; `.github/ISSUE_TEMPLATE/**`, `.github/PULL_REQUEST_TEMPLATE.md`; `.github/workflows/ci.yml` (estilo, análise e testes; corrida em SQLite, PostgreSQL 18 e MySQL 8.4, com `bank:audit`; teste de navegador) e `pages.yml` (envio do artefato e publicação em jobs separados, com `needs`); `docs/primeiras-tarefas.md`; `docs/roteiro-do-dono.md` (push, Pages, primeira execução do CI, apagar o legado, licença do Flux, nome); `tools/conferir-publicacao.sh`; `tools/midia/video.mjs`; `site/**` (HTML e CSS sem build, tokens e fontes WOFF2 com as licenças, `site/assets/extrato.json` exportado de uma execução real, prints e vídeo); `tests/e2e/site.spec.ts`.
- **Resultado:** quem chega pelo repositório entende, instala e usa. A primeira dobra da página é a folha de extrato funcionando, com lançamentos reais entrando e o saldo correndo; abaixo, prints e vídeo gravados do produto. A página não mostra obra: traz um link curto para os limites conhecidos. O CI está escrito e conferido no que dá para conferir sem push.
- **Testes que não podem faltar:** `tools/conferir-publicacao.sh` falha com caminho da máquina, e-mail ou nome do dono, segredo e `APP_KEY` preenchida; a página abre sem JavaScript com todo o conteúdo; sem rolagem horizontal em 375 px; nenhum pedido para outro servidor; cada arquivo de workflow carrega como YAML válido; os comandos do README rodados numa cópia limpa em pasta temporária.
- **Prova:** `sh tools/conferir-publicacao.sh && BANCO npm run e2e -- site && TELA node tools/midia/prints.mjs site`, mais os prints da página em 375, 768 e 1440 px olhados um a um.
- **Critérios:** 44, 45 e o lado do README de 1 e 38.

### T9: QA com prints e vídeo reais

- **Papel, modelo, effort:** qa, sonnet, high. **Depende de:** T7, T8.
- **Arquivos:** `docs/validacao.md`; `docs/evidencias/**` (prints de cada tela em 375, 768 e 1440 px e o vídeo); `site/assets/**` regravado se algo mudou; `docs/roteiro-do-dono.md` atualizado. Defeito achado volta para quem escreveu; a QA não corrige código do produto.
- **Resultado:** cada um dos 45 critérios com o comando rodado, a saída e sim ou não, numa instalação limpa feita só pelo README em pasta temporária. Prints de todas as telas e um vídeo da jornada (conta, depósito, Pix, empréstimo com atraso, acordo, consórcio com assembleia) gravados do produto rodando, sem a tela do dono. O que não pôde ser provado aqui (MySQL, CI, Pages) fica escrito como não testado, com o passo que falta no roteiro do dono. As telas são abertas e olhadas, não aprovadas por leitura de CSS.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO composer corrida:pg && BANCO npm run e2e && sh tools/conferir-publicacao.sh && TELA node tools/midia/prints.mjs todos && TELA node tools/midia/video.mjs`, com `docs/validacao.md` preenchido e `python3 ../programa/bin/faxina` sem sobra deste projeto.
- **Critérios:** todos, de 1 a 45.

## Checklist final

- [ ] Os 45 critérios têm comando e saída em `docs/validacao.md`.
- [ ] `composer check`, `composer corrida`, `composer corrida:pg` e `npm run e2e` passam numa cópia limpa.
- [ ] `bank:audit` sai com 0 depois da corrida mista.
- [ ] Cada tela foi olhada em 375, 768 e 1440 px e as imagens estão em `docs/evidencias/design/`.
- [ ] `site/` abre com a folha funcionando, prints e vídeo reais.
- [ ] `tools/conferir-publicacao.sh` passa.
- [ ] Nenhuma coluna existente foi alterada ou apagada; o legado sem uso está no roteiro do dono.
- [ ] Nenhum processo, servidor ou pasta temporária deste projeto ficou para trás.
- [ ] Nada foi enviado: sem push, PR ou merge.
