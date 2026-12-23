import { expect, Navegador, test } from './apoio/navegador';

test('registra, abre a conta com o CEP fora do ar, deposita, transfere e os dois veem no extrato', async ({ page, browser, problems }) => {
    const joaoContext = await browser.newContext({ baseURL: 'http://127.0.0.1:4502' });
    await Navegador.prepare(joaoContext, problems);
    const joao = await joaoContext.newPage();
    await Navegador.login(joao, 'joao@example.com');
    await joao.waitForURL('**/conta');
    const joaoNumber = (await joao.getByText(/Conta \d{6}-\d/).innerText()).match(/\d{6}-\d/)?.[0] ?? '';
    const joaoBalance = await joao.getByTestId('available').innerText();
    expect(joaoBalance).toBe('R$ 5.120,50');

    await Navegador.register(page, { name: 'Clara Mota', email: 'clara@example.com', document: '44455566619', phone: '11977770003' });

    await page.goto('/transferir');
    await page.waitForURL('**/conta/abrir');
    await page.getByLabel('CEP').pressSequentially('01310100');
    await page.getByLabel('CEP').blur();
    await expect(page.getByText('Não conseguimos buscar esse CEP agora.')).toBeVisible();
    await page.getByLabel('Rua').fill('Avenida Paulista');
    await page.getByLabel('Número').fill('1000');
    await page.getByLabel('Bairro').fill('Bela Vista');
    await page.getByLabel('Cidade').fill('São Paulo');
    await page.getByLabel('Estado').pressSequentially('sp');
    await page.getByRole('checkbox', { name: /aceito abrir a conta/ }).check();
    await page.getByRole('button', { name: 'Abrir minha conta' }).click();
    await page.waitForURL('**/conta');
    await expect(page.getByText(/Conta \d{6}-\d/)).toBeVisible();
    await expect(page.getByTestId('available')).toHaveText('R$ 0,00');

    await page.getByLabel('Receber um depósito, em reais').pressSequentially('1234,56');
    await expect(page.getByLabel('Receber um depósito, em reais')).toHaveValue('1.234,56');
    await page.getByRole('button', { name: 'Depositar' }).dblclick();
    await expect(page.getByText('Depósito de R$ 1.234,56 creditado.')).toBeVisible();
    await expect(page.getByTestId('available')).toHaveText('R$ 1.234,56');

    await page.getByRole('link', { name: 'Transferir' }).click();
    await Navegador.confirmIdentity(page);
    await page.waitForURL('**/transferir');
    await page.getByLabel('Conta com dígito').fill(joaoNumber);
    await page.getByLabel('Valor em reais').pressSequentially('234,56');
    await page.getByRole('button', { name: 'Continuar' }).click();
    await expect(page.getByText('Confira antes de enviar')).toBeVisible();
    await expect(page.getByText('João Silva')).toBeVisible();
    await page.getByRole('button', { name: 'Confirmar transferência' }).dblclick();
    await expect(page.getByRole('heading', { name: 'Transferência feita' })).toBeVisible();

    await page.getByRole('link', { name: 'Ver no extrato' }).click();
    const sent = page.getByRole('listitem').filter({ hasText: 'Transferência para João Silva' });
    await expect(sent).toHaveCount(1);
    await expect(sent).toContainText('- R$ 234,56');
    await expect(sent).toContainText('R$ 1.000,00');

    await joao.goto('/extrato');
    const received = joao.getByRole('listitem').filter({ hasText: 'Transferência de Clara Mota' });
    await expect(received).toHaveCount(1);
    await expect(received).toContainText('+ R$ 234,56');
    await expect(received).toContainText('R$ 5.355,06');
    await joaoContext.close();
});

test('o saque pede a senha, retém o valor, volta quando cancelado e sai quando liquidado', async ({ page }) => {
    await Navegador.login(page, 'ana@example.com');
    await page.waitForURL('**/conta');
    await expect(page.getByTestId('available')).toHaveText('R$ 1.379,50');
    await page.getByRole('link', { name: 'Sacar' }).click();
    await page.waitForURL('**/withdrawals');
    await Navegador.addBankAccount(page, 'Ana Prado');

    await page.getByRole('button', { name: 'Novo Saque' }).first().click();
    await Navegador.confirmIdentity(page);
    await page.waitForURL('**/withdrawals');

    for (const outcome of ['Cancelar saque', 'Liquidar']) {
        await page.getByRole('button', { name: 'Novo Saque' }).first().click();
        const modal = page.getByRole('dialog');
        await modal.getByLabel('Valor do Saque').pressSequentially('100,00');
        await modal.getByRole('button', { name: 'Solicitar Saque' }).click();
        await expect(modal).toBeHidden();
        await expect(page.getByRole('heading', { name: 'R$ 1.279,50' })).toBeVisible();

        await page.getByRole('button', { name: outcome }).click();
        await expect(page.getByRole('button', { name: outcome })).toBeHidden();
        await expect(page.getByRole('heading', { name: outcome === 'Liquidar' ? 'R$ 1.279,50' : 'R$ 1.379,50' })).toBeVisible();
    }

    await page.goto('/extrato');
    await expect(page.getByText('Saque cancelado')).toBeVisible();
});
