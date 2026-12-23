# banking: plano de implementação

> Para quem executa: tarefa por tarefa, com teste primeiro. Leia antes `../programa/pedidos/banking.md` (vale mais que este plano), `docs/objetivo.md` e `docs/arquitetura.md`. Este plano não repete o que está lá.

**Objetivo:** terminar o sistema bancário de estudo que já existe: conta, extrato, entrada, saída, transferência, Pix, empréstimo, consórcio e renegociação, sobre um livro-caixa de partida dobrada em que nenhuma corrida cria ou some com dinheiro.

**Stack:** PHP 8.4, Laravel 13.49.0, Livewire 4.4.13, Flux 2.22.0, wire-elements/modal 4.0.0, Fortify 1.45.0, Tailwind 4, Vite 7, SQLite 3.54 em desenvolvimento. PostgreSQL 18.7 local só para a corrida (`embedded-postgres` 18.7.0-beta.19 em `tools/pg/`); PostgreSQL 18 e MySQL 8.4 no CI. Teste: PHPUnit 12.5.50, Larastan 3.16.0, Pint 1.33.0, Playwright com o Chrome instalado. Vídeo: quadros da página montados com o `ffmpeg` da máquina.

**Skills:** `ponytail`, `clean-code`, `clean-architecture`, `system-design`, `style-edsu` (leia o bloco antes de tocar nele), `laravel-best-practices`. Nas telas e na página, `front-end-design-system`.

## Fluxo

T1 base e livro-caixa → T2 fio do registro ao extrato → T3 identidade e telas da conta → (T4 Pix ∥ T5 empréstimo e renegociação ∥ T6 consórcio) → (T7 testes cruzados ∥ T8 repositório e página) → T9 QA

São 9 tarefas. A antiga T1 foi dividida em duas, cada uma com revisão, e a renegociação entrou na tarefa do empréstimo (arquitetura, D25).

Resultado esperado: os 45 critérios de `docs/objetivo.md` com comando e saída em `docs/validacao.md`, e `site/` com prints e vídeo do produto rodando.

## Cenários que o pedido não previu

- A tela de transferência fica aberta e a confirmação vence: a ação é recusada no servidor, nada sai, e a pessoa confirma de novo.
- Alguém chama pelo navegador uma ação de simulador com `BANKING_SIMULATOR=false`: 404, nada é creditado.
- Quem entrou pelo Google e não tem senha confirma pela conta Google, como já era, ou por 2FA. A tela de confirmação oferece os três caminhos.
- Quem pega uma sessão aberta e tenta adivinhar o código 2FA para liberar a transferência esbarra no limite de 5 tentativas por minuto.
- Sem internet, ou com e-mail `@example.com`: o registro e a abertura da conta funcionam. Busca de CEP fora do ar: a pessoa digita o endereço.
- Quem registra com CPF ganha um `Business` sem `tax_id`: o documento do titular vem do usuário.
- Vencimento em dia 29, 30 ou 31 cai no último dia do mês curto.
- Centavo que sobra de divisão vai para a última parcela, nunca some.
- Avançar 60 dias de uma vez processa dia por dia, em ordem.
- Pix às 19h59 e às 20h00 contam em períodos diferentes.
- Devolver um Pix sem ter saldo é recusado. A mesma devolução enviada duas vezes conta uma vez.
- Transferir ou mandar Pix para a própria conta é recusado.
- Mês de consórcio sem nenhum lance: a assembleia contempla por sorteio enquanto o fundo cobrir, para não sobrar cota no fim.
- Cota de consórcio que para de pagar, antes ou depois de contemplada: o encerramento do grupo diz o que acontece com ela e com os fundos.
- Quem adere a um grupo de consórcio já andando paga o mesmo total nas assembleias que faltam.
- Acordo quebrado depois de pagamentos: o pago abate primeiro encargos, depois juros, depois principal, e a parcela mostra o que já foi pago.
- Banco de quem já usava a carteira antiga: o saldo não é importado na v1. A conta começa em zero e isso está nos limites conhecidos.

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
- Operação com registro próprio segue uma ordem só: `post`, parar se vier repetido, e só então o `UPDATE` condicional do registro. `UPDATE` sem linha afetada desfaz a transação inteira.
- Middleware de rota não protege ação do Livewire. Toda ação de saída de dinheiro chama `confirmation()` e passa o `RecentConfirmation` ao serviço, que o exige como parâmetro. Toda ação de simulador começa por `simulator()`. A conta vem sempre de `account()`. Quem cria uma ação dessas escreve os dois testes pela chamada da ação do componente, que é o caminho que não passa pelo middleware da rota: com a confirmação vencida nada é lançado; com o simulador desligado a resposta é 404 e nada é creditado.
- Teste de corrida não usa `RefreshDatabase` nem `:memory:`: banco em arquivo ou PostgreSQL, com `migrate:fresh`, processos de verdade, e `bank:audit` no fim.
- Todo teste roda com `Http::preventStrayRequests()`. O ambiente de teste mora no `phpunit.xml`. A `APP_KEY` de teste é gerada na hora, em `tests/bootstrap.php` e no lançador dos servidores de teste. Não existe `.env.testing` e nenhuma chave vai para arquivo versionado.
- Migrations só acrescentam. Alterar ou apagar coluna existente: não faça; registre em `docs/decisoes/T<n>.md` e nas pendências.
- O que é da loja (produtos, categorias, cupons, links, cobranças, clientes, planos, webhooks) não é reescrito. Mudança em código que já existia fora da loja (registro, confirmação, busca de CEP) é a menor possível e vai para `docs/decisoes/T<n>.md`.
- Estilo `style-edsu`: `declare(strict_types=1)`, classes `final`, retorno cedo, sem abreviação, `Log::channel('banking')` com mensagem fixa, rota de tela com `Route::view()` e Blade intermediária, `mount()` primeiro e `render()` por último, sem `@php` na Blade, classe condicional com `@class`, código em inglês e tela em português. Arquivo novo mora onde os iguais já moram.
- Dado de exemplo é inventado: documento válido só no formato, e-mail `@example.com`. Nada de caminho da máquina, e-mail ou nome do dono em arquivo, print, vídeo ou commit.
- Toda tela do banco mostra o aviso de sistema de estudo. Ação de simulador fica em cartão marcado, que só é desenhado com `BANKING_SIMULATOR=true`.
- Parâmetro novo entra em `config/` com valor, fonte e data da conferência. Confira a fonte oficial antes de fixar.
- Decisão tomada na tarefa vai em `docs/decisoes/T<n>.md`, um arquivo por tarefa.
- Commits locais na branch `feat/core-banking`, pequenos, uma linha (`feat: ...`, `fix: ...`), só com os seus arquivos (`git commit -- <arquivos>`), sem coautoria de IA. Sem push, PR ou merge.
- Simplificação consciente leva comentário `ponytail:` com o teto e a saída.
- O que não foi executado é escrito como não testado.
- Quem entrega tela roda `tools/midia/prints.mjs <grupo>`, olha as imagens em 375, 768 e 1440 px, corrige e guarda em `docs/evidencias/design/`.

## Como as tarefas paralelas não se pisam

A T1 e a T2 deixam as convenções prontas, para nenhuma fase editar arquivo comum:

- `routes/web.php` carrega todo `routes/bank/*.php` dentro do grupo com `auth` e conta aberta (T2).
- `DatabaseSeeder` roda, em ordem alfabética, todo seeder de `database/seeders/Bank/` (T2).
- A rotina do dia dispara `BusinessDayStarted`; cada fase tem o seu listener em `app/Listeners/`, descoberto sozinho (T2).
- Cada fase insere os seus tipos em `transaction_types` na própria migration e tem o seu `config/<fase>.php`.
- O cenário de corrida é uma classe em `tests/Corrida/Scenarios/<Fase>/`, chamada pelo nome (T1).
- `MovesMoney` e `RecentConfirmation` já existem; as fases só usam (T2).
- O menu da T3 já traz todos os itens; cada um aparece quando a rota existe.

| Par | Cada uma mexe só em |
|---|---|
| T4 ∥ T5 ∥ T6 | As fases dela (T4: Pix; T5: Loans e Debts; T6: Consortium). Para cada fase `<F>`: `config/<f>.php`, migrations das tabelas dela, `app/Domain/<F>/**`, `app/Services/<F>/**`, modelos dela, `app/Livewire/<F>/**`, `app/Listeners/<F>*.php`, `resources/views/{banking,livewire}/<f>/**`, `routes/bank/<f>.php`, `database/seeders/Bank/<F>Seeder.php`, `tests/{Unit,Feature}/<F>/**`, `tests/Corrida/Scenarios/<F>/**`, `tests/Corrida/<F>Test.php`, `tests/e2e/<f>.spec.ts`, `tools/midia/grupos/<f>.json`, `docs/decisoes/T<n>.md` |
| T7 ∥ T8 | T7: `tests/**` menos `tests/e2e/site.spec.ts`, `docs/checklist-de-teste.html`, `package.json` e correções em `app/**`. T8: `site/**`, `README.md`, `README.en.md`, `LICENSE`, `NOTICE`, arquivos de comunidade, `.github/**`, `docs/primeiras-tarefas.md`, `docs/roteiro-do-dono.md`, `tools/conferir-publicacao.sh`, `tools/midia/roteiros/**`, `tests/e2e/site.spec.ts` |

Depois da T3 ficam congelados: `resources/css/app.css`, `resources/views/layouts/**`, `resources/views/components/bank/**`, `tools/midia/prints.mjs` e `tools/midia/video.mjs`. Faltou componente: crie na pasta da sua fase e registre. `composer.json` e `package.json` só mudam na T1, na T3 e na T7. Falha de estilo, análise ou teste em arquivo de outra tarefa paralela não é sua: confira com `git status` e rode a prova de novo no fim.

## Tarefas

### T1: base, subida de versão e livro-caixa

- **Papel, modelo, effort:** dev-back, opus, xhigh. **Depende de:** nada.
- **Arquivos:** `composer.json` e `composer.lock` (versões da seção 2 da arquitetura; sai `lucascudo/laravel-pt-br-localization`); `package.json` e `package-lock.json` (Playwright em versão exata, script `e2e`); `.env.example` (SQLite, `APP_KEY` vazia, `BANKING_SIMULATOR`); `config/{app,database,logging,banking}.php` (fuso, SQLite com WAL, `busy_timeout` e `transaction_mode` IMMEDIATE trocado na linha que já existe, canal `banking`); `phpunit.xml`, `tests/bootstrap.php` (gera a `APP_KEY`), `tests/TestCase.php` (`Http::preventStrayRequests()`), `pint.json`, `phpstan.neon` e baseline da loja; o que a subida para Laravel 13, Livewire 4 e wire-elements/modal 4 exigir nos componentes e views que já existem, e só isso, listado em `docs/decisoes/T1.md`; `app/Livewire/Auth/Register.php` (`email:dns,rfc` vira `email:rfc`); `config/banks.php` e `app/Services/Integration/BrasilAPIService.php` (a lista de bancos do saque passa a ser local, sem chamada à BrasilAPI); migrations do livro-caixa em SQL portátil, com `CHECK` e gatilhos por banco; `app/Domain/{Money,Ledger/Posting}.php`; `app/Services/Ledger/{LedgerService,LedgerAudit}.php`; modelos `LedgerAccount`, `LedgerTransaction`, `LedgerEntry`; `app/Console/Commands/BankAudit.php`; `database/seeders/**` (dados inventados em `@example.com`); `tools/pg/**`; `tools/e2e/servidor.sh` (banco em `mktemp`, `migrate:fresh --seed`, servidor na 4502, `trap`); `tests/{Unit,Feature,Corrida}/**` com o lançador de processos; `playwright.config.ts`, `tests/e2e/legado.spec.ts`, `tests/e2e/apoio/totp.ts` (TOTP com `node:crypto`, sem dependência nova); `docs/decisoes/T1.md`.
- **Resultado:** o projeto roda em Laravel 13 e Livewire 4 e o que já funcionava continua funcionando ao clique, não só respondendo 200. O registro aceita `@example.com` e não consulta DNS, e o cadastro da conta bancária do saque não depende de internet. O livro-caixa existe nos três bancos, com `LedgerService::post` idempotente, e `bank:audit` confere as cinco invariantes. A corrida passa em SQLite e PostgreSQL, com contraprova. `composer check`, `composer corrida`, `composer corrida:pg` e `npm run e2e` existem e rodam numa cópia limpa sem chave em arquivo.
- **Testes que não podem faltar:** `Money` (ler e escrever, sem float, limites); lançamento desbalanceado, perna zero e chave vazia recusados; 40 processos nos últimos R$ 100,00; anel de 1.200 transferências; mesma chave em 40 processos e mesma chave com outros dados; a contraprova do modo ingênuo; `UPDATE` e `DELETE` em lançamento recusados; `CHECK` recusa saldo negativo; `bank:audit` acusa cada violação injetada; esquema sem coluna de dinheiro decimal nova; registro de uma pessoa com `@example.com`, sem acesso à rede; busca de banco no cadastro da conta bancária sem nenhum pedido HTTP; as 14 telas antigas com 200; no navegador (`legado.spec.ts`): criar webhook, abrir o modal de categoria, ativar e confirmar o 2FA, encerrar outra sessão e cadastrar a conta bancária do saque, sem erro no console.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO composer corrida:pg && BANCO npm run build && BANCO npm run e2e -- legado`
- **Critérios:** 4 a 10, o registro do critério 1 e a parte de chave e `.env.example` do 44.

### T2: fio completo, do registro ao extrato com dois lados

- **Papel, modelo, effort:** dev-back, opus, xhigh. **Depende de:** T1.
- **Arquivos:** migrations: colunas novas em `wallets`, `wallet_holds` e `withdrawal_requests`, `bank_settings`, tipos novos em `transaction_types`; `app/Domain/Accounts/AccountNumber.php`; `app/Services/Bank/{BusinessDate,RecentConfirmation}.php`, `app/Services/Accounts/OpenAccount.php`; `app/Services/Wallet/**` religado ao livro-caixa (depósito, transferência, retenção, saque, estorno, saldo a liberar) com centavos e chave; `app/Services/AddressService.php` e `app/Services/Integration/BrasilAPIService.php` (só o tempo limite de 3 s); ajustes em `Wallet`, `WalletHold`, `WithdrawalRequest`; `app/Events/BusinessDayStarted.php`; `app/Http/Middleware/EnsureAccountIsOpen.php`; `app/Livewire/Concerns/MovesMoney.php`; `app/Providers/FortifyServiceProvider.php` (limite na confirmação de senha, tela inicial `/conta`), `config/{fortify,banking}.php`; `app/Console/Commands/RunBankDay.php` e `WalletTestCommand` ajustado; `app/Livewire/{Account,Statement,Transfer,Simulator}/**` e `Withdrawals/{Index,Form}` ajustados, com as views e as Blades intermediárias, ainda no visual atual; `routes/web.php` (limite em `/user/confirm-sudo-2fa`, carga de `routes/bank/*.php`), `routes/bank/core.php`; `database/seeders/DatabaseSeeder.php` e `database/seeders/Bank/**` (três titulares com conta); `tests/{Unit,Feature,Corrida}/**` do que entra aqui; `tests/e2e/fio.spec.ts`; `docs/decisoes/T2.md`.
- **Resultado:** num sistema recém-instalado e sem internet, a pessoa se registra, abre a conta e recebe agência e número, credita um depósito pelo simulador, transfere para outra conta vendo o nome do destino, e as duas contas mostram a linha no extrato com o saldo corrido. O saque que já existia retém, liquida e devolve pelo livro-caixa. Saída de dinheiro só passa com identidade confirmada há até 15 minutos, conferida dentro da ação. Ação de simulador com o simulador desligado responde 404. `bank:run-day` fecha os dias e dispara o evento. As convenções da seção anterior estão no lugar.
- **Testes que não podem faltar:** abertura repetida não muda o número; dígito verificador; sem conta aberta, a tela leva para a abertura e a ação chamada direto não lança nada; busca de CEP fora do ar e lenta (`Http::fake`) e a conta abre; pela chamada da ação do componente: transferência e pedido de saque com a confirmação vencida não movem dinheiro, e depósito com o simulador desligado responde 404 e não credita; serviço de saída não aceita chamada sem `RecentConfirmation`; sexta tentativa de código 2FA e de senha em um minuto é recusada sem gravar a confirmação; confirmação pelo Google (Socialite simulado) vale; conta inexistente, a própria conta, valor zero, negativo e acima do saldo recusados; 40 saques simultâneos nunca retêm mais que o saldo; rotina do dia repetida e interrompida; conta de outra pessoa com 404; no navegador (`fio.spec.ts`): registro com `@example.com`, abertura, depósito, transferência e extrato dos dois lados.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO composer corrida:pg && BANCO npm run e2e -- fio`
- **Critérios:** 1, 2, 3, 14, 15, 16, 17 (transferência e saque), 41, a busca de CEP do 43, e o esqueleto de 11, 38 e 40.

### T3: identidade, menu no celular e telas da conta

- **Papel, modelo, effort:** dev-front, opus, high. **Depende de:** T2.
- **Arquivos:** `package.json` (`@fontsource` de Fraunces, Plus Jakarta Sans e IBM Plex Mono, `@material-symbols/font-400`, versões exatas); `resources/css/app.css` (tokens da arquitetura em `@theme`), `resources/js/app.js`; `resources/views/layouts/{app,guest}.blade.php` (sem CDN e sem imagem de fora, barra inferior no celular, menu com todos os itens do banco e a loja agrupada, aviso de estudo); `resources/views/banking/welcome.blade.php` (a imagem de servidor de terceiro sai; entra um print real do produto, em `public/`); `resources/views/components/bank/**`; rota e view de `/design-system` (só local); views e classes de `Account` (início e abertura), `Statement` (período, filtros, saldo inicial e final, CSV, impressão), `Transfer` (etapas e confirmação), `Simulator`, `Parameters` e `Receipt`, com `routes/bank/core.php`; ajuste visual de `Withdrawals`; `tools/midia/prints.mjs`, `tools/midia/video.mjs` (grava um roteiro: quadros da página e montagem com o `ffmpeg` da máquina; sem `ffmpeg`, para com mensagem clara), `tools/midia/grupos/base.json`, `tools/midia/roteiros/extrato.mjs`; `tests/Feature/{Statement,Receipt,Parameters}/**`, `tests/e2e/base.spec.ts`; `docs/evidencias/design/**`; `docs/decisoes/T3.md`.
- **Resultado:** o banco ganha a folha de livro-caixa: extrato pautado com Débito, Crédito e Saldo alinhados, comprovante picotado, saldo que conta até o valor novo quando a linha entra. No celular há barra inferior e nenhuma tela rola para o lado. Todas as telas da T2 têm vazio, carregando, erro, sucesso, texto longo e muitos dados. Os componentes cobrem o que as fases vão precisar: folha, linha, valor, campo de dinheiro, comprovante, etapas, cartão de simulador, estados. A tela Parâmetros lista valor, fonte e data de cada parâmetro. As telas da loja abrem no layout novo sem quebrar. O caminho do vídeo está provado: um vídeo curto do extrato, gravado do produto rodando.
- **Testes que não podem faltar:** inicial + entradas − saídas = final; CSV com a mesma soma da tela; comprovante de outra conta com 404; código de autenticação muda se o valor mudar; o e2e falha com qualquer pedido para outro servidor, inclusive na tela inicial e nas de visitante, e com rolagem horizontal em 375 px; navegação só por teclado da transferência; `prefers-reduced-motion` sem animação; o vídeo curto tem trilha de vídeo e duração maior que zero, conferidas com `ffprobe`.
- **Prova:** `PESADO composer check && BANCO npm run e2e -- base && TELA node tools/midia/prints.mjs base && TELA node tools/midia/video.mjs extrato`, mais os prints olhados um a um: tela inicial, início, abertura, extrato (vazio, 3 linhas, 400 linhas), comprovante, transferência (cada etapa e erro), saques, parâmetros e uma tela da loja, em 375, 768 e 1440 px.
- **Critérios:** 11, 12, 13, 38, 39, 42 (base), 43.

### T4: Pix

- **Papel, modelo, effort:** dev-back, opus, high. **Depende de:** T3.
- **Arquivos:** os da fase `Pix` (tabela de paralelas): `config/pix.php`; migrations de `pix_keys`, `pix_payments`, `pix_refunds`, `pix_limits`, `pix_limit_usages`; `app/Domain/Pix/{PixKey,BrCode,EndToEndId}.php`; `app/Services/Pix/**` (diretório interno, banco externo simulado, enviar, receber, devolver, limites); telas de enviar, receber, chaves, limites e devolução, com o cartão de simulador "receber de outro banco"; seed com chaves fictícias.
- **Antes de escrever, conferir e registrar em `docs/decisoes/T4.md`:** o leiaute do BR Code e os exemplos do manual do Banco Central, o formato do identificador fim a fim, a quantidade de chaves por conta, o prazo de devolução e a regra de limites em vigor.
- **Resultado:** a pessoa cadastra e remove chaves; manda Pix por chave vendo nome e documento mascarado; gera código copia e cola com QR, com e sem valor; cola um código e paga; ajusta limite diurno e noturno, com redução na hora e aumento depois de 24 horas; devolve um Pix recebido, inteiro ou em parte. Tudo aparece no extrato com identificador fim a fim e comprovante.
- **Testes que não podem faltar:** CRC16 e campos do BR Code contra os exemplos do manual; ida e volta gerar e ler; código adulterado recusado; chave de CPF de outra pessoa recusada; chave duplicada em 20 processos fica com um dono; 40 Pix de R$ 100,00 com limite de R$ 500,00 passam 5; virada das 20h e das 6h; aumento de limite não vale antes do prazo; 20 devoluções parciais simultâneas não passam do valor; a mesma devolução repetida com a mesma chave aumenta `refunded_cents` uma vez só e deixa o resto devolvível; devolução fora do prazo e sem saldo recusadas; Pix para si mesmo recusado; consulta de chave limitada por minuto; envio e devolução com a confirmação vencida não movem dinheiro; "receber de outro banco" com o simulador desligado responde 404.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO composer corrida:pg && BANCO npm run e2e -- pix && TELA node tools/midia/prints.mjs pix`
- **Critérios:** 18 a 23, e a parte de Pix de 14, 17, 40 e 42.

### T5: empréstimo e renegociação de dívida

- **Papel, modelo, effort:** dev-back, opus, xhigh. **Depende de:** T3.
- **Arquivos:** os das fases `Loans` e `Debts`. Empréstimo: `config/loans.php`; migrations de `loans` e `loan_installments` (com as três colunas `paid_*_cents`); `app/Domain/Loans/{AmortizationSchedule,IofCalculator,LateCharges,EffectiveCost}.php`; `app/Services/Loans/**` (simular, contratar, pagar parcela, débito automático, atraso); `app/Listeners/LoansDailyRoutine.php`; telas de simulação, contratação, contrato e parcelas; `tests/fixtures/loans/**` com tabelas conferidas fora do sistema. Renegociação: `config/debts.php`; migrations de `debt_agreements` e `debt_agreement_installments`; `app/Domain/Debts/AgreementQuote.php`; `app/Services/Debts/**` (listar dívidas, propor, aceitar, pagar parcela do acordo, quebrar); `app/Listeners/DebtsDailyRoutine.php`; telas de dívidas, proposta e acordo.
- **Antes de escrever, conferir e registrar em `docs/decisoes/T5.md`:** alíquotas de IOF no texto compilado do Decreto 6.306/2007, multa e juros de mora, a forma de arredondar cada parcela e a ordem de abatimento dos arts. 354 e 355 do Código Civil.
- **Duas entregas, nesta ordem, cada uma com a prova rodada e os commits dela:** primeiro o empréstimo; depois a renegociação, pelas pernas e pelo exemplo da seção 6 da arquitetura.
- **Resultado:** a pessoa simula Price e SAC lado a lado, vê parcela a parcela, taxa, IOF e custo efetivo total, contrata e recebe o valor líquido. Paga parcela à mão ou por débito automático no vencimento. Parcela não paga entra em atraso com multa e mora, calculadas pela rotina do dia. A última parcela encerra o contrato. Depois, a pessoa vê o que deve com encargos até hoje, compara pagar à vista com desconto ou entrada mais parcelas, aceita pagando a entrada e acompanha o acordo. Cumprido, a dívida encerra. Com parcela vencida além da tolerância, a rotina do dia quebra o acordo: o desconto é desfeito por lançamento novo, o pago abate a dívida original na ordem fixada e o resto volta a correr, com o valor já pago à vista em cada parcela.
- **Testes que não podem faltar:** tabelas Price e SAC iguais às fixas, ao centavo; soma das amortizações igual ao principal para 200 combinações geradas; IOF por parcela com teto de 365 dias; vencimento em mês curto; contratação repetida com a mesma chave libera uma vez; contratação com a confirmação vencida não libera; limite pré-aprovado e recusa com atraso; mesma parcela paga por 20 processos debita uma vez; rotina do mesmo dia duas vezes não cobra de novo; 60 dias avançados de uma vez dão o mesmo resultado que um a um; contrato quitado zera o a receber. Renegociação: proposta igual a exemplos fixos; desconto maior que os encargos recusado; aceitar duas vezes cria um acordo só; aceite sem saldo para a entrada não lança nada; o exemplo numérico da arquitetura, lançamento a lançamento, com cada um fechando em zero; encargos da dívida original param enquanto o acordo vale; acordo cumprido zera `agreements_receivable` e mantém o desconto; quebra no dia certo e uma vez só, mesmo com a rotina repetida; quebra com pagamento menor e maior que os encargos, conferindo `paid_*_cents`, receita igual ao recebido e desconto em zero; parcela paga em parte quitada depois pelo que falta; novo acordo depois da quebra; acordo de outra pessoa com 404.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO composer corrida:pg && BANCO npm run e2e -- loans debts && TELA node tools/midia/prints.mjs loans && TELA node tools/midia/prints.mjs debts`
- **Critérios:** 24 a 28, 34 a 37, e a parte de empréstimo e renegociação de 17, 40 e 42.

### T6: consórcio

- **Papel, modelo, effort:** dev-back, opus, high. **Depende de:** T3.
- **Arquivos:** os da fase `Consortium`: `config/consortium.php`; migrations de `consortium_groups`, `consortium_quotas`, `consortium_installments`, `consortium_assemblies`, `consortium_bids`; `app/Domain/Consortium/{QuotaPlan,AssemblyDraw,BidRanking}.php`; `app/Services/Consortium/**` (aderir, pagar parcela, ofertar e cancelar lance, realizar assembleia, encerrar grupo); `app/Listeners/ConsortiumDailyRoutine.php`; telas de grupos, cota, parcelas, lance e assembleias, com o cartão de simulador "realizar assembleia"; seed com um grupo em andamento (48 cotas, 24 meses, participantes fictícios com conta e saldo) e um em formação.
- **Antes de escrever, conferir e registrar em `docs/decisoes/T6.md`:** as regras de contemplação da Lei 11.795/2008 e da Resolução BCB 285/2023 (sorteio antes do lance, quem concorre, fundo de reserva, restituição ao excluído) e o que foi simplificado. As regras da seção 6 da arquitetura valem; se a fonte contrariar alguma, corrija lá primeiro.
- **Resultado:** a pessoa vê os grupos, adere a uma cota livre, paga a parcela repartida entre fundo comum, reserva e taxa, oferta lance em parcelas inteiras com o valor retido e acompanha a assembleia: ordem sorteada com semente registrada, melhor lance, contemplação enquanto o fundo cobrir, carta creditada na conta, lance vencedor quitando as últimas parcelas e perdedores liberados. Na última assembleia o grupo encerra com todas as cotas em dia contempladas e os fundos fechados. A tela diz o que é simplificação: carta creditada na conta, sem multa na parcela atrasada, adiantamento do banco quando falta fundo.
- **Testes que não podem faltar:** parcela sem sobra de centavo, inclusive de quem entra com o grupo andando; duas pessoas na última cota, em 20 processos, uma leva; repartição da parcela fecha no livro-caixa; mesma semente, mesma ordem; cota em atraso ou já contemplada fora do sorteio; empate de lance; lance vencedor reparte fundo, reserva e taxa iguais aos das parcelas quitadas; fundo insuficiente não contempla; assembleia do mesmo mês em 20 processos contempla uma vez; lance retido e liberado sem diferença de centavo; "realizar assembleia" com o simulador desligado responde 404; grupo levado até o fim em quatro casos: com lance todo mês, sem nenhum lance, com um participante que para de pagar antes de ser contemplado e com um que para depois. Em todos: toda cota em dia contemplada, `consortium_fund` em zero, reserva rateada, restituição e adiantamento iguais ao esperado, e `bank:audit` passando.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO composer corrida:pg && BANCO npm run e2e -- consortium && TELA node tools/midia/prints.mjs consortium`
- **Critérios:** 29 a 33, e a parte de consórcio de 14, 40 e 42.

### T7: testes cruzados e de ponta a ponta

- **Papel, modelo, effort:** tester, sonnet, high. **Depende de:** T4, T5, T6.
- **Arquivos:** `tests/**` menos `tests/e2e/site.spec.ts`; `package.json` (`@axe-core/playwright`, versão exata); `docs/checklist-de-teste.html`; correções em `app/**`, cada uma com o teste que a pegou; `docs/decisoes/T7.md`.
- **Resultado:** uma suíte que tenta quebrar o dinheiro com tudo ligado, e a jornada inteira provada no celular e no computador. O que falhar é corrigido ou escrito como defeito aberto, com o comando que reproduz.
- **Testes que não podem faltar:** corrida mista: 40 processos por 60 segundos sorteando transferência, Pix, devolução, saque, parcela, lance e avanço de dia, com `bank:audit` passando no fim, em SQLite e PostgreSQL; processos mortos com `SIGKILL` no meio e `bank:audit` passando; matriz de isolamento de todos os recursos (404); matriz de todas as ações públicas dos componentes do banco: toda saída com a confirmação vencida não lança nada, toda ação de simulador com o simulador desligado responde 404, toda ação sem conta aberta não lança nada, e ação pública que não está na matriz reprova o teste; toda operação pública recusa chave vazia; jornada completa em 375 e 1440 px: registro, conta, depósito, transferência, Pix nos dois sentidos, devolução, empréstimo com atraso, acordo e quebra, consórcio com lance e assembleia; conferência de acessibilidade em cada tela do banco; nenhuma tela pede nada a outro servidor; checklist feliz, falha e borda em HTML.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO composer corrida:pg && BANCO npm run e2e`
- **Critérios:** reforça 3, 5, 8, 9, 14, 17, 40, 41, 42 e 43.

### T8: repositório, CI e página

- **Papel, modelo, effort:** dev-front, opus, medium. **Depende de:** T4, T5, T6.
- **Arquivos:** `README.md` (substitui o do esqueleto do Laravel: o que é, aviso de estudo, instalar e usar em passos, limites conhecidos, o que foi provado em cada banco) e `README.en.md` curto; `LICENSE` (MIT), `NOTICE` (fontes OFL, ícones Apache-2.0, Flux); `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`; `.github/ISSUE_TEMPLATE/**`, `.github/PULL_REQUEST_TEMPLATE.md`; `.github/workflows/ci.yml` (estilo, análise e testes; corrida em SQLite, PostgreSQL 18 e MySQL 8.4, com `bank:audit`; teste de navegador; sem chave em arquivo) e `pages.yml` (envio do artefato e publicação em jobs separados, com `needs`); `docs/primeiras-tarefas.md`; `docs/roteiro-do-dono.md` (push, Pages, primeira execução do CI, apagar o legado, saldo antigo não importado, licença do Flux, nome, Google com credenciais reais); `tools/conferir-publicacao.sh`; `tools/midia/roteiros/jornada.mjs`; `site/**` (HTML e CSS sem build, tokens e fontes WOFF2 com as licenças, `site/assets/extrato.json` exportado de uma execução real, prints e vídeo); `tests/e2e/site.spec.ts`.
- **Resultado:** quem chega pelo repositório entende, instala e usa. A primeira dobra da página é a folha de extrato funcionando, com lançamentos reais entrando e o saldo correndo; abaixo, prints e vídeo gravados do produto. A página não mostra obra: traz um link curto para os limites conhecidos. Os limites do README dizem o que a v1 não faz: saldo antigo não importado, consórcio sem multa e sem cobrança do inadimplente, sem CSP estrita, e que gravar o vídeo pede `ffmpeg` na máquina. O CI está escrito e conferido no que dá para conferir sem push.
- **Testes que não podem faltar:** `tools/conferir-publicacao.sh` falha com caminho da máquina, e-mail ou nome do dono, segredo e qualquer `APP_KEY` preenchida, e passa no repositório como está; a página abre sem JavaScript com todo o conteúdo; sem rolagem horizontal em 375 px; nenhum pedido para outro servidor; cada arquivo de workflow carrega como YAML válido; os comandos do README rodados numa cópia limpa em pasta temporária, sem internet depois de instaladas as dependências.
- **Prova:** `sh tools/conferir-publicacao.sh && BANCO npm run e2e -- site && TELA node tools/midia/prints.mjs site`, mais os prints da página em 375, 768 e 1440 px olhados um a um.
- **Critérios:** 44, 45 e o lado do README de 1 e 38.

### T9: QA com prints e vídeo reais

- **Papel, modelo, effort:** qa, sonnet, high. **Depende de:** T7, T8.
- **Arquivos:** `docs/validacao.md`; `docs/evidencias/**` (prints de cada tela em 375, 768 e 1440 px e o vídeo); `site/assets/**` regravado se algo mudou; `docs/roteiro-do-dono.md` atualizado. Defeito achado volta para quem escreveu; a QA não corrige código do produto.
- **Resultado:** cada um dos 45 critérios com o comando rodado, a saída e sim ou não, numa instalação limpa feita só pelo README em pasta temporária. Prints de todas as telas e um vídeo da jornada (conta, depósito, Pix, empréstimo com atraso, acordo, consórcio com assembleia) gravados do produto rodando, sem a tela do dono. O que não pôde ser provado aqui (MySQL, CI, Pages, Google com credenciais reais) fica escrito como não testado, com o passo que falta no roteiro do dono. As telas são abertas e olhadas, não aprovadas por leitura de CSS.
- **Prova:** `PESADO composer check && PESADO composer corrida && BANCO composer corrida:pg && BANCO npm run e2e && sh tools/conferir-publicacao.sh && TELA node tools/midia/prints.mjs todos && TELA node tools/midia/video.mjs jornada`, com `docs/validacao.md` preenchido e `python3 ../programa/bin/faxina` sem sobra deste projeto.
- **Critérios:** todos, de 1 a 45.

## Checklist final

- [ ] Os 45 critérios têm comando e saída em `docs/validacao.md`.
- [ ] `composer check`, `composer corrida`, `composer corrida:pg` e `npm run e2e` passam numa cópia limpa.
- [ ] `bank:audit` sai com 0 depois da corrida mista.
- [ ] Nenhuma ação de saída lança com a confirmação vencida, e nenhuma ação de simulador responde com o simulador desligado.
- [ ] Cada tela foi olhada em 375, 768 e 1440 px e as imagens estão em `docs/evidencias/design/`.
- [ ] `site/` abre com a folha funcionando, prints e vídeo reais.
- [ ] `tools/conferir-publicacao.sh` passa.
- [ ] Nenhuma coluna existente foi alterada ou apagada; o legado sem uso está no roteiro do dono.
- [ ] Nenhum processo, servidor ou pasta temporária deste projeto ficou para trás.
- [ ] Nada foi enviado: sem push, PR ou merge.
