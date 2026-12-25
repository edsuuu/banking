import { readFile } from 'node:fs/promises';
import type { Page } from '@playwright/test';
import { Contraste } from './apoio/contraste';
import { expect, test } from './apoio/navegador';

interface Posting {
    conta: string;
    centavos: number;
}

interface Line {
    historico: string;
    centavos: number;
    saldo: number;
    partidas: Posting[];
}

const ADDRESS = 'http://127.0.0.1:4505/';

const cents = (text: string): number => Number(text.replace(/\D/g, '')) * (text.includes('−') ? -1 : 1);
const lastBalance = async (page: Page): Promise<number> => cents(await page.locator('details .saldo').last().textContent() ?? '');

test('a folha é o extrato exportado: cada partida bate, cada lançamento soma zero e o saldo corre', async ({ page }) => {
    const { lancamentos } = JSON.parse(await readFile('site/assets/extrato.json', 'utf8')) as { lancamentos: Line[] };
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto(ADDRESS);
    const lines = page.locator('.folha details');
    await expect(lines).toHaveCount(lancamentos.length);
    let balance = 0;

    for (const [index, { historico, centavos, saldo, partidas }] of lancamentos.entries()) {
        const line = lines.nth(index);
        balance += centavos;
        await expect(line.locator('.historico')).toHaveText(historico);
        expect(cents(await line.locator('.valor').textContent() ?? '')).toBe(centavos);
        expect(cents(await line.locator('.saldo').textContent() ?? '')).toBe(saldo);
        expect(saldo).toBe(balance);
        expect((await line.locator('.partidas > div:not(.soma) dd').allTextContents()).map(cents)).toEqual(partidas.map((posting) => posting.centavos));
        expect(partidas.reduce((sum, posting) => sum + posting.centavos, 0)).toBe(0);
    }

    expect(cents(await page.locator('#saldo').innerText())).toBe(balance);
});

test('cabe em 320, 375, 768 e 1440 px, com contraste AA, imagens, vídeo e links que existem', async ({ page }) => {
    for (const width of [320, 375, 768, 1440]) {
        await page.setViewportSize({ width, height: 812 });
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await page.goto(ADDRESS);
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), `${width} px`).toBe(0);
        expect(await Contraste.failures(page), `${width} px`).toEqual([]);

        for (const image of await page.locator('img').all()) {
            await image.scrollIntoViewIfNeeded();
            await expect.poll(() => image.evaluate((element: HTMLImageElement) => element.complete && element.naturalWidth > 0)).toBe(true);
        }
    }

    for (const address of await page.locator('[href], [src], [poster]').evaluateAll((elements) => elements.flatMap((element) => ['href', 'src', 'poster'].map((name) => element.getAttribute(name) ?? '')).filter((value) => value !== '' && !/^https:/.test(value)))) {
        if (address.startsWith('#')) {
            await expect(page.locator(address)).toHaveCount(1);
        } else {
            expect((await page.request.get(ADDRESS + address)).status(), address).toBe(200);
        }
    }

    const duration = await page.locator('video').evaluate((video: HTMLVideoElement) => new Promise<number>((resolve, reject) => {
        video.addEventListener('loadedmetadata', () => resolve(video.duration));
        video.addEventListener('error', () => reject(new Error('O vídeo não abriu.')));
        video.preload = 'metadata';
        video.load();
    }));
    expect(duration).toBeGreaterThan(60);
});

test('sem JavaScript, todos os lançamentos aparecem e abrem', async ({ browser }) => {
    const context = await browser.newContext({ javaScriptEnabled: false });
    const page = await context.newPage();
    await page.goto(ADDRESS);
    await expect(page.locator('.folha li')).toHaveCount(12);
    await expect(page.locator('#saldo')).toHaveText(/R\$\s13\.043,15/);
    await expect(page.getByRole('button', { name: 'Repetir' })).toBeHidden();
    await page.getByText('Carta de crédito da cota').click();
    await expect(page.getByText('Fundo comum do consórcio').last()).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Rodar no seu computador' })).toBeVisible();
    await context.close();
});

test('com movimento, as linhas entram e o saldo chega ao final; com movimento reduzido, nada anima', async ({ page }) => {
    await page.goto(ADDRESS);
    await expect(page.locator('.espera').first()).toBeAttached();
    await expect(page.locator('.espera')).toHaveCount(0);
    await expect.poll(async () => cents(await page.locator('#saldo').innerText())).toBe(await lastBalance(page));
    await page.getByRole('button', { name: 'Repetir' }).click();
    await expect(page.locator('.espera').first()).toBeAttached();
    await expect(page.locator('.espera')).toHaveCount(0);

    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto(ADDRESS);
    await expect(page.locator('.espera')).toHaveCount(0);
    expect(await page.evaluate(() => document.getAnimations().length)).toBe(0);
    await expect(page.getByRole('button', { name: 'Repetir' })).toBeHidden();
});

test('pelo teclado, pula para o conteúdo e abre um lançamento de cada vez, com foco visível', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.goto(ADDRESS);
    await page.keyboard.press('Tab');
    await expect(page.getByRole('link', { name: 'Pular para o conteúdo' })).toBeFocused();
    await page.keyboard.press('Enter');

    for (let tab = 0; tab < 3; tab++) {
        await page.keyboard.press('Tab');
    }

    await expect(page.locator('summary').first()).toBeFocused();
    expect(await page.evaluate(() => getComputedStyle(document.activeElement!).outlineStyle)).toBe('solid');
    await page.keyboard.press('Enter');
    await expect(page.locator('details').first()).toHaveAttribute('open');
    await expect(page.locator('details[open]')).toHaveCount(1);
});
