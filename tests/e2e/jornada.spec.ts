import type { Page } from '@playwright/test';
import { Passos } from '../../tools/midia/Passos.mjs';
import { Jornada } from './apoio/jornada';
import { expect, Navegador, test } from './apoio/navegador';

const OUTSIDE_KEY = 'rafael@vizinho.example.com';

test.use({ contextOptions: { reducedMotion: 'reduce' } });

async function advance(page: Page, days: string): Promise<void> {
    await Jornada.run(page, ['ir', '/conta'], ['preencher', 'Avançar dias, de 1 a 60', days], ['clicar', 'Avançar']);
    await expect(page.getByText(/Hoje, no banco, é/)).toBeVisible({ timeout: 120_000 });
}

/** Pede o saque de tudo o que há: sem saldo, o que vence depois fica em atraso. O saque não segue o limite noturno, e o teste passa a qualquer hora. */
async function emptyAccount(page: Page): Promise<void> {
    await page.goto('/withdrawals');
    await page.getByRole('button', { name: 'Novo Saque' }).first().click();
    const modal = page.getByRole('dialog');
    await modal.getByRole('button', { name: 'Sacar tudo' }).click();
    await expect(modal.getByLabel('Valor do Saque')).not.toHaveValue('');
    await modal.getByRole('button', { name: 'Solicitar Saque' }).click();
    await expect(modal).toHaveCount(0);
    await expect(page.getByTestId('available')).toHaveText('R$ 0,00');
}

for (const person of [
    { width: 375, name: 'Joana Jornada', email: 'jornada375@example.com', document: '31415926590', phone: '11977770375' },
    { width: 768, name: 'Janete Jornada', email: 'jornada768@example.com', document: '16180339805', phone: '11977770768' },
    { width: 1440, name: 'Jonas Jornada', email: 'jornada1440@example.com', document: '27182818205', phone: '11977771440' },
]) {
    test(`a jornada inteira em ${person.width} px`, async ({ page }) => {
        test.setTimeout(240_000);
        await Jornada.start(page, person, '80.000,00');
        await Jornada.photo(page, '01-conta');
        await page.goto('/pix');
        await Navegador.confirmIdentity(page);
        await page.waitForURL('**/pix');

        // Pix nos dois sentidos e devolução.
        await Jornada.run(page, ['ir', '/pix/chaves'], ['escolher', 'Chave aleatória'], ['clicar', 'Cadastrar chave']);
        await expect(page.getByText(/Chave [0-9a-f-]{36} cadastrada\./)).toBeVisible();
        await Jornada.run(
            page,
            ['ir', '/pix'],
            ['preencher', 'Chave Pix ou código copia e cola', OUTSIDE_KEY],
            ['clicar', 'Continuar'],
            ['esperar', 'Quem recebe'],
            ['preencher', 'Valor em reais', '150,00'],
            ['clicar', 'Continuar'],
            ['esperar', 'Confira antes de enviar'],
            ['clicar', 'Enviar Pix'],
            ['esperar', 'Pix enviado'],
        );
        await Jornada.photo(page, '02-pix-enviado');
        await Jornada.run(page, ['ir', '/pix/receber'], ['preencher', 'Valor do Pix, em reais', '90,00'], ['clicar', 'Receber de outro banco'], ['esperar', 'Ver comprovante']);
        await Jornada.run(page, ['ir', '/pix'], ['link', 'Devolver'], ['preencher', 'Valor a devolver, em reais', '40,00'], ['clicar', 'Devolver'], ['esperar', 'Devolução feita']);
        await Jornada.photo(page, '03-pix-devolvido');

        // Saque: a pessoa pede, e o simulador, no papel do banco, recusa um e liquida o outro.
        await page.goto('/withdrawals');
        await Navegador.addBankAccount(page, person.name);
        const before = await page.getByTestId('available').innerText();

        for (const [outcome, status] of [['Recusar', 'Recusado pelo banco de destino'], ['Liquidar', 'Concluído']]) {
            await page.getByRole('button', { name: 'Novo Saque' }).first().click();
            const modal = page.getByRole('dialog');
            await modal.getByLabel('Valor do Saque').pressSequentially('100,00');
            await modal.getByRole('button', { name: 'Solicitar Saque' }).click();
            await expect(modal).toHaveCount(0);
            await expect(page.getByTestId('available')).not.toHaveText(before);
            await Jornada.photo(page, `04-saque-antes-de-${outcome.toLowerCase()}`);
            await Jornada.run(page, ['clicar', outcome], ['esperar', status]);
        }

        await Jornada.photo(page, '05-saques-decididos');

        // Consórcio com lance e assembleia. Vem antes de avançar os dias, com o grupo aberto.
        await page.goto('/consorcio');
        await Jornada.run(page, ['link', 'Ver grupo Casa e Reforma'], ['esperar', 'Como a assembleia decide']);
        const group = page.url();

        // No dia do vencimento ninguém entra no grupo: passa um dia.
        if (!(await page.getByRole('button', { name: 'Entrar no grupo' }).isVisible())) {
            await advance(page, '1');
            await page.goto(group);
        }

        await Jornada.run(page, ['clicar', 'Entrar no grupo'], ['esperar', 'Todas as parcelas']);
        await Passos.whenReady(page.getByRole('button', { name: /^Pagar parcela/ }).first(), (button) => button.click());
        await Jornada.run(page, ['esperar', 'paga.'], ['preencher', 'Quantas parcelas', '1'], ['clicar', 'Dar lance'], ['esperar', 'Lance retido.']);
        await Jornada.photo(page, '06-consorcio-lance');
        await Jornada.run(page, ['ir', group], ['clicar', 'Realizar assembleia']);
        await page.waitForURL('**/assembleias/*', { timeout: 120_000 });
        await expect(page.getByText('Ordem do sorteio')).toBeVisible();
        await Jornada.photo(page, '07-consorcio-assembleia');

        // Empréstimo com atraso: contrata, fica sem saldo, a parcela vence e é paga com encargos.
        await Jornada.run(page, ['ir', '/emprestimos'], ['preencher', 'Quanto você precisa', '3.000,00'], ['clicar', 'Simular'], ['esperar', 'Parcela a parcela']);
        await Jornada.run(page, ['link', 'Ver contrato pela Tabela Price'], ['clicar', 'Contratar empréstimo'], ['esperar', 'já estão no seu saldo']);
        const loan = new URL(page.url()).pathname;
        await Jornada.photo(page, '08-emprestimo-contratado');
        await emptyAccount(page);
        await advance(page, '40');
        await page.goto(loan);
        await expect(page.getByRole('button', { name: 'Pagar parcela 1' })).toBeVisible();
        await Jornada.photo(page, '09-emprestimo-atrasado');
        await Jornada.deposit(page, '2.000,00');
        await Jornada.run(page, ['ir', loan], ['clicar', 'Pagar parcela 1'], ['esperar', 'Parcela 1 paga.'], ['esperar', 'de encargos']);

        // Acordo sobre o atraso seguinte, e a quebra dele por falta de pagamento.
        await emptyAccount(page);
        await advance(page, '31');
        await Jornada.run(page, ['ir', '/dividas'], ['esperar', 'Total em atraso hoje'], ['link', 'Ver acordo do'], ['clicar', 'Ver termos do parcelado'], ['esperar', 'O que você está aceitando']);
        const agreement = new URL(page.url()).pathname;
        await Jornada.deposit(page, '3.000,00');
        await Jornada.run(page, ['ir', agreement], ['clicar', 'Aceitar acordo'], ['esperar', 'Acordo aceito.']);
        await Jornada.photo(page, '10-acordo-aceito');
        await emptyAccount(page);
        await advance(page, '60');
        await page.goto(agreement);
        await expect(page.getByText(/Quebrado em .* não foi paga até/)).toBeVisible();
        await Jornada.photo(page, '11-acordo-quebrado');

        await Jornada.run(page, ['ir', '/extrato']);
        await expect(page.getByRole('heading', { name: 'Extrato', level: 1 })).toBeVisible();
        await Jornada.photo(page, '12-extrato');

        expect(Jornada.auditBank()).toMatch(/[1-9]\d* lançamentos conferidos\. O livro-caixa fecha\./);
    });
}
