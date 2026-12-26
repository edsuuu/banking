import { execFileSync } from 'node:child_process';
import type { Page } from '@playwright/test';
import { Passos } from '../../tools/midia/Passos.mjs';
import { expect, Navegador, test } from './apoio/navegador';

const OUTSIDE_KEY = 'rafael@vizinho.example.com';
const JOAO = '000001-9';

test.use({ contextOptions: { reducedMotion: 'reduce' } });

/** Roda os passos e confere, na tela onde parou, que nada escapou para o lado. */
async function run(page: Page, ...steps: string[][]): Promise<void> {
    await Passos.run(page, steps);
    // Espera assentar: a tabela que acabou de nascer passa da tela por um quadro. Rolagem que fica reprova.
    await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), { message: `rolagem para o lado em ${page.url()}` }).toBe(0);
}

/** A foto da tela inteira vai para o artefato do CI, para alguém olhar. */
async function photo(page: Page, name: string): Promise<void> {
    await page.waitForLoadState('networkidle');
    await page.screenshot({ path: `test-results/telas/${page.viewportSize()?.width}/${name}.png`, fullPage: true });
}

/** O comando de quem cuida do banco, no banco que o navegador acabou de usar. */
function auditBank(): string {
    return execFileSync('php', ['artisan', 'bank:audit'], { encoding: 'utf8', env: { ...process.env, DB_CONNECTION: 'sqlite', DB_DATABASE: `${process.env.BANKING_E2E}/e2e.sqlite`, DB_URL: '' } });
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
        ['preencher', 'Conta com dígito', JOAO],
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
    { width: 768, name: 'Janete Jornada', email: 'jornada768@example.com', document: '16180339805', phone: '11977770768' },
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
        await photo(page, '01-conta');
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
        await photo(page, '02-pix-enviado');
        await run(page, ['ir', '/pix/receber'], ['preencher', 'Valor do Pix, em reais', '90,00'], ['clicar', 'Receber de outro banco'], ['esperar', 'Ver comprovante']);
        await run(page, ['ir', '/pix'], ['link', 'Devolver'], ['preencher', 'Valor a devolver, em reais', '40,00'], ['clicar', 'Devolver'], ['esperar', 'Devolução feita']);
        await photo(page, '03-pix-devolvido');

        // Saque: a pessoa pede, e o simulador, no papel do banco, recusa um e liquida o outro.
        await page.goto('/withdrawals');
        await Navegador.addBankAccount(page, person.name);
        const before = await page.getByTestId('available').innerText();

        for (const [outcome, status] of [['Recusar', 'Recusado pelo banco de destino'], ['Liquidar', 'Concluído']]) {
            await page.getByRole('button', { name: 'Novo Saque' }).first().click();
            const modal = page.getByRole('dialog');
            await modal.getByLabel('Valor do Saque').pressSequentially('100,00');
            await modal.getByRole('button', { name: 'Solicitar Saque' }).click();
            await expect(modal).toBeHidden();
            await expect(page.getByTestId('available')).not.toHaveText(before);
            await photo(page, `04-saque-antes-de-${outcome.toLowerCase()}`);
            await run(page, ['clicar', outcome], ['esperar', status]);
        }

        await photo(page, '05-saques-decididos');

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
        await photo(page, '06-consorcio-lance');
        await run(page, ['ir', group], ['clicar', 'Realizar assembleia']);
        await page.waitForURL('**/assembleias/*', { timeout: 120_000 });
        await expect(page.getByText('Ordem do sorteio')).toBeVisible();
        await photo(page, '07-consorcio-assembleia');

        // Empréstimo com atraso: contrata, fica sem saldo, a parcela vence e é paga com encargos.
        await run(page, ['ir', '/emprestimos'], ['preencher', 'Quanto você precisa', '3.000,00'], ['clicar', 'Simular'], ['esperar', 'Parcela a parcela']);
        await run(page, ['link', 'Ver contrato pela Tabela Price'], ['clicar', 'Contratar empréstimo'], ['esperar', 'já estão no seu saldo']);
        const loan = new URL(page.url()).pathname;
        await photo(page, '08-emprestimo-contratado');
        await emptyAccount(page);
        await advance(page, '40');
        await page.goto(loan);
        await expect(page.getByRole('button', { name: 'Pagar parcela 1' })).toBeVisible();
        await photo(page, '09-emprestimo-atrasado');
        await deposit(page, '2.000,00');
        await run(page, ['ir', loan], ['clicar', 'Pagar parcela 1'], ['esperar', 'Parcela 1 paga.'], ['esperar', 'de encargos']);

        // Acordo sobre o atraso seguinte, e a quebra dele por falta de pagamento.
        await emptyAccount(page);
        await advance(page, '31');
        await run(page, ['ir', '/dividas'], ['esperar', 'Total em atraso hoje'], ['link', 'Ver acordo do'], ['clicar', 'Ver termos do parcelado'], ['esperar', 'O que você está aceitando']);
        const agreement = new URL(page.url()).pathname;
        await deposit(page, '3.000,00');
        await run(page, ['ir', agreement], ['clicar', 'Aceitar acordo'], ['esperar', 'Acordo aceito.']);
        await photo(page, '10-acordo-aceito');
        await emptyAccount(page);
        await advance(page, '60');
        await page.goto(agreement);
        await expect(page.getByText(/Quebrado em .* não foi paga até/)).toBeVisible();
        await photo(page, '11-acordo-quebrado');

        await run(page, ['ir', '/extrato']);
        await expect(page.getByRole('heading', { name: 'Extrato', level: 1 })).toBeVisible();
        await photo(page, '12-extrato');

        expect(auditBank()).toContain('O livro-caixa fecha.');
    });
}
