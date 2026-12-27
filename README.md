# banking

Um banco para estudar por dentro. Tem conta, extrato, transferência, saque, Pix, empréstimo, acordo de dívida, cartão de crédito e consórcio, em Laravel e Livewire. Do outro lado do balcão há o operador, com bloqueio de conta, antifraude, contestações e trilha de auditoria. Na tela ele se chama FinPay.

Todo dinheiro passa por um livro-caixa de partida dobrada: cada operação soma zero, saldo de cliente nunca fica negativo e um lançamento gravado nunca muda.

> **Sistema de estudo.** Não liga ao Pix real, ao Banco Central nem a banco nenhum. Pessoas, documentos e valores são inventados. Não use com dinheiro de verdade.

[English](README.en.md)

![Tela do extrato, com débito, crédito e saldo em colunas](docs/evidencias/design/base/extrato-1440.png)

O vídeo da jornada, da abertura da conta à assembleia do consórcio, está em [`site/assets/jornada.mp4`](site/assets/jornada.mp4).

## Instalar

Precisa de:

- PHP 8.4 com `bcmath`, `pdo_sqlite`, `curl`, `dom`, `mbstring`, `intl` e `zip`
- Composer 2
- Node 24

```bash
git clone https://github.com/edsuuu/banking.git
cd banking
composer setup
```

O `composer setup` instala as dependências, cria o `.env` com uma chave nova, monta o banco SQLite em `database/database.sqlite` e gera o CSS. Depois disso não precisa mais de internet.

## Usar

```bash
php artisan db:seed   # opcional: pessoas e grupos de consórcio de exemplo
php artisan serve
```

1. Abra `http://127.0.0.1:4500` e crie um cadastro. Um CPF de exemplo que passa na conferência é `529.982.247-25`.
2. Abra a conta e faça um depósito pelo simulador, na própria tela da conta.
3. Mande um Pix para `rafael@vizinho.example.com`, que é o banco de fora, também simulado. Antes de tirar dinheiro ele pede sua senha de novo.
4. Contrate um empréstimo, gaste o dinheiro e avance os dias no simulador para ver a parcela atrasar.
5. Peça um cartão, passe uma compra em três vezes pelo simulador e estorne uma parte para ver o que muda nas faturas.
6. Conteste essa compra, ou um Pix pelo comprovante. Entre como operador para decidir, e veja o resultado em Reembolsos.

Com o `db:seed` você também entra como `joao@example.com`, `ana@example.com` ou `bruno@example.com`, com a senha `password`. Para ver o lado do banco, em `/operador`, entre como `operadora@example.com`.

| Comando | O que faz |
|---|---|
| `php artisan bank:audit` | Confere o livro-caixa inteiro (soma zero, saldo igual ao extrato, ninguém negativo) e a trilha de auditoria |
| `php artisan bank:run-day` | Fecha os dias pendentes: cobra parcela, quebra acordo vencido, faz assembleia. Repetir não repete efeito |
| `php artisan bank:operator pessoa@example.com` | Dá o papel de operador a quem já tem cadastro. Com `--revoke`, tira |
| `composer check` | Estilo, análise estática e testes |
| `composer corrida` | Processos de verdade disputando o mesmo saldo, em SQLite |
| `composer corrida:pg` | O mesmo em PostgreSQL 18, que o comando baixa para `tools/pg`, sobe e desliga |
| `npm run e2e` | Teste de navegador, com o Chrome instalado |

O operador vê filas, valores retidos, recusas, erros do dia e a última conferência dos livros na tela Saúde.

`GET /saude`, para um monitor, responde 200 com `{"status":"ok"}` quando o banco de dados responde, o livro-caixa soma zero e a rotina do dia não está dois dias atrasada. Senão, 503. Os logs ficam em `storage/logs`, em JSON, e cada linha leva o `request_id` do pedido, o mesmo do cabeçalho `X-Request-Id`.

O simulador é ligado por `BANKING_SIMULATOR` no `.env`. Ele cria dinheiro de mentira: desligue em qualquer lugar que outras pessoas acessem.

## Onde foi testado

| Banco | O que rodou | Onde |
|---|---|---|
| SQLite 3 | Unidade, funcionalidade, corrida e navegador | macOS e Linux |
| PostgreSQL 18 | Funcionalidade e corrida | macOS e Linux |
| MySQL 8.4 | Funcionalidade e corrida | Linux |

O Linux é o do CI. O que cada critério provou, e o que ficou sem teste, está em [`docs/validacao.md`](docs/validacao.md).

Com MySQL e log binário ligado, criar os gatilhos do livro-caixa pede um usuário com `SUPER` ou `log_bin_trust_function_creators=1`.

## Limites conhecidos

**Geral**

- Nada sai para fora: sem SPI, DICT, TED, boleto ou bandeira de cartão. A exceção é a busca de CEP, que pergunta à BrasilAPI e à ViaCEP e pode falhar sem travar o cadastro.
- Quem tinha saldo na carteira antiga (`wallet_transactions`) começa do zero. O saldo não é importado.
- Uma conta por titular. Não há conta conjunta nem encerramento.
- O operador bloqueia conta, decide análises e contestações e lê a trilha e a tela Saúde. O resto do papel do banco é do simulador e da rotina do dia.
- O antifraude soma pontos de sete regras fixas. Não vê aparelho, lugar nem rede.
- A trilha acusa alteração, mas quem manda no servidor pode refazer a corrente inteira. Guarde fora dele o último hash que o `bank:audit` imprime.
- Não há CSP estrita: as telas usam expressões Alpine na marcação.
- O login pelo Google não foi testado com credenciais reais.
- Só tema claro.

**Pix**

- Só QR estático. Sem QR dinâmico, agendamento, Pix automático, saque ou troco.
- Só dá para contestar por golpe um Pix entre contas daqui, e o bloqueio não segue o dinheiro para a conta seguinte.
- E-mail e celular viram chave sem provar a posse por código. Não há portabilidade nem reivindicação de chave.

**Empréstimo e acordo**

- Sem quitação nem amortização antecipada, garantia ou análise de crédito. O limite pré-aprovado é fixo.
- Só pessoa física contrata.
- Num acordo, um banco de verdade cobraria IOF complementar. Aqui a tela avisa e não cobra.
- Parcela de acordo em atraso não ganha multa: dentro da tolerância é paga pelo valor, e depois dela o acordo quebra.

**Cartão**

- Crédito simulado, um por conta, só com os 4 dígitos finais. O simulador faz o papel da loja.
- Só se paga o total da fatura fechada. Sem juros, multa ou rotativo: fatura vencida só para as compras novas.
- A loja não responde à contestação: o operador decide com o que a pessoa contou.

**Consórcio**

- Parcela atrasada não ganha multa nem juros, e a cota contemplada que para de pagar não é cobrada.
- Lance só em parcelas inteiras: sem lance embutido, fixo ou de valor livre.
- O crédito não é reajustado, e a carta cai na conta em vez de pagar um bem.
- Quem é excluído só recebe no encerramento. Não há transferência nem cancelamento de cota.

**Ferramentas**

- Gravar os vídeos de `tools/midia` pede `ffmpeg`. Para usar o sistema, não.
- Não foi testado em Windows.

As taxas e regras usadas, com a fonte e a data de cada uma, aparecem na tela Parâmetros.

## Por dentro

- [`docs/arquitetura.md`](docs/arquitetura.md): o livro-caixa, os fluxos e as decisões
- [`docs/decisoes.md`](docs/decisoes.md): o que mudou no caminho e por quê
- [`docs/primeiras-tarefas.md`](docs/primeiras-tarefas.md): por onde começar a contribuir
- [`CONTRIBUTING.md`](CONTRIBUTING.md) e [`SECURITY.md`](SECURITY.md)

## Licença

[MIT](LICENSE). Fontes e ícones de terceiros estão em [`NOTICE`](NOTICE).
