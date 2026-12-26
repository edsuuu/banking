import { expect, Navegador, test } from './apoio/navegador';
import { Totp } from './apoio/totp';

const JOAO = 'joao@example.com';

test('as telas de visitante abrem sem erro no console', async ({ page }) => {
    for (const path of ['/', '/login', '/register']) {
        const response = await page.goto(path, { waitUntil: 'load' });
        expect(response?.status(), path).toBe(200);
    }
});

test('as telas de quem entrou abrem sem erro no console', async ({ page }) => {
    await Navegador.login(page, JOAO);
    await page.waitForURL('**/conta');
    await Navegador.openSecurity(page);

    for (const path of ['/conta', '/extrato', '/transferir', '/parametros', '/dashboard', '/webhooks', '/integrations', '/settings', '/withdrawals', '/links', '/invoices', '/customers', '/coupons', '/produtos', '/produtos/novo']) {
        const response = await page.goto(path, { waitUntil: 'load' });
        expect(response?.status(), path).toBe(200);
        expect(new URL(page.url()).pathname).toBe(path);
    }
});

test('cria um webhook', async ({ page }) => {
    await Navegador.login(page, JOAO);
    await page.waitForURL('**/conta');
    await page.locator('summary', { hasText: 'Loja' }).click();
    await page.locator('nav a[href$="/webhooks"]').click();
    await page.getByRole('button', { name: 'Novo Webhook' }).click();

    const modal = page.getByRole('dialog');
    await modal.locator('input[wire\\:model="url"]').fill('https://loja.example.com/avisos');
    await modal.getByRole('checkbox').first().check();
    await modal.getByRole('button', { name: 'Criar Webhook' }).click();

    await expect(modal).toHaveCount(0);
    await expect(page.getByText('https://loja.example.com/avisos')).toBeVisible();
});

test('cria uma categoria pelo modal e ela aparece no produto', async ({ page }) => {
    await Navegador.login(page, JOAO);
    await page.waitForURL('**/conta');
    await page.goto('/produtos/novo');
    await page.getByTitle('Nova Categoria').click();

    const modal = page.getByRole('dialog');
    await modal.getByPlaceholder('Ex: Info Produtos').fill('Cursos gravados');
    await modal.getByRole('button', { name: 'Salvar' }).click();

    await expect(modal).toHaveCount(0);
    await expect(page.locator('select[wire\\:model="category_id"] option', { hasText: 'Cursos gravados' })).toHaveCount(1);
});

test('cadastra a conta bancária do saque pela lista local', async ({ page }) => {
    await Navegador.login(page, JOAO);
    await page.waitForURL('**/conta');
    await page.getByRole('link', { name: 'Saques' }).click();
    await Navegador.addBankAccount(page, 'João Silva');

    await expect(page.getByText('Itaú')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Alterar Conta' })).toBeVisible();
});

test('encerra outra sessão e ela perde o acesso', async ({ page, browser, problems }) => {
    const otherContext = await browser.newContext();
    await Navegador.prepare(otherContext, problems);
    const otherPage = await otherContext.newPage();
    await Navegador.login(otherPage, JOAO);
    await otherPage.waitForURL('**/conta');

    await Navegador.login(page, JOAO);
    await page.waitForURL('**/conta');
    await Navegador.openSecurity(page);

    const others = page.getByTitle('Encerrar sessão');
    const before = await others.count();
    expect(before).toBeGreaterThan(0);

    for (let remaining = before; remaining > 0; remaining--) {
        await others.first().click();
        await page.getByRole('button', { name: 'Encerrar Sessão' }).last().click();
        await expect(others).toHaveCount(remaining - 1);
    }

    await otherPage.goto('/dashboard');
    await expect(otherPage).toHaveURL(/\/login$/);
    await page.goto('/dashboard');
    await expect(page).toHaveURL(/\/dashboard$/);
    await otherContext.close();
});

test('registra uma pessoa, ativa o 2FA e entra com o código', async ({ page }) => {
    await Navegador.register(page, { name: 'Marina Costa', email: 'marina@example.com', document: '11122233396', phone: '11987654321' });

    await Navegador.openSecurity(page);
    await page.locator('button[wire\\:click="openTwoFactorModal"]').click();
    await page.getByRole('button', { name: 'Ativar Agora' }).click();
    await expect(page.getByPlaceholder('000000')).toBeVisible();

    const { secretKey } = await (await page.request.get('/user/two-factor-secret-key')).json();
    await page.getByPlaceholder('000000').fill(Totp.code(secretKey));
    await page.getByRole('button', { name: 'Confirmar', exact: true }).click();
    await expect(page.getByText('2FA Ativado!')).toBeVisible();

    await page.context().clearCookies();
    await Navegador.login(page, 'marina@example.com');
    await page.waitForURL('**/two-factor-challenge');
    await page.locator('input[name="code"]').fill(Totp.code(secretKey, 1));
    await page.waitForURL('**/conta/abrir');
});
