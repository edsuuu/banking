# Primeiras tarefas

Tarefas pequenas e independentes, boas para conhecer o projeto. Abra uma issue dizendo qual vai pegar.

| # | Tarefa | Por onde começar | Pronto quando |
|---|---|---|---|
| 1 | Instalar em Linux e em Windows seguindo o README e anotar o que faltou | `README.md` | passos corrigidos e versão do sistema registrada |
| 2 | Conferir as telas no Firefox e no Safari e corrigir o que quebrar | `playwright.config.ts`, `resources/css/app.css` | prints em 375 e 1440 px nos dois, sem rolagem horizontal |
| 3 | Passar um leitor de tela pelo envio de Pix e corrigir o que ele não disser | `resources/views/livewire/pix/` | roteiro do que foi ouvido no PR |
| 4 | Imprimir o extrato e o comprovante em papel e ajustar quebra de página e margens | `resources/css/app.css` | PDF de um extrato de duas páginas sem linha cortada |
| 5 | Baixar o extrato em OFX, além de CSV | `app/Livewire/` e o serviço que hoje monta o CSV | o arquivo abre num programa de finanças e o saldo bate |
| 6 | Quitar o empréstimo antes do prazo, com o abatimento proporcional dos juros | `app/Services/Loans/` | teste com valor conferido à mão, teste de corrida e fonte da regra em Parâmetros |
| 7 | Multa e juros na parcela atrasada do consórcio | `app/Services/Consortium/` | o dinheiro da multa vai para o lugar que a resolução manda e o `bank:audit` passa |
| 8 | Rodar a corrida em MariaDB e dizer o que falha | `database/migrations/`, `composer.json` | lista de falhas na issue, ou CI extra passando |
