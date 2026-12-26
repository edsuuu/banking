export default {
    como: 'nova@example.com',
    confirma: true,

    async antes(page) {
        await page.goto('/conta/abrir', { waitUntil: 'networkidle' });
        await page.getByLabel('CEP').fill('01310-100');
        await page.getByLabel('Rua').fill('Avenida Paulista');
        await page.getByLabel('Número').fill('1000');
        await page.getByLabel('Bairro').fill('Bela Vista');
        await page.getByLabel('Cidade').fill('São Paulo');
        await page.getByLabel('Estado').fill('SP');
        await page.evaluate(() => scrollTo(0, 0));
    },

    async cenas(filme) {
        const { page } = filme;
        const main = page.getByRole('main');
        const menu = (name) => filme.click(page.getByRole('navigation', { name: 'Principal' }).getByRole('link', { name, exact: true }));
        const button = (name) => page.getByRole('button', { name, exact: true }).first();
        const type = async (label, text) => {
            await page.getByLabel(label, { exact: true }).fill('');
            await filme.type(page.getByLabel(label, { exact: true }), text);
        };
        const deposit = async (amount) => {
            await type('Receber um depósito, em reais', amount);
            await filme.click(button('Depositar'));
            await page.getByText(`Depósito de R$ ${amount} creditado.`).waitFor();
            await filme.point(page.getByTestId('available'));
            await filme.pause(1500);
        };

        await filme.pause(1200);
        await filme.click(page.getByRole('checkbox', { name: /aceito abrir a conta/ }));
        await filme.click(button('Abrir minha conta'));
        await page.waitForURL('**/conta');
        await filme.pause(1500);
        // Pix e transferência de até R$ 1.000,00 cabem no limite noturno: o vídeo sai a qualquer hora.
        await deposit('1.050,00');

        await menu('Pix');
        await type('Chave Pix ou código copia e cola', 'rafael@vizinho.example.com');
        await filme.click(button('Continuar'));
        await page.getByText('Quem recebe').waitFor();
        await type('Valor em reais', '1.000,00');
        await filme.click(button('Continuar'));
        await page.getByText('Confira antes de enviar').waitFor();
        await filme.pause(1500);
        await filme.click(button('Enviar Pix'));
        await page.getByRole('heading', { name: 'Pix enviado' }).waitFor();
        await filme.click(page.getByRole('link', { name: 'Ver comprovante' }));
        await page.getByText('Identificador fim a fim').waitFor();
        await filme.pause(2200);

        await menu('Empréstimos');
        await type('Quanto você precisa', '1.000,00');
        await filme.click(button('Simular'));
        await page.getByText('Parcela a parcela').waitFor();
        await filme.pause(1800);
        await filme.click(page.getByRole('link', { name: 'Ver contrato pela Tabela Price' }));
        await filme.click(button('Contratar empréstimo'));
        await page.getByText('já estão no seu saldo').waitFor();
        await filme.pause(1800);

        await menu('Transferir');
        await type('Conta com dígito', '000005-1');
        await type('Valor em reais', '1.000,00');
        await filme.click(button('Continuar'));
        await page.getByText('Confira antes de enviar').waitFor();
        await filme.click(button('Confirmar transferência'));
        await page.getByRole('heading', { name: 'Transferência feita' }).waitFor();
        await filme.pause(1200);

        await menu('Conta');
        await type('Avançar dias, de 1 a 60', '50');
        await filme.click(button('Avançar'));
        await page.getByText(/Hoje, no banco, é/).waitFor({ timeout: 120_000 });
        await filme.pause(1500);

        await menu('Dívidas');
        await page.getByText('Total em atraso hoje').waitFor();
        await filme.pause(2000);
        await filme.click(main.getByRole('link', { name: 'Ver acordo do' }).first());
        await page.getByText('Dívida original').first().waitFor();
        await filme.pause(1500);
        await filme.click(button('Ver termos à vista'));
        await page.getByText('O que você está aceitando').waitFor();
        await filme.pause(1200);

        await menu('Conta');
        await deposit('50.000,00');
        await menu('Dívidas');
        await filme.click(main.getByRole('link', { name: 'Proposta' }).first());
        await filme.click(button('Aceitar acordo'));
        await page.getByText('Acordo aceito.').waitFor();
        await filme.pause(2200);

        await menu('Consórcio');
        await filme.click(page.getByRole('link', { name: 'Ver grupo Casa e Reforma', exact: true }));
        await filme.pause(1200);
        await filme.click(button('Entrar no grupo'));
        await page.getByRole('heading', { name: 'Todas as parcelas' }).waitFor();
        await filme.click(page.getByRole('button', { name: /^Pagar parcela/ }).first());
        await page.getByText(/Parcela \d+ paga\./).waitFor();
        await filme.pause(1000);
        await type('Quantas parcelas', '8');
        await filme.pause(1000);
        await filme.click(button('Dar lance'));
        await page.getByText('Lance retido.').waitFor();
        await filme.pause(1200);
        await filme.click(page.getByRole('link', { name: 'Ver o grupo' }));
        await page.getByText('Como a assembleia decide').waitFor();
        await filme.pause(800);
        await filme.click(button('Realizar assembleia'));
        await page.waitForURL('**/assembleias/*', { timeout: 120_000 });
        await page.getByText('Ordem do sorteio').waitFor();
        await filme.pause(3500);

        await menu('Extrato');
        await page.getByRole('heading', { name: 'Extrato', level: 1 }).waitFor();
        await filme.pause(3500);
    },
};
