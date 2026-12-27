import type { Page } from '@playwright/test';
import { Jornada } from './apoio/jornada';
import { expect, Navegador, test } from './apoio/navegador';

const OPERATOR = 'operadora@example.com';
const SHOP = 'Loja do Bairro';
const NOTE = 'Titular ligou e pediu conferência do cadastro.';
const STORY = 'A cadeira era para chegar na terça e a loja não atende mais.';

test.use({ contextOptions: { reducedMotion: 'reduce' } });

async function enter(page: Page, email: string): Promise<void> {
    await page.context().clearCookies();
    await Navegador.login(page, email);
    await page.waitForURL(/\/(conta|operador)$/);
    await page.goto('/user/confirm-password');
    await Navegador.confirmIdentity(page);
    await page.waitForURL(/\/(conta|operador)$/);
}

async function openAccount(page: Page, holder: string): Promise<void> {
    await Jornada.run(page, ['ir', '/operador/contas'], ['preencher', 'Nome, e-mail, documento ou número da conta', holder], ['link', holder]);
    await expect(page.getByRole('heading', { level: 1, name: holder })).toBeVisible();
}

const refund = (page: Page, kind: string) => page.getByRole('row').filter({ hasText: kind });

for (const person of [
    { width: 375, name: 'Vilma Percurso', email: 'percurso375@example.com', document: '17320537583', phone: '11977760375', isWon: true },
    { width: 768, name: 'Valter Percurso', email: 'percurso768@example.com', document: '17320576805', phone: '11977760768', isWon: false },
    { width: 1440, name: 'Violeta Percurso', email: 'percurso1440@example.com', document: '17320514451', phone: '11977761440', isWon: true },
]) {
    test(`cartão, golpe, contestação e operação, dos dois lados do balcão, em ${person.width} px`, async ({ page }) => {
        test.setTimeout(240_000);
        await Jornada.start(page, person, '5.000,00');

        // Compra, compra cancelada e estorno de parte.
        await Jornada.run(page, ['ir', '/cartao'], ['clicar', 'Pedir cartão'], ['esperar', 'Nenhuma compra ainda']);
        await Jornada.run(page, ['preencher', 'Loja', 'Hotel Beira-Mar'], ['preencher', 'Valor da compra, em reais', '90,00'], ['clicar', 'Passar no cartão'], ['clicar', 'Cancelar compra em Hotel Beira-Mar'], ['esperar', 'Compra cancelada. O limite voltou']);
        await Jornada.run(page, ['preencher', 'Loja', SHOP], ['preencher', 'Valor da compra, em reais', '400,00'], ['clicar', 'Passar no cartão'], ['clicar', `Confirmar compra em ${SHOP}`], ['esperar', `${SHOP} já está na fatura`]);
        await page.getByLabel('Compra, e quanto falta estornar').selectOption({ index: 1 });
        await Jornada.run(page, ['preencher', 'Valor do estorno, em reais', '150,00'], ['clicar', 'Estornar'], ['esperar', 'Estorno de R$ 150,00 feito']);
        await expect(page.getByTestId('open-invoice')).toHaveText('R$ 250,00');
        await Jornada.photo(page, 'v2-01-cartao');

        // Contesta o que resta da compra: R$ 250,00.
        await Jornada.run(page, ['link', `Contestar, compra em ${SHOP}`], ['esperar', 'Por que você contesta?'], ['clicar', 'Continuar'], ['esperar', 'Escolha o motivo.']);
        await Jornada.photo(page, 'v2-02-contestar-motivo');
        await Jornada.run(page, ['escolher', 'Não recebi o que comprei'], ['clicar', 'Continuar'], ['esperar', 'Quanto, e o que houve']);
        await expect(page.getByRole('heading', { name: 'Quanto, e o que houve' })).toBeFocused();
        await expect(page.getByLabel('Valor contestado, em reais')).toHaveValue('250,00');
        await Jornada.run(page, ['preencher', 'Relato (se quiser)', STORY], ['clicar', 'Continuar'], ['esperar', 'Confira antes de contestar']);
        await Jornada.photo(page, 'v2-03-contestar-conferencia');
        await page.getByRole('button', { name: 'Contestar esta compra' }).dblclick();
        await expect(page.getByRole('heading', { name: 'Em análise' })).toBeFocused();
        await expect(page.getByTestId('protocol')).toHaveText(/^CTC-\d{6}-[A-Z]{6}$/);
        await Jornada.photo(page, 'v2-04-contestar-protocolo');
        await page.goto('/cartao');
        await expect(page.getByTestId('open-invoice')).toHaveText('R$ 0,00');

        // Cai num golpe por Pix e contesta pelo comprovante.
        await page.goto('/pix');
        await Navegador.confirmIdentity(page);
        await page.waitForURL('**/pix');
        await Jornada.run(page, ['preencher', 'Chave Pix ou código copia e cola', 'feira@example.com'], ['clicar', 'Continuar'], ['esperar', 'Quem recebe'], ['preencher', 'Valor em reais', '120,00'], ['clicar', 'Continuar'], ['clicar', 'Enviar Pix'], ['esperar', 'Pix enviado']);
        await Jornada.run(page, ['ir', '/extrato'], ['linha', '120,00'], ['esperar', 'Identificador fim a fim'], ['link', 'Contestar por golpe'], ['escolher', 'Golpe'], ['clicar', 'Continuar'], ['esperar', 'Conte como foi'], ['clicar', 'Continuar'], ['esperar', 'Confira antes de contestar'], ['clicar', 'Contestar este Pix'], ['esperar', 'Resposta do banco até']);

        await Jornada.run(page, ['ir', '/reembolsos']);
        await expect(page.getByRole('main').getByRole('row')).toHaveCount(5);
        await expect(refund(page, 'Compra cancelada')).toContainText('Limite devolvido');
        await expect(refund(page, 'Estorno de compra')).toContainText('R$ 150,00');
        await expect(refund(page, 'Contestação de compra')).toContainText('Crédito provisório');
        await expect(refund(page, 'Pix contestado por golpe')).toContainText('Em análise');
        await Jornada.photo(page, 'v2-05-reembolsos');

        // Do outro lado: o operador decide os dois casos, bloqueia a conta e confere os livros.
        await enter(page, OPERATOR);
        await Jornada.photo(page, 'v2-06-painel');
        await Jornada.run(page, ['ir', '/operador/contestacoes/cartao'], ['clicar', `Analisar contestação de ${person.name}`], ['esperar', STORY]);
        await Jornada.photo(page, 'v2-07-operador-compra-contestada');
        await Jornada.run(
            page,
            ['preencher', 'Motivo da decisão', person.isWon ? 'A loja não provou a entrega.' : 'A loja mandou o comprovante de entrega.'],
            ['clicar', person.isWon ? 'Decidir a favor do cliente' : 'Decidir contra o cliente'],
            ['esperar', person.isWon ? 'Decidida a favor do cliente' : 'Decidida contra o cliente'],
        );
        await Jornada.run(page, ['ir', '/operador/contestacoes'], ['clicar', `Analisar contestação de ${person.name}`], ['preencher', 'Motivo da decisão', 'Relato confere com outros atendimentos.'], ['clicar', 'Aceitar e devolver R$ 120,00'], ['esperar', 'Contestação aceita']);
        await openAccount(page, person.name);
        await Jornada.run(page, ['escolher', 'Bloqueio de saída'], ['preencher', 'Motivo da decisão', NOTE], ['clicar', 'Bloquear conta'], ['esperar', 'Conta bloqueada. A pessoa já vê o aviso']);
        await Jornada.photo(page, 'v2-08-conta-bloqueada');
        await Jornada.run(page, ['ir', '/operador/saude'], ['clicar', 'Conferir agora'], ['esperar', 'Tudo fecha']);
        await Jornada.photo(page, 'v2-09-saude');

        // A pessoa vê o bloqueio e o desfecho, sem o motivo que o operador escreveu.
        await enter(page, person.email);
        await expect(page.getByText('Bloqueio de saída desde')).toBeVisible();
        await expect(page.getByText(NOTE)).toHaveCount(0);
        await expect(page.getByTestId('available')).toHaveText('R$ 5.000,00');
        await Jornada.photo(page, 'v2-10-conta-com-aviso');
        await Jornada.run(page, ['ir', '/reembolsos']);
        await expect(refund(page, 'Contestação de compra')).toContainText(person.isWon ? 'Aceita, crédito definitivo' : 'Não aceita, crédito desfeito');
        await expect(refund(page, 'Pix contestado por golpe')).toContainText('Aceita, valor devolvido');
        await Jornada.photo(page, 'v2-11-reembolsos-decididos');
        await page.goto('/cartao');
        await expect(page.getByTestId('open-invoice')).toHaveText(person.isWon ? 'R$ 0,00' : 'R$ 250,00');
        await Jornada.run(page, ['link', 'Ver linhas'], ['esperar', 'Crédito provisório de']);
        await Jornada.photo(page, 'v2-12-fatura');

        await enter(page, OPERATOR);
        await openAccount(page, person.name);
        await Jornada.run(page, ['preencher', 'Motivo para desbloquear', 'Cadastro conferido com a pessoa.'], ['clicar', 'Desbloquear'], ['esperar', 'Bloqueio encerrado. O que ele separava voltou']);

        const audit = Jornada.auditBank();
        expect(audit).toMatch(/[1-9]\d* lançamentos conferidos\. O livro-caixa fecha\./);
        expect(audit).toContain('A trilha fecha.');
    });
}
