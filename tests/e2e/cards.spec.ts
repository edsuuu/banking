import type { Page } from '@playwright/test';
import { Contraste } from './apoio/contraste';
import { expect, Navegador, test } from './apoio/navegador';

async function enter(page: Page, email: string): Promise<void> {
    await page.context().clearCookies();
    await Navegador.login(page, email);
    await page.waitForURL('**/conta');
}

async function openCard(page: Page, email: string): Promise<void> {
    await enter(page, email);
    await page.goto('/cartao');
    await expect(page.getByRole('heading', { level: 1, name: 'Cartão' })).toBeVisible();
}

async function buy(page: Page, merchant: string, amount: string, installments: string): Promise<void> {
    await page.getByLabel('Loja', { exact: true }).fill(merchant);
    await page.getByLabel('Valor da compra, em reais').pressSequentially(amount);
    await page.getByLabel('Parcelas').selectOption(installments);
    await page.getByRole('button', { name: 'Passar no cartão' }).click();
}

test('pede o cartão, compra em três vezes, a loja confirma e estorna parte, e o limite acompanha', async ({ page }) => {
    await openCard(page, 'vazia@example.com');
    await page.getByRole('button', { name: 'Pedir cartão' }).click();
    await expect(page.locator('[data-step-title]')).toBeFocused();
    await expect(page.locator('[data-step-title]')).toContainText('está pronto para usar');
    await expect(page.getByText('Nenhuma compra ainda')).toBeVisible();

    await buy(page, 'Mercado da Vila', '300,00', '3');
    await expect(page.getByText('Compra autorizada: R$ 300,00')).toBeVisible();
    await expect(page.getByTestId('card-available')).toHaveText('R$ 4.700,00');
    await expect(page.getByTestId('open-invoice')).toHaveText('R$ 0,00');

    await page.getByRole('button', { name: 'Confirmar compra em Mercado da Vila' }).click();
    await expect(page.getByText('Mercado da Vila já está na fatura')).toBeVisible();
    await expect(page.getByTestId('open-invoice')).toHaveText('R$ 100,00');

    const refund = async (amount: string): Promise<void> => {
        await page.getByLabel('Compra, e quanto falta estornar').selectOption({ index: 1 });
        await page.getByLabel('Valor do estorno, em reais').pressSequentially(amount);
        await page.getByRole('button', { name: 'Estornar', exact: true }).click();
    };
    await refund('150,00');
    await expect(page.getByText('Estorno de R$ 150,00 feito')).toBeVisible();
    await expect(page.getByTestId('card-used')).toHaveText('R$ 150,00');
    await refund('200,00');
    await expect(page.getByText('Resta R$ 150,00')).toBeVisible();

    await page.getByRole('link', { name: 'Ver linhas' }).click();
    await page.waitForURL('**/cartao/faturas/*');
    await expect(page.getByRole('cell', { name: 'Mercado da Vila, parcela 1 de 3' })).toBeVisible();
    await expect(page.getByTestId('invoice-total')).toHaveText('R$ 100,00');
});

test('cancela antes de confirmar, bloqueia o cartão, a compra é recusada, e desbloqueia com a senha', async ({ page }) => {
    await openCard(page, 'cartao@example.com');
    const available = await page.getByTestId('card-available').innerText();
    await buy(page, 'Banca Central', '10,00', '1');
    await page.getByRole('button', { name: 'Cancelar compra em Banca Central' }).click();
    await expect(page.getByText('Compra cancelada. O limite voltou')).toBeVisible();
    await expect(page.getByTestId('card-available')).toHaveText(available);

    await page.getByRole('button', { name: 'Bloquear cartão' }).click();
    await expect(page.getByText('Cartão bloqueado. Nenhuma compra nova passa')).toBeVisible();
    await buy(page, 'Banca Central', '10,00', '1');
    await expect(page.getByText('Compra recusada. Cartão bloqueado')).toBeVisible();

    await page.getByRole('button', { name: 'Desbloquear cartão' }).click();
    await Navegador.confirmIdentity(page);
    await page.waitForURL('**/cartao');
    await page.getByRole('button', { name: 'Desbloquear cartão' }).click();
    await expect(page.getByRole('button', { name: 'Bloquear cartão' })).toBeVisible();
});

test('a pessoa cancela a compra que a loja ainda não confirmou, depois de confirmar que quer', async ({ page }) => {
    await openCard(page, 'cartao@example.com');
    const cancel = page.getByRole('button', { name: 'Cancelar compra, Hotel Beira-Mar' });
    const used = await page.getByTestId('card-used').innerText();

    page.once('dialog', (dialog) => dialog.dismiss());
    await cancel.click();
    await expect(cancel).toBeEnabled();
    await expect(page.getByTestId('card-used')).toHaveText(used);

    page.once('dialog', (dialog) => {
        expect(dialog.message()).toContain('Cancelar a compra de R$ 820,00 em Hotel Beira-Mar?');

        return dialog.accept();
    });
    await cancel.click();
    await expect(page.locator('[data-step-title]')).toBeFocused();
    await expect(page.locator('[data-step-title]')).toContainText('Compra em Hotel Beira-Mar cancelada');
    await expect(cancel).toHaveCount(0);
    await expect(page.getByTestId('card-used')).not.toHaveText(used);
});

test('a fatura que vira passada com a tela aberta vai para a lista dela', async ({ page }) => {
    await openCard(page, 'vazia@example.com');
    await page.getByRole('button', { name: 'Pedir cartão' }).click();
    const current = page.getByRole('region', { name: 'Faturas', exact: true });
    const past = page.getByRole('region', { name: 'Faturas passadas' });
    await expect(current.getByRole('listitem')).toHaveCount(1);
    await expect(past).toHaveCount(0);

    const simulator = await page.context().newPage();
    await simulator.goto('/conta');
    await simulator.getByLabel('Avançar dias, de 1 a 60').fill('31');
    await simulator.getByRole('button', { name: 'Avançar' }).click();
    await expect(simulator.getByText('Hoje, no banco, é')).toBeVisible();

    await buy(page, 'Banca Central', '10,00', '1');
    await expect(past).toHaveCount(1);
    await expect(past.getByRole('listitem').first()).toContainText('Paga');
    await expect(current.getByRole('listitem')).toHaveCount(1);
    await expect(current).toContainText('Aberta');

    // Outro pedido, com as duas listas já na tela.
    await page.getByRole('button', { name: 'Bloquear cartão' }).click();
    await expect(page.getByText('Cartão bloqueado. Nenhuma compra nova passa')).toBeVisible();
    await expect(past).toHaveCount(1);
    await expect(current.getByRole('listitem')).toHaveCount(1);
});

test('paga a fatura fechada, e o pagamento sai no comprovante e no extrato', async ({ page }) => {
    await openCard(page, 'cartao@example.com');
    await page.getByRole('link', { name: 'Ver e pagar' }).click();
    await page.getByRole('button', { name: 'Pagar R$ 175,00' }).click();
    await Navegador.confirmIdentity(page);
    await page.waitForURL('**/cartao/faturas/*');
    await page.getByRole('button', { name: 'Pagar R$ 175,00' }).click();
    await expect(page.getByText('Fatura paga. O limite já voltou.')).toBeVisible();
    await page.getByRole('link', { name: 'Ver comprovante' }).click();
    await expect(page.getByText('Pagamento da fatura').first()).toBeVisible();
});

test('fatura vencida barra compra nova, e o crédito do cartão vai para a conta', async ({ page }) => {
    await openCard(page, 'faturavencida@example.com');
    await expect(page.getByText('O cartão não aceita compra nova enquanto ela não for paga')).toBeVisible();
    await buy(page, 'Banca Central', '10,00', '1');
    await expect(page.getByText('Compra recusada. Fatura vencida')).toBeVisible();

    await openCard(page, 'creditocartao@example.com');
    await page.getByRole('button', { name: 'Receber crédito na conta' }).click();
    await expect(page.getByText('R$ 200,00 na sua conta')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Receber crédito na conta' })).toHaveCount(0);
});

test('a fatura de outra pessoa responde 404', async ({ page, problems }) => {
    await openCard(page, 'cartao@example.com');
    const invoice = await page.getByRole('link', { name: 'Ver linhas' }).getAttribute('href');

    await openCard(page, 'faturavencida@example.com');
    expect((await page.goto(invoice!))?.status()).toBe(404);
    problems.length = 0;
});

test('cartão e fatura cabem em 375, 768 e 1440 px, com contraste AA', async ({ page }) => {
    const check = async (): Promise<void> => {
        for (const width of [375, 768, 1440]) {
            await page.setViewportSize({ width, height: 812 });
            await page.waitForLoadState('networkidle');
            expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), `${page.url()} em ${width} px`).toBe(0);
            expect(await Contraste.failures(page), `${page.url()} em ${width} px`).toEqual([]);
        }
    };

    await openCard(page, 'vazia@example.com');
    await check();

    for (const email of ['cartao@example.com', 'faturavencida@example.com', 'creditocartao@example.com']) {
        await openCard(page, email);
        await check();
        await page.getByRole('main').locator('a[href*="/cartao/faturas/"]').first().click();
        await page.waitForURL('**/cartao/faturas/*');
        await check();
    }

    await openCard(page, 'cartao@example.com');
    await page.getByRole('button', { name: 'Bloquear cartão' }).click();
    await expect(page.getByText('Cartão bloqueado. Nenhuma compra nova passa')).toBeVisible();
    await check();
});
