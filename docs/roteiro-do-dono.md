# Roteiro do dono

O que só você pode fazer, na ordem. Nada daqui foi executado.

## 1. Antes do push

1. Rode `sh tools/conferir-publicacao.sh --dono`. Ele confere os arquivos e os commits que ainda não estão na `main`. O `--dono` inclui o seu nome e o e-mail de autor dos commits, que o CI não confere.
2. Veja se incomoda o e-mail nos commits que já estão na `main`: `git log main --format='%ae' | sort | uniq -c`. Há um endereço pessoal em commits antigos. Tirar exige reescrever o histórico, e isso não foi feito.
3. A `APP_KEY` que estava no `.env.example` continua no histórico. Rode `php artisan key:generate` em qualquer ambiente que a tenha usado.

## 2. Push e pull request

```bash
git push -u origin feat/core-banking
gh pr create --base main --head feat/core-banking
```

## 3. Primeira execução do CI

São três jobs: `sqlite`, `postgresql` e `mysql`. O de MySQL é a primeira vez que o sistema roda nesse banco: se algo falhar, o mais provável é ser ali. Enquanto ele não passar, o README diz que o MySQL não foi testado. Quando passar, corrija a tabela "Onde foi testado".

## 4. Página

1. Em Settings, Pages, escolha **GitHub Actions** em Source.
2. Junte o PR na `main`. O workflow "Página" publica a pasta `site/`.
3. Abra `https://edsuuu.github.io/banking/` e confira o extrato, o vídeo e os links. Os links para o README e a licença só funcionam depois do merge.

## 5. Segurança do repositório

Em Settings, Code security, ligue **Private vulnerability reporting**. Sem isso o link do `SECURITY.md` não abre.

## 6. Decisões que esperam você

1. **Nome.** A tela diz FinPay e o repositório é `banking`.
2. **Carteira antiga.** O saldo de `wallet_transactions` não é importado. Se algum ambiente tem saldo real, avise antes de atualizar.
3. **Apagar o legado.** A lista está em `docs/decisoes.md`, em "Colunas e tabelas existentes". Só apague com uma cópia do banco guardada.
4. **Google.** Preencha `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` e `GOOGLE_REDIRECT_URI` e teste entrar, criar conta e confirmar identidade. Só foi testado com respostas falsas.
5. **E-mail no cadastro.** Hoje ninguém confirma o e-mail por mensagem. Veja a pendência 9 de `docs/decisoes.md`.

## 7. Se for pôr no ar para outras pessoas

- `APP_ENV=production`, `APP_DEBUG=false` e `BANKING_SIMULATOR=false`.
- `php artisan schedule:work` ou o cron do Laravel, para a rotina do dia rodar de hora em hora.
- HTTPS na frente.

Com o simulador desligado, ninguém consegue depositar: não há ligação com o mundo de fora.
