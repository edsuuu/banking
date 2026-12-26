import type { Page } from '@playwright/test';
import { Contraste } from './apoio/contraste';
import { expect, Navegador, test } from './apoio/navegador';

const NEWCOMER = 'semcota@example.com';
const WAITING = 'consorcio@example.com';
const LATE = 'cotaatrasada@example.com';
const WINNER = 'contemplada@example.com';
const CLOSED = 'encerrada@example.com';

const sidewaysScroll = (page: Page): Promise<number> => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

async function enter(page: Page, email: string): Promise<void> {
    await Navegador.login(page, email);
    await page.waitForURL('**/conta');
}

async function openQuota(page: Page, group: string): Promise<void> {
    await page.goto('/consorcio');
    await page.getByRole('main').getByRole('link', { name: new RegExp(`Cota \\d+, ${group}`) }).click();
    await expect(page.getByRole('heading', { name: 'Todas as parcelas' })).toBeVisible();
}

async function openGroup(page: Page, group: string): Promise<void> {
    await page.goto('/consorcio');
    await page.getByRole('link', { name: `Ver grupo ${group}`, exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Como a assembleia decide' })).toBeVisible();
}

test('entra no grupo, paga a parcela, dá lance e cancela, só pelo teclado', async ({ page }) => {
    await enter(page, NEWCOMER);
    await page.getByRole('link', { name: 'Consórcio' }).click();
    await page.getByRole('link', { name: 'Ver grupo Carro Novo' }).click();
    await expect(page.getByText('R$ 1.180,00').first()).toBeVisible();
    await page.getByRole('button', { name: 'Entrar no grupo' }).press('Enter');
    await expect(page.getByText('A cota 1 é sua.')).toBeVisible();

    await page.getByRole('button', { name: 'Pagar parcela 1' }).press('Enter');
    await expect(page.locator('[data-step-title]')).toContainText('Parcela 1 paga.');
    await expect(page.locator('[data-step-title]')).toBeFocused();
    await expect(page.getByText('1 de 36')).toBeVisible();
    await expect(page.getByRole('button', { name: /Pagar parcela/ })).toHaveCount(0);

    await page.getByLabel('Quantas parcelas').fill('3');
    await expect(page.getByText('R$ 3.540,00')).toBeVisible();
    await expect(page.getByText('Paga da 34ª à 36ª parcela')).toBeVisible();
    await page.getByLabel('Quantas parcelas').press('Enter');
    await expect(page.getByText('Lance retido.')).toBeVisible();
    await page.getByRole('button', { name: 'Cancelar lance' }).press('Enter');
    await expect(page.getByText('O valor voltou para o seu saldo.')).toBeVisible();

    await page.goto('/extrato');
    await expect(page.getByText('Parcela 1 da cota 1, Carro Novo')).toBeVisible();
});

test('o simulador faz a assembleia, e a ordem sorteada se refaz com a semente', async ({ page }) => {
    await enter(page, WINNER);
    await openGroup(page, 'Grupo dos Moradores da Rua das Laranjeiras para Reforma');
    await page.getByRole('button', { name: 'Realizar assembleia' }).click();
    await page.waitForURL('**/assembleias/3', { timeout: 60_000 });
    await expect(page.getByRole('heading', { name: 'Assembleia 3' })).toBeVisible();

    const order = await page.locator('section[aria-labelledby="order-title"] ol > li').evaluateAll((items) => items.map((item) => Number.parseInt(item.textContent ?? '', 10)));
    const seed = await page.getByText(/^[0-9a-f]{32}$/).innerText();
    const again = await page.evaluate(
        async ({ order, seed }) => {
            const hashes = await Promise.all(
                order.map(async (quota) => {
                    const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(`${seed}:${quota}`));

                    return { quota, hash: [...new Uint8Array(digest)].map((byte) => byte.toString(16).padStart(2, '0')).join('') };
                }),
            );

            return hashes.sort((one, other) => (one.hash < other.hash ? -1 : 1)).map(({ quota }) => quota);
        },
        { order, seed },
    );

    expect(order.length).toBeGreaterThan(0);
    expect(again).toEqual(order);
});

test('lance fora do limite devolve o foco ao campo com o motivo', async ({ page }) => {
    await enter(page, WAITING);
    await openQuota(page, 'Moto');
    await page.getByLabel('Quantas parcelas').evaluate((field) => field.closest('form')?.setAttribute('novalidate', ''));
    await page.getByLabel('Quantas parcelas').fill('99');
    await page.getByRole('button', { name: 'Dar lance' }).click();
    await expect(page.getByText(/Informe um número de 1 a \d+\./)).toBeVisible();
    await expect(page.getByLabel('Quantas parcelas')).toBeFocused();
});

test('cota em atraso explica a consequência e o pagamento sem saldo', async ({ page }) => {
    await enter(page, LATE);
    await openQuota(page, 'Moto');
    await expect(page.getByText('só deixa de concorrer até você pagar')).toBeVisible();
    await page.getByRole('button', { name: /Pagar parcela/ }).first().click();
    await expect(page.getByRole('alert')).toContainText('Saldo insuficiente');
});

test('a cota de outra pessoa responde 404', async ({ page, problems }) => {
    await enter(page, NEWCOMER);
    const response = await page.goto('/consorcio/cotas/1');
    expect(response?.status()).toBe(404);
    problems.length = 0;
});

test('consórcio cabe em 375, 768 e 1440 px, com contraste AA', async ({ page }) => {
    test.setTimeout(120_000);
    await enter(page, CLOSED);

    for (const width of [375, 768, 1440]) {
        await page.setViewportSize({ width, height: 812 });

        for (const visit of [
            () => page.goto('/consorcio'),
            () => openGroup(page, 'Casa e Reforma'),
            () => openGroup(page, 'Viagem'),
            () => openQuota(page, 'Viagem'),
            () => openQuota(page, 'Eletrodomésticos'),
            () => page.goto('/consorcio/grupos/1/assembleias/5'),
            async () => {
                await openGroup(page, 'Viagem');
                await page.getByRole('link', { name: 'Assembleia 3' }).click();
                await expect(page.getByRole('heading', { name: 'Encerramento do grupo' })).toBeVisible();
            },
        ]) {
            await visit();
            expect(await sidewaysScroll(page), `${page.url()} em ${width} px`).toBe(0);
            expect(await Contraste.failures(page), `${page.url()} em ${width} px`).toEqual([]);
        }
    }
});
