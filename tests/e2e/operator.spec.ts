import type { Page } from '@playwright/test';
import { Contraste } from './apoio/contraste';
import { expect, Navegador, test } from './apoio/navegador';

const OPERATOR = 'operadora@example.com';
const NOTE = 'Titular ligou e pediu conferência do cadastro.';

async function enter(page: Page, email: string, home = '**/conta'): Promise<void> {
    await page.context().clearCookies();
    await Navegador.login(page, email);
    await page.waitForURL(home);
}

async function openAccount(page: Page, holder: string): Promise<void> {
    await page.goto('/operador/contas');
    await page.getByLabel('Nome, e-mail, documento ou número da conta').fill(holder);
    await expect(page.getByRole('main').getByRole('listitem')).toHaveCount(1);
    await page.getByRole('main').getByRole('link', { name: holder }).click();
    await page.waitForURL(/confirm-password|\/operador\/contas\/\d+/);

    if (page.url().includes('confirm-password')) {
        await Navegador.confirmIdentity(page);
    }

    await expect(page.getByRole('heading', { level: 1, name: holder })).toBeVisible();
}

test('o operador bloqueia a saída, a pessoa vê o aviso e não transfere, e o desbloqueio devolve tudo', async ({ page }) => {
    await enter(page, OPERATOR, '**/operador');
    await expect(page.getByRole('heading', { level: 1, name: 'Painel da operação' })).toBeVisible();
    await openAccount(page, 'Ana Prado');

    await page.getByRole('button', { name: 'Bloquear conta' }).click();
    await expect(page.getByText('O campo motivo da decisão é obrigatório.')).toBeVisible();
    await page.getByLabel('Bloqueio de saída').check();
    await page.getByLabel('Motivo que a pessoa lê').selectOption({ label: 'conferência de documentos' });
    await page.getByLabel('Motivo da decisão').fill(NOTE);
    await page.getByRole('button', { name: 'Bloquear conta' }).click();
    await expect(page.getByText('Conta bloqueada. A pessoa já vê o aviso')).toBeVisible();

    await enter(page, 'ana@example.com');
    await expect(page.getByText('Bloqueio de saída desde')).toContainText('conferência de documentos');
    await expect(page.getByText(NOTE)).toHaveCount(0);
    await page.goto('/transferir');
    await Navegador.confirmIdentity(page);
    await page.waitForURL('**/transferir');
    await page.getByLabel('Conta com dígito').fill('1-9');
    await page.getByLabel('Valor em reais').pressSequentially('10,00');
    await page.getByRole('button', { name: 'Continuar' }).click();
    await page.getByRole('button', { name: 'Confirmar transferência' }).click();
    await expect(page.getByText('Há um bloqueio na conta')).toBeVisible();

    await enter(page, OPERATOR, '**/operador');
    await openAccount(page, 'Ana Prado');
    await page.getByLabel('Motivo para desbloquear').fill('Cadastro conferido com a titular.');
    await page.getByRole('button', { name: 'Desbloquear' }).click();
    await expect(page.getByText('Bloqueio encerrado. O que ele separava voltou')).toBeVisible();

    await page.goto('/operador/auditoria');
    await expect(page.getByText('A trilha fecha:')).toBeVisible();
    await page.locator('summary', { hasText: 'Bloqueio encerrado' }).first().click();
    await expect(page.getByText('Cadastro conferido com a titular.')).toBeVisible();

    await enter(page, 'ana@example.com');
    await expect(page.getByText('Bloqueio de saída desde')).toHaveCount(0);
});

test('para o cliente, a operação responde 404 e não está no menu', async ({ page, problems }) => {
    await enter(page, 'ana@example.com');
    await expect(page.getByRole('link', { name: 'Auditoria' })).toHaveCount(0);

    for (const address of ['/operador', '/operador/contas', '/operador/contas/1', '/operador/auditoria', '/operador/analises', '/operador/contestacoes', '/operador/contestacoes/cartao', '/operador/saude']) {
        expect((await page.goto(address))?.status(), address).toBe(404);
    }

    problems.length = 0;
});

test('as telas da operação e os avisos cabem em 375, 768 e 1440 px, com contraste AA', async ({ page }) => {
    const check = async (): Promise<void> => {
        for (const width of [375, 768, 1440]) {
            await page.setViewportSize({ width, height: 812 });
            await page.waitForLoadState('networkidle');
            expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), `${page.url()} em ${width} px`).toBe(0);
            expect(await Contraste.failures(page), `${page.url()} em ${width} px`).toEqual([]);
        }
    };

    await enter(page, OPERATOR, '**/operador');
    await check();

    for (const address of ['/operador/contas', '/operador/auditoria', '/operador/saude']) {
        await page.goto(address);
        await check();
    }

    await openAccount(page, 'Elisa Rocha');
    await check();

    for (const email of ['bloqueiosaida@example.com', 'bloqueiovalor@example.com', 'bloqueiototal@example.com']) {
        await enter(page, email);
        await check();
    }
});
