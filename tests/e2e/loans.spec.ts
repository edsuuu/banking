import type { Page } from '@playwright/test';
import { Contraste } from './apoio/contraste';
import { expect, Navegador, test } from './apoio/navegador';

const NEW_BORROWER = 'contrata@example.com';
const LATE = 'atraso@example.com';
const CONTRACT = '/emprestimos/contratar?sistema=price&valor=1000000&parcelas=12';

const sidewaysScroll = (page: Page): Promise<number> => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

async function enter(page: Page, email: string): Promise<void> {
    await Navegador.login(page, email);
    await page.waitForURL('**/conta');
}

async function openLoan(page: Page, status: string): Promise<void> {
    await page.goto('/emprestimos');
    await page.getByRole('main').getByRole('link', { name: status }).click();
    await expect(page.getByRole('heading', { name: 'Condições contratadas' })).toBeVisible();
}

test('simula Price e SAC lado a lado, contrata e vê o dinheiro no extrato', async ({ page }) => {
    await enter(page, NEW_BORROWER);
    await page.getByRole('link', { name: 'Empréstimos' }).click();
    await page.waitForURL('**/emprestimos');
    await page.getByLabel('Quanto você precisa').pressSequentially('10000,00');
    await expect(page.getByLabel('Quanto você precisa')).toHaveValue('10.000,00');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');

    const price = page.getByRole('article', { name: 'Tabela Price' });
    await expect(price.getByText('R$ 998,63')).toBeVisible();
    await expect(price.getByText('R$ 11.983,61')).toBeVisible();
    await expect(page.getByRole('article', { name: 'SAC' }).getByText('R$ 11.885,00')).toBeVisible();
    await expect(page.getByRole('row')).toHaveCount(13);
    await page.getByLabel('SAC', { exact: true }).check({ force: true });
    await expect(page.getByRole('row').nth(1)).toContainText('1.123,33');

    await price.getByRole('link', { name: 'Ver contrato pela Tabela Price' }).click();
    await Navegador.confirmIdentity(page);
    await page.waitForURL('**/emprestimos/contratar?**');
    await expect(page.getByText('Pela lei você pode quitar antes')).toBeVisible();
    await page.getByRole('button', { name: 'Contratar empréstimo' }).click();
    await expect(page.getByText('já estão no seu saldo')).toBeVisible();
    await expect(page.getByRole('row')).toHaveCount(13);
    await expect(page.getByRole('button', { name: /Pagar parcela/ })).toHaveCount(0);

    await page.goto('/extrato');
    await page.getByRole('link', { name: 'Empréstimo contratado, já sem o IOF' }).click();
    await expect(page.getByText('IOF do empréstimo').or(page.getByText('IOF a recolher')).first()).toBeVisible();
});

test('o botão avisa que está calculando, e o valor errado recebe o foco', async ({ page }) => {
    await enter(page, NEW_BORROWER);
    await page.goto('/emprestimos');
    await page.route('**/livewire*/update', async (route) => {
        await new Promise((resolve) => setTimeout(resolve, 600));
        await route.continue();
    });
    await page.getByLabel('Quanto você precisa').fill('100,00');
    await page.getByRole('button', { name: 'Simular' }).click();
    await expect(page.getByText('Calculando...')).toBeVisible();
    await expect(page.getByText('O empréstimo vai de R$ 500,00')).toBeVisible();
    await expect(page.getByLabel('Quanto você precisa')).toBeFocused();
});

test('parcela atrasada mostra multa e mora, e pagar sem saldo explica', async ({ page }) => {
    await enter(page, LATE);
    await openLoan(page, 'Em atraso');

    const second = page.getByRole('article').filter({ hasText: 'Parcela 2' });
    await expect(second.getByText('R$ 5,99')).toBeVisible();
    await second.getByRole('button', { name: 'Pagar parcela 2' }).click();
    await expect(page.getByRole('alert')).toContainText('Saldo insuficiente');
    await expect(page.getByRole('button', { name: 'Pagar parcela 2' })).toBeVisible();
});

test('o contrato de outra pessoa responde 404', async ({ page, problems }) => {
    await enter(page, LATE);
    const response = await page.goto('/emprestimos/1');
    expect(response?.status()).toBe(404);
    problems.length = 0;
});

test('empréstimo cabe em 375, 768 e 1440 px, com contraste AA', async ({ page }) => {
    await enter(page, LATE);
    await page.goto(CONTRACT);
    await Navegador.confirmIdentity(page);

    for (const width of [375, 768, 1440]) {
        await page.setViewportSize({ width, height: 812 });

        for (const visit of [
            async () => {
                await page.goto('/emprestimos');
                await page.getByLabel('Quanto você precisa').fill('20.000,00');
                await page.getByLabel('Parcelas').fill('24');
                await page.getByRole('button', { name: 'Simular' }).click();
                await expect(page.getByRole('row')).toHaveCount(25);
            },
            async () => {
                await page.goto(CONTRACT);
                await expect(page.getByRole('button', { name: 'Contratar empréstimo' })).toBeVisible();
            },
            () => openLoan(page, 'Em atraso'),
        ]) {
            await visit();
            expect(await sidewaysScroll(page), `${page.url()} em ${width} px`).toBe(0);
            expect(await Contraste.failures(page), `${page.url()} em ${width} px`).toEqual([]);
        }
    }
});
