import type { Page } from '@playwright/test';
import { Passos } from '../../tools/midia/Passos.mjs';
import { expect, Navegador, test } from './apoio/navegador';

// Este arquivo avança o calendário do banco inteiro: o nome começa com "z" para rodar depois de todos os outros.

const OUTSIDE_KEY = 'rafael@vizinho.example.com';
const CAIO = '000005-1';

test.use({ contextOptions: { reducedMotion: 'reduce' } });

/** Roda os passos e confere, na tela onde parou, que nada escapou para o lado. */
async function run(page: Page, ...steps: string[][]): Promise<void> {
    await Passos.run(page, steps);
    // Espera assentar: a tabela que acabou de nascer passa da tela por um quadro. Rolagem que fica reprova.
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), { message: `rolagem para o lado em ${page.url()}` }).toBe(0);
}

async function deposit(page: Page, amount: string): Promise<void> {
    await run(page, ['ir', '/conta'], ['preencher', 'Receber um depósito, em reais', amount], ['clicar', 'Depositar'], ['esperar', `Depósito de R$ ${amount} creditado.`]);
}

async function advance(page: Page, days: string): Promise<void> {
    await run(page, ['ir', '/conta'], ['preencher', 'Avançar dias, de 1 a 60', days], ['clicar', 'Avançar']);
    await expect(page.getByText(/Hoje, no banco, é/)).toBeVisible({ timeout: 120_000 });
}

/** Transfere tudo o que há: sem saldo, o que vence depois fica em atraso. */
async function emptyAccount(page: Page): Promise<void> {
    await page.goto('/conta');
    const available = (await page.getByTestId('available').innerText()).replace(/[^\d,]/g, '');
    await run(
        page,
        ['ir', '/transferir'],
        ['preencher', 'Conta com dígito', CAIO],
        ['preencher', 'Valor em reais', available],
        ['clicar', 'Continuar'],
        ['esperar', 'Confira antes de enviar'],
        ['clicar', 'Confirmar transferência'],
        ['esperar', 'Transferência feita'],
    );
    await page.goto('/conta');
    await expect(page.getByTestId('available')).toContainText('R$ 0,00');
}

for (const person of [
    { width: 375, name: 'Joana Jornada', email: 'jornada375@example.com', document: '31415926590', phone: '11977770375' },
    { width: 1440, name: 'Jonas Jornada', email: 'jornada1440@example.com', document: '27182818205', phone: '11977771440' },
]) {
    test(`a jornada inteira em ${person.width} px`, async ({ page }) => {
        test.setTimeout(240_000);
        await page.setViewportSize({ width: person.width, height: 812 });

        // Registro e abertura da conta.
        await Navegador.register(page, person);
        await run(
            page,
            ['preencher', 'CEP', '01310-100'],
            ['preencher', 'Rua', 'Avenida Paulista'],
            ['preencher', 'Número', '1000'],
            ['preencher', 'Bairro', 'Bela Vista'],
            ['preencher', 'Cidade', 'São Paulo'],
            ['preencher', 'Estado', 'SP'],
        );
        await page.getByRole('checkbox', { name: /aceito abrir a conta/ }).check();
        await run(page, ['clicar', 'Abrir minha conta']);
        await page.waitForURL('**/conta');
        await deposit(page, '80.000,00');
        await page.goto('/pix');
        await Navegador.confirmIdentity(page);
        await page.waitForURL('**/pix');

        // Pix nos dois sentidos e devolução.
        await run(page, ['ir', '/pix/chaves'], ['escolher', 'Chave aleatória'], ['clicar', 'Cadastrar chave']);
        await expect(page.getByText(/Chave [0-9a-f-]{36} cadastrada\./)).toBeVisible();
        await run(
            page,
            ['ir', '/pix'],
            ['preencher', 'Chave Pix ou código copia e cola', OUTSIDE_KEY],
            ['clicar', 'Continuar'],
            ['esperar', 'Quem recebe'],
            ['preencher', 'Valor em reais', '150,00'],
            ['clicar', 'Continuar'],
            ['esperar', 'Confira antes de enviar'],
            ['clicar', 'Enviar Pix'],
            ['esperar', 'Pix enviado'],
        );
        await run(page, ['ir', '/pix/receber'], ['preencher', 'Valor do Pix, em reais', '90,00'], ['clicar', 'Receber de outro banco'], ['esperar', 'Ver comprovante']);
        await run(page, ['ir', '/pix'], ['link', 'Devolver'], ['preencher', 'Valor a devolver, em reais', '40,00'], ['clicar', 'Devolver'], ['esperar', 'Devolução feita']);

        // Consórcio com lance e assembleia. Vem antes de avançar os dias, com o grupo aberto.
        await page.goto('/consorcio');
        await run(page, ['link', 'Ver grupo Casa e Reforma'], ['esperar', 'Como a assembleia decide']);
        const group = page.url();

        // No dia do vencimento ninguém entra no grupo: passa um dia.
        if (!(await page.getByRole('button', { name: 'Entrar no grupo' }).isVisible())) {
            await advance(page, '1');
            await page.goto(group);
        }

        await run(page, ['clicar', 'Entrar no grupo'], ['esperar', 'Todas as parcelas']);
        await Passos.whenReady(page.getByRole('button', { name: /^Pagar parcela/ }).first(), (button) => button.click());
        await run(page, ['esperar', 'paga.'], ['preencher', 'Quantas parcelas', '1'], ['clicar', 'Dar lance'], ['esperar', 'Lance retido.']);
        await run(page, ['ir', group], ['clicar', 'Realizar assembleia']);
        await page.waitForURL('**/assembleias/*', { timeout: 120_000 });
        await expect(page.getByText('Ordem do sorteio')).toBeVisible();

        // Empréstimo com atraso: contrata, fica sem saldo, a parcela vence e é paga com encargos.
        await run(page, ['ir', '/emprestimos'], ['preencher', 'Quanto você precisa', '3.000,00'], ['clicar', 'Simular'], ['esperar', 'Parcela a parcela']);
        await run(page, ['link', 'Ver contrato pela Tabela Price'], ['clicar', 'Contratar empréstimo'], ['esperar', 'já estão no seu saldo']);
        const loan = new URL(page.url()).pathname;
        await emptyAccount(page);
        await advance(page, '40');
        await page.goto(loan);
        await expect(page.getByRole('button', { name: 'Pagar parcela 1' })).toBeVisible();
        await deposit(page, '2.000,00');
        await run(page, ['ir', loan], ['clicar', 'Pagar parcela 1'], ['esperar', 'Parcela 1 paga.'], ['esperar', 'de encargos']);

        // Acordo sobre o atraso seguinte, e a quebra dele por falta de pagamento.
        await emptyAccount(page);
        await advance(page, '31');
        await run(page, ['ir', '/dividas'], ['esperar', 'Total em atraso hoje'], ['link', 'Ver acordo do'], ['clicar', 'Ver termos do parcelado'], ['esperar', 'O que você está aceitando']);
        const agreement = new URL(page.url()).pathname;
        await deposit(page, '3.000,00');
        await run(page, ['ir', agreement], ['clicar', 'Aceitar acordo'], ['esperar', 'Acordo aceito.']);
        await emptyAccount(page);
        await advance(page, '60');
        await page.goto(agreement);
        await expect(page.getByText(/Quebrado em .* não foi paga até/)).toBeVisible();

        await run(page, ['ir', '/extrato']);
        await expect(page.getByRole('heading', { name: 'Extrato', level: 1 })).toBeVisible();
    });
}
