import { execFileSync } from 'node:child_process';
import type { Browser, Page } from '@playwright/test';
import { Contraste } from './apoio/contraste';
import { expect, Navegador, test } from './apoio/navegador';

const TEO = 'teo@example.com';
const IARA = 'iara@example.com';
const OTTO = 'sempix@example.com';

const sidewaysScroll = (page: Page): Promise<number> => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

async function enter(page: Page, email: string): Promise<void> {
    await Navegador.login(page, email);
    await page.waitForURL('**/conta');
    await page.goto('/pix');
    await Navegador.confirmIdentity(page);
    await page.waitForURL('**/pix');
}

async function secondPerson(browser: Browser, problems: string[], email: string): Promise<Page> {
    const context = await browser.newContext({ baseURL: 'http://127.0.0.1:4502' });
    await Navegador.prepare(context, problems);
    const page = await context.newPage();
    await enter(page, email);

    return page;
}

async function checkLayout(page: Page, name: string): Promise<void> {
    for (const width of [375, 768, 1440]) {
        await page.setViewportSize({ width, height: 812 });
        await page.waitForLoadState('networkidle');
        expect(await sidewaysScroll(page), `${name} em ${width} px`).toBe(0);
        expect(await Contraste.failures(page), `${name} em ${width} px`).toEqual([]);
    }
}

test('as telas do Pix cabem em 375, 768 e 1440 px, com contraste AA e nome longo', async ({ page }) => {
    await enter(page, TEO);

    for (const path of ['/pix', '/pix/receber', '/pix/chaves', '/pix/limites']) {
        await page.goto(path);
        await checkLayout(page, path);
    }

    await page.goto('/pix');
    await page.getByRole('link', { name: 'Devolver' }).first().click();
    await expect(page.getByRole('heading', { name: 'Devolver Pix' })).toBeVisible();
    await checkLayout(page, 'devolução');

    await page.goto('/pix');
    await page.getByLabel('Chave Pix ou código copia e cola').fill('neta@example.com');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Quem recebe' })).toBeFocused();
    await checkLayout(page, 'valor');
    await page.getByLabel('Valor em reais').pressSequentially('10,00');
    await page.getByLabel('Mensagem (se quiser)').fill('Palavrasemespaço'.repeat(8));
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Confira antes de enviar' })).toBeFocused();
    await expect(page.getByText('***.147.258-**')).toBeVisible();
    await checkLayout(page, 'conferência');
    await page.getByRole('button', { name: 'Enviar Pix' }).dblclick();
    await page.getByRole('link', { name: 'Ver comprovante' }).click();
    await expect(page.getByText('Identificador fim a fim')).toBeVisible();
    await checkLayout(page, 'comprovante');
});

test('cobra com QR, a outra pessoa cola o código e paga, recebe parte de volta e os dois veem a ligação', async ({ page, browser, problems }) => {
    await enter(page, OTTO);
    await page.getByRole('link', { name: 'Receber', exact: true }).click();
    await page.getByRole('link', { name: 'Cadastrar chave' }).click();
    await page.getByText('Chave aleatória').click();
    await page.getByRole('button', { name: 'Cadastrar chave' }).click();
    await expect(page.getByText(/Chave [0-9a-f-]{36} cadastrada\./)).toBeVisible();

    await page.getByRole('link', { name: 'Receber', exact: true }).click();
    await page.getByLabel('Valor em reais (se quiser)').pressSequentially('42,50');
    await page.getByLabel('Texto para quem paga (se quiser)').fill('Ingresso');
    await page.getByLabel('Identificador seu (se quiser)').fill('SHOW7');
    await page.getByRole('button', { name: 'Gerar código' }).click();
    const code = await page.getByLabel('Copia e cola').inputValue();
    expect(code).toMatch(/^000201.*540542\.50.*6304[0-9A-F]{4}$/);
    expect(await readQrCode(page)).toBe(code);

    const iara = await secondPerson(browser, problems, IARA);
    const destination = iara.getByLabel('Chave Pix ou código copia e cola');
    await destination.fill(code.replace('42.50', '02.50'));
    await iara.getByRole('button', { name: 'Continuar' }).click();
    await expect(iara.getByText('O código não confere.')).toBeVisible();
    await destination.fill(code);
    await iara.getByRole('button', { name: 'Continuar' }).click();
    await expect(iara.getByRole('heading', { name: 'Confira antes de enviar' })).toBeVisible();
    await expect(iara.getByText('Otto Lins')).toBeVisible();
    await expect(iara.getByText('***.852.963-**')).toBeVisible();
    await expect(iara.getByText('Ingresso')).toBeVisible();
    await expect(iara.getByLabel('Valor em reais')).toHaveCount(0);
    await iara.getByRole('button', { name: 'Enviar Pix' }).dblclick();
    await expect(iara.getByRole('heading', { name: 'Pix enviado' })).toBeVisible();

    await page.goto('/pix');
    await page.getByRole('link', { name: 'Devolver' }).click();
    await page.getByLabel('Valor a devolver, em reais').fill('');
    await page.getByLabel('Valor a devolver, em reais').pressSequentially('12,50');
    await page.getByRole('button', { name: 'Devolver', exact: true }).dblclick();
    await expect(page.getByText('Ainda dá para devolver R$ 30,00.')).toBeVisible();

    await iara.goto('/extrato');
    const refund = iara.getByRole('row').filter({ hasText: 'Devolução de Otto Lins, do Pix de' });
    await expect(refund).toHaveCount(1);
    await expect(refund).toContainText('+ 12,50');
    await refund.getByRole('link').click();
    await expect(iara.getByText('Identificador da devolução')).toBeVisible();
    await iara.getByRole('link', { name: /^E99999999/ }).click();
    await expect(iara.getByText('SHOW7')).toBeVisible();
    await expect(iara.getByRole('link', { name: /^D99999999/ })).toBeVisible();
    await expect(iara.getByText(/Agência/)).toHaveCount(0);
    await iara.context().close();

    await page.goto('/extrato');
    await expect(page.getByRole('row').filter({ hasText: 'Devolução para Iara Lopes, do Pix de' })).toContainText('− 12,50');
});

test('muda limites, recebe do banco de fora e remove uma chave', async ({ page }) => {
    await enter(page, IARA);
    await page.goto('/pix/limites');
    const night = page.locator('form').filter({ hasText: 'À noite' });
    await night.getByLabel('Novo limite da noite, em reais').fill('');
    await night.getByLabel('Novo limite da noite, em reais').pressSequentially('900,00');
    await night.getByRole('button', { name: 'Mudar limite' }).click();
    await expect(night.getByText('Seu novo limite já está valendo.')).toBeVisible();
    await night.getByLabel('Novo limite da noite, em reais').fill('');
    await night.getByLabel('Novo limite da noite, em reais').pressSequentially('2000,00');
    await night.getByRole('button', { name: 'Mudar limite' }).click();
    await expect(night.getByText(/Seu novo limite de R\$ 2\.000,00 vale a partir de/)).toBeVisible();
    await expect(night.getByText('de R$ 900,00')).toBeVisible();
    await checkLayout(page, 'limites com aumento pendente');

    await page.goto('/pix/receber');
    await page.getByLabel('Valor do Pix, em reais').pressSequentially('80,00');
    await page.getByRole('button', { name: 'Receber de outro banco' }).dblclick();
    await expect(page.getByText('Pix de R$ 80,00 recebido de Rafael Moura.')).toBeVisible();
    await page.goto('/pix');
    await expect(page.getByText('Rafael Moura')).toHaveCount(1);

    await page.goto('/pix/chaves');
    page.on('dialog', (dialog) => dialog.accept());
    await page.getByRole('button', { name: /Remover/ }).click();
    await expect(page.getByText('Nenhuma chave ainda')).toBeVisible();
    await checkLayout(page, 'chaves vazias');
});

/** Lê o desenho com o leitor do Chrome. No Linux ele não existe, e quem lê é o zbarimg (pacote zbar-tools). */
async function readQrCode(page: Page): Promise<string> {
    const png = await page.getByRole('img', { name: 'QR Code do Pix' }).screenshot();

    if (!(await page.evaluate(() => 'BarcodeDetector' in window))) {
        return execFileSync('zbarimg', ['--quiet', '--raw', 'png:-'], { input: png, encoding: 'utf8' }).trim();
    }

    return page.evaluate(async (base64) => {
        const bytes = Uint8Array.from(atob(base64), (character) => character.charCodeAt(0));
        const image = await createImageBitmap(new Blob([bytes], { type: 'image/png' }));
        const Detector = (window as unknown as { BarcodeDetector: new (options: object) => { detect(image: ImageBitmap): Promise<{ rawValue: string }[]> } }).BarcodeDetector;

        return (await new Detector({ formats: ['qr_code'] }).detect(image))[0]?.rawValue ?? 'nada lido';
    }, png.toString('base64'));
}
