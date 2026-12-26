# Segurança

Este é um sistema de estudo e não guarda dinheiro de verdade. Mesmo assim, uma falha que deixe alguém gastar o que não tem ou entrar na conta de outra pessoa é o tipo de erro que mais interessa aqui.

## Avisar uma falha

Não abra issue pública. Use [Report a vulnerability](https://github.com/edsuuu/banking/security/advisories/new), na aba Security do repositório. Diga o que acontece, como repetir e o que alguém conseguiria fazer. Não inclua dados de pessoas reais.

A resposta vem por ali. O projeto é mantido em tempo livre e não promete prazo.

## Versões

Só a versão mais nova da branch `main` recebe correção.

## O que já se sabe

- O `.env.example` liga o simulador, que cria dinheiro de mentira, e o `APP_DEBUG`. Desligue os dois em qualquer lugar que outras pessoas acessem.
- Commits antigos trazem uma `APP_KEY` preenchida no `.env.example`. Ela é pública: gere outra com `php artisan key:generate`.
- Não há CSP estrita, porque as telas usam expressões Alpine na marcação.
- E-mail e celular viram chave Pix sem confirmação por código.
- O cadastro não confirma o e-mail por mensagem.
