import type { Page } from '@playwright/test';
import { Passos } from '../../tools/midia/Passos.mjs';
import { Contraste } from './apoio/contraste';
import { expect, Navegador, test } from './apoio/navegador';

const DEBTOR = 'renegocia@example.com';
const WITH_AGREEMENT = 'acordo@example.com';
const BROKEN = 'quebrado@example.com';

const sidewaysScroll = (page: Page): Promise<number> => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

async function enter(page: Page, email: string): Promise<void> {
    await Navegador.login(page, email);
    await page.waitForURL('**/conta');
}

async function openProposal(page: Page): Promise<void> {
    await page.goto('/dividas');
    await page.getByRole('main').getByRole('link', { name: 'Ver acordo do' }).first().click();
    await expect(page.getByRole('heading', { name: 'Dívida original' })).toBeVisible();
}

async function openAgreement(page: Page, status: string): Promise<void> {
    await page.goto('/dividas');
    await page.getByRole('main').getByRole('link', { name: status }).click();
    await expect(page.getByRole('heading', { name: 'Termos aceitos' })).toBeVisible();
}

test('vê o que deve, compara as propostas, lê os termos e aceita pelo teclado', async ({ page }) => {
    await enter(page, DEBTOR);
    await page.getByRole('link', { name: 'Dívidas' }).click();
    await page.waitForURL('**/dividas');
    await expect(page.getByText('Total em atraso hoje')).toBeVisible();
    await expect(page.getByRole('table')).toHaveCount(3);

    await openProposal(page);
    await page.getByLabel('Entrada').fill('');
    await page.getByLabel('Entrada').pressSequentially('200,00');
    await page.getByLabel('Parcelas').fill('4');
    await page.keyboard.press('Enter');
    const split = page.getByRole('article', { name: 'Acordo parcelado' });
    await expect(split.getByText('4ª e última')).toBeVisible();
    await expect(split.getByText('R$ 200,00')).toBeVisible();

    await page.getByRole('button', { name: 'Ver termos do parcelado' }).click();
    await page.waitForURL('**/dividas/acordos/*');
    await expect(page.getByText('Este acordo não substitui o contrato original')).toBeVisible();
    await expect(page.getByText('Sai do seu saldo agora')).toContainText('R$ 200,00');
    await expect(page.getByRole('row')).toHaveCount(5);

    const address = page.url();
    await page.getByRole('button', { name: 'Aceitar acordo' }).focus();
    await page.keyboard.press('Enter');
    const done = page.getByText('Acordo aceito. R$ 200,00 saíram do seu saldo.');
    await expect(done).toBeVisible();
    await expect(page.locator('[data-step-title]')).toBeFocused();
    await expect(page.getByRole('button', { name: 'Aceitar acordo' })).toHaveCount(0);
    await page.goto(address);
    await expect(page.getByRole('heading', { name: 'Termos aceitos' })).toBeVisible();

    await page.goto('/extrato');
    await page.getByRole('link', { name: /Entrada do acordo ACO-/ }).click();
    await expect(page.getByText('R$ 200,00').first()).toBeVisible();
    await page.goto('/dividas');
    await expect(page.getByRole('table')).toHaveCount(2);
});

test('o botão avisa que está calculando, e a entrada errada recebe o foco', async ({ page }) => {
    await enter(page, DEBTOR);
    await openProposal(page);
    await page.route('**/livewire*/update', async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 600));
        await route.continue();
    });
    await page.getByLabel('Entrada').fill('1,00');
    await page.getByRole('button', { name: 'Calcular' }).click();
    await expect(page.getByText('Calculando...')).toBeVisible();
    await expect(page.getByText('A entrada vai de')).toBeVisible();
    await expect(page.getByLabel('Entrada')).toBeFocused();
});

test('parcela vencida do acordo diz até quando dá para pagar, e sem saldo explica', async ({ page }) => {
    await enter(page, WITH_AGREEMENT);
    await openAgreement(page, 'Parcela vencida');
    await expect(page.getByText('Sem acréscimo até')).toBeVisible();
    await page.getByRole('button', { name: 'Pagar parcela 2' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'Saldo insuficiente' })).toBeVisible();
});

test('o roteiro de prints espera o Livewire antes de clicar, mesmo com o script atrasado', async ({ page }) => {
    await enter(page, WITH_AGREEMENT);
    await page.route(/\/livewire[^?]*\.js/, async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 1500));
        await route.continue();
    });
    await Passos.run(page, [
        ['ir', '/dividas'],
        ['link', 'Ver acordo do'],
        ['clicar', 'Ver termos à vista'],
        ['esperar', 'O que você está aceitando'],
        ['clicar', 'Aceitar acordo'],
        ['esperar', 'Saldo insuficiente'],
    ]);
});

test('o acordo quebrado mostra data, motivo e o que já foi pago em cada parcela', async ({ page }) => {
    await enter(page, BROKEN);
    await openAgreement(page, 'Quebrado');
    await expect(page.getByText(/Quebrado em .*A parcela 2, de .* não foi paga até/)).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Para onde foi o que você pagou' })).toBeVisible();
    await page.getByRole('link', { name: /Abrir o contrato/ }).click();
    await expect(page.getByRole('article').filter({ hasText: 'Parcela 1,' }).getByText('Já pago')).toBeVisible();
});

test('a dívida e o acordo de outra pessoa respondem 404', async ({ page, problems }) => {
    await enter(page, DEBTOR);

    for (const address of ['/dividas/acordos/1', '/dividas/1/proposta']) {
        expect((await page.goto(address))?.status(), address).toBe(404);
    }

    problems.length = 0;
});

for (const [email, visits] of [
    [DEBTOR, [
        (page: Page) => page.goto('/dividas'),
        openProposal,
        async (page: Page) => {
            await openProposal(page);
            await page.getByRole('button', { name: 'Ver termos do parcelado' }).click();
            await page.waitForURL('**/dividas/acordos/*');
            await expect(page.getByRole('button', { name: 'Aceitar acordo' })).toBeVisible();
        },
    ]],
    [WITH_AGREEMENT, [(page: Page) => openAgreement(page, 'Parcela vencida'), (page: Page) => openAgreement(page, 'Cumprido')]],
    [BROKEN, [(page: Page) => page.goto('/dividas'), (page: Page) => openAgreement(page, 'Quebrado')]],
] as const) {
    test(`dívidas de ${email} cabem em 375, 768 e 1440 px, com contraste AA`, async ({ page }) => {
        await enter(page, email);

        for (const width of [375, 768, 1440]) {
            await page.setViewportSize({ width, height: 812 });

            for (const visit of visits) {
                await visit(page);
                expect(await sidewaysScroll(page), `${page.url()} em ${width} px`).toBe(0);
                expect(await Contraste.failures(page), `${page.url()} em ${width} px`).toEqual([]);
            }
        }
    });
}
