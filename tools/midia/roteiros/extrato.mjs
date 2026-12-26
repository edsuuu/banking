export default {
    como: 'lia@example.com',

    async antes(page) {
        await page.goto('/conta', { waitUntil: 'networkidle' });
    },

    async cenas(filme) {
        const { page } = filme;
        const main = page.getByRole('main');

        await filme.pause(1200);
        await filme.type(page.getByLabel('Receber um depósito, em reais'), '250,00');
        await filme.click(page.getByRole('button', { name: 'Depositar' }));
        await page.getByText('Depósito de R$ 250,00 creditado.').waitFor();
        await filme.point(page.getByTestId('available'));
        await filme.pause(1800);

        await filme.click(page.getByRole('navigation', { name: 'Principal' }).getByRole('link', { name: 'Extrato' }));
        await page.getByRole('heading', { name: 'Extrato', level: 1 }).waitFor();
        await filme.pause(1500);
        await filme.click(main.locator('.choice', { hasText: 'Saídas' }));
        await page.getByText('A lista mostra só parte dos lançamentos.').waitFor();
        await filme.point(page.getByTestId('closing'));
        await filme.pause(1500);

        await filme.click(main.getByRole('link', { name: 'Transferência para' }).first());
        await page.getByText('Código de autenticação').waitFor();
        await filme.pause(2200);
    },
};
