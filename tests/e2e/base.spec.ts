import { readFile } from 'node:fs/promises';
import type { Page } from '@playwright/test';
import { Contraste } from './apoio/contraste';
import { expect, Navegador, test } from './apoio/navegador';

const LIA = 'lia@example.com';
const CROWDED = 'cheia@example.com';
const GUEST_PAGES = ['/', '/login', '/register', '/design-system'];
const BANK_PAGES = ['/conta', '/extrato', '/transferir', '/withdrawals', '/parametros'];
const SHOP_PAGES = ['/dashboard', '/produtos', '/produtos/novo', '/coupons', '/customers', '/invoices', '/links', '/webhooks', '/integrations', '/settings'];

const sidewaysScroll = (page: Page): Promise<number> => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
const cents = (text: string): number => Number(text.replace(/\D/g, '') || 0);

async function check(page: Page, paths: string[], hasContrast: boolean): Promise<void> {
    for (const width of [375, 768, 1440]) {
        await page.setViewportSize({ width, height: 812 });

        for (const path of paths) {
            await page.goto(path, { waitUntil: 'networkidle' });
            expect(new URL(page.url()).pathname).toBe(path);
            await expect(page.getByText('não liga ao Pix real nem ao Banco Central')).toBeVisible();
            expect(await sidewaysScroll(page), `${path} em ${width} px`).toBe(0);

            if (hasContrast) {
                expect(await Contraste.failures(page), `${path} em ${width} px`).toEqual([]);
            }
        }
    }
}

test('visitante: nada de outro servidor, sem rolagem para o lado e com contraste AA', async ({ page }) => {
    await check(page, GUEST_PAGES, true);
});

test('banco: nada de outro servidor, sem rolagem para o lado e com contraste AA, até com nome longo e 400 linhas', async ({ page }) => {
    await Navegador.login(page, CROWDED);
    await page.waitForURL('**/conta');
    await page.goto('/transferir');
    await Navegador.confirmIdentity(page);
    await check(page, BANK_PAGES, true);

    await page.goto('/extrato');
    await page.locator('.ledger-memo a').first().click();
    await expect(page.getByText('Código de autenticação')).toBeVisible();
    await page.setViewportSize({ width: 375, height: 812 });
    expect(await sidewaysScroll(page)).toBe(0);
    expect(await Contraste.failures(page)).toEqual([]);
});

test('loja: abre na casca nova sem rolagem para o lado', async ({ page }) => {
    await Navegador.login(page, 'joao@example.com');
    await page.waitForURL('**/conta');
    await Navegador.openSecurity(page);
    await check(page, SHOP_PAGES, false);
});

test('no celular, o menu Mais abre, fecha com Esc e leva às outras telas', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await Navegador.login(page, LIA);
    await page.waitForURL('**/conta');

    const more = page.getByRole('button', { name: 'Mais' });
    const withdrawals = page.getByRole('link', { name: 'Saques' });
    await expect(withdrawals).toBeHidden();
    await more.focus();
    await page.keyboard.press('Enter');
    await expect(withdrawals).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(withdrawals).toBeHidden();
    await expect(more).toBeFocused();

    await more.click();
    await withdrawals.click();
    await page.waitForURL('**/withdrawals');
    await expect(withdrawals).toBeHidden();
});

test('transfere só com o teclado, e o foco vai para o campo errado e para cada etapa', async ({ page }) => {
    await Navegador.login(page, LIA);
    await page.waitForURL('**/conta');
    await page.goto('/transferir');
    await Navegador.confirmIdentity(page);
    await page.waitForURL('**/transferir');

    await page.keyboard.press('Tab');
    await expect(page.getByRole('link', { name: 'Pular para o conteúdo' })).toBeFocused();
    await page.keyboard.press('Enter');
    await page.keyboard.press('Tab');
    await expect(page.getByLabel('Agência')).toBeFocused();
    await page.keyboard.press('Tab');
    await page.keyboard.type('5-2');
    await page.keyboard.press('Tab');
    await page.keyboard.type('10,00');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await expect(page.getByLabel('Conta com dígito')).toBeFocused();
    await expect(page.getByText('O dígito não confere')).toBeVisible();

    await page.keyboard.press('ControlOrMeta+a');
    await page.keyboard.type('5-1');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Confira antes de enviar' })).toBeFocused();
    await expect(page.getByText('Caio Nunes')).toBeVisible();
    await page.keyboard.press('Tab');
    await expect(page.getByRole('button', { name: 'Confirmar transferência' })).toBeFocused();
    expect(await page.evaluate(() => getComputedStyle(document.activeElement!).outlineStyle)).toBe('solid');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Transferência feita' })).toBeFocused();
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await expect(page.getByText('Código de autenticação')).toBeVisible();
    await expect(page.getByText('R$ 10,00')).toBeVisible();
});

test('com movimento, o saldo conta e a linha entra; com movimento reduzido, nada anima', async ({ page }) => {
    await page.addInitScript(() => {
        const watched = window as unknown as { animated: string[]; balances: string[] };
        const animate = Element.prototype.animate;
        watched.animated = [];
        watched.balances = [];
        Element.prototype.animate = function (...values) {
            watched.animated.push(this.tagName);

            return animate.apply(this, values);
        };
        addEventListener('DOMContentLoaded', () => {
            const balance = document.querySelector('[data-testid="available"]');

            if (balance) {
                new MutationObserver(() => watched.balances.push(balance.textContent ?? '')).observe(balance, { childList: true, characterData: true, subtree: true });
            }
        });
    });
    const seen = (): Promise<{ animated: string[]; balances: string[] }> =>
        page.evaluate(() => {
            const { animated, balances } = window as unknown as { animated: string[]; balances: string[] };

            return { animated, balances: [...new Set(balances)] };
        });

    await Navegador.login(page, 'tres@example.com');
    await page.waitForURL('**/conta');

    for (const reducedMotion of ['no-preference', 'reduce'] as const) {
        await page.emulateMedia({ reducedMotion });
        await page.goto('/conta');
        const before = cents(await page.getByTestId('available').innerText());
        await page.getByLabel('Receber um depósito, em reais').pressSequentially('100,00');
        await page.getByRole('button', { name: 'Depositar' }).click();
        await expect(page.getByText('Depósito de R$ 100,00 creditado.')).toBeVisible();
        await expect.poll(async () => cents(await page.getByTestId('available').innerText())).toBe(before + 10000);
        await page.getByRole('button', { name: 'Avançar' }).click();
        await expect(page.getByText(/Hoje, no banco, é/)).toBeVisible();

        const { animated, balances } = await seen();

        if (reducedMotion === 'reduce') {
            expect(animated).toEqual([]);
            expect(balances).toHaveLength(1);
            expect(await page.evaluate(() => document.getAnimations().length)).toBe(0);
        } else {
            expect(animated).toEqual(expect.arrayContaining(['TR', 'P']));
            expect(balances.length).toBeGreaterThan(3);
        }
    }
});

test('o arquivo CSV fecha com a soma da tela', async ({ page }) => {
    await Navegador.login(page, CROWDED);
    await page.waitForURL('**/conta');
    await page.goto('/extrato?periodo=custom&de=2020-01-01&ate=2099-12-31');

    const screen = (await page.locator('.statement-sum dd').allInnerTexts()).map(cents);
    const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: 'Baixar CSV' }).click()]);
    const rows = (await readFile(await file.path(), 'utf8')).trim().split('\r\n').slice(1).map((line) => line.split(';'));
    const sum = (column: number): number => rows.reduce((total, row) => total + cents(row[column]), 0);

    expect(rows).toHaveLength(402);
    expect([cents(rows[0][5]), sum(4), sum(3), cents(rows.at(-1)?.[5] ?? '')]).toEqual(screen);
    expect(screen[0] + screen[1] - screen[2]).toBe(screen[3]);
});

test('imprimir leva o período inteiro para a folha, sem menu', async ({ page }) => {
    await page.addInitScript(() => {
        window.print = () => {
            document.documentElement.dataset.printed = String(document.querySelectorAll('[data-line]').length);
        };
    });
    await Navegador.login(page, CROWDED);
    await page.waitForURL('**/conta');
    await page.goto('/extrato?periodo=custom&de=2020-01-01&ate=2099-12-31');
    await expect(page.locator('[data-line]')).toHaveCount(50);
    await page.getByRole('button', { name: 'Imprimir' }).click();
    await expect(page.locator('html')).toHaveAttribute('data-printed', '400');

    await page.emulateMedia({ media: 'print' });
    await expect(page.getByRole('navigation', { name: 'Principal' })).toBeHidden();
    await expect(page.getByRole('button', { name: 'Imprimir' })).toBeHidden();
    await expect(page.getByText('Saldo final')).toBeVisible();
});

test('quando o servidor falha, a tela avisa e o que foi digitado continua lá', async ({ page, problems }) => {
    await Navegador.login(page, LIA);
    await page.waitForURL('**/conta');
    await page.route(/livewire.*update/, (route) => route.fulfill({ status: 500, body: 'falhou' }));
    await page.getByLabel('Receber um depósito, em reais').pressSequentially('10,00');
    await page.getByRole('button', { name: 'Depositar' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'Algo falhou do nosso lado' })).toBeVisible();
    await expect(page.getByLabel('Receber um depósito, em reais')).toHaveValue('10,00');

    await page.unroute(/livewire.*update/);
    await page.getByRole('button', { name: 'Depositar' }).click();
    await expect(page.getByText('Depósito de R$ 10,00 creditado.')).toBeVisible();
    await expect(page.locator('#request-alert')).toBeHidden();

    expect(problems.every((problem) => problem.includes('500'))).toBe(true);
    problems.length = 0;
});
