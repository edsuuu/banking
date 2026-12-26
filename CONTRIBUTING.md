# Como contribuir

Obrigado por ajudar. Para mudança grande (tela nova, regra nova, coluna no banco), abra uma issue antes, para combinar o caminho. Para começar pequeno, veja [`docs/primeiras-tarefas.md`](docs/primeiras-tarefas.md).

## Preparar

Siga o "Instalar" do [README](README.md) e rode `php artisan db:seed` para ter gente na tela. Com `npm run dev` o CSS atualiza enquanto você edita.

## Regras do código

- Código em inglês; rota, tela, mensagem e comentário em português.
- `declare(strict_types=1)`, classes `final`, retorno antecipado, nomes sem abreviação.
- Dinheiro é `int` em centavos e taxa é `int` em partes por milhão. Nada de `float`.
- Dinheiro só se move por um lançamento no livro-caixa. Ninguém escreve saldo na mão.
- Lançamento gravado não muda. Para desfazer, crie um estorno que aponta para o original.
- Toda operação que move dinheiro leva chave de idempotência e um teste em `tests/Corrida`.
- Regra que vem de lei ou do Banco Central entra na tela Parâmetros com fonte e data.
- Teclado, foco visível, contraste AA e movimento reduzido são obrigatórios.
- A menor mudança que resolve. Dependência nova precisa de motivo.

## Antes do pull request

```bash
composer check
composer corrida
npm run build && npm run e2e
sh tools/conferir-publicacao.sh
```

O `conferir-publicacao.sh` procura segredo, caminho da máquina e e-mail de verdade nos arquivos, nas linhas acrescentadas e no texto das mensagens de commit. O seu nome e e-mail de autor no Git não reprovam, mas ficam públicos: se não quiser isso, use o endereço `noreply` da sua conta no GitHub.

`vendor/bin/pint` corrige o formato. Se mexeu em trava, migration ou consulta, rode também `composer corrida:pg`. Mudança de comportamento leva teste. Mudança de tela leva print em 375, 768 e 1440 px, só com pessoas inventadas.

Commits curtos, um assunto cada: `tipo: descrição` (`feat`, `fix`, `docs`, `test`, `style`).

Ao contribuir você concorda em publicar sua parte sob a [licença MIT](LICENSE) e em seguir o [código de conduta](CODE_OF_CONDUCT.md).
