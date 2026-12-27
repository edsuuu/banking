import { DatabaseSync } from 'node:sqlite';
import type { Page } from '@playwright/test';
import { Contraste } from './apoio/contraste';
import { Jornada } from './apoio/jornada';
import { expect, Navegador, test } from './apoio/navegador';

const OPERATOR = 'operadora@example.com';
const IRIS = 'emconferencia@example.com';
const JOEL = 'analisepix@example.com';
const NINA = 'contestou@example.com';
const RENOVATION = 'contestada@example.com';
const RENOVATION_NUMBER = '000101-5';
const PRIZES_NUMBER = '000102-3';
const JOEL_NUMBER = '000098-1';
const NOTE = 'Titular atendeu a ligação e confirmou o pedido.';
const INSIDE = /pontos|fora do hábito|Primeiro envio|triagem/i;

async function enter(page: Page, email: string, path: string): Promise<void> {
    await page.context().clearCookies();
    await Navegador.login(page, email);
    await page.waitForURL(/\/(conta|operador)$/);
    await page.goto('/user/confirm-password');
    await Navegador.confirmIdentity(page);
    await page.waitForURL(/\/(conta|operador)$/);
    await page.goto(path);
}

async function transfer(page: Page, number: string, amount: string): Promise<void> {
    await page.goto('/transferir');
    await page.getByLabel('Conta com dígito').fill(number);
    await page.getByLabel('Valor em reais').pressSequentially(amount);
    await page.getByRole('button', { name: 'Continuar' }).click();
    await page.getByRole('button', { name: 'Confirmar transferência' }).dblclick();
}

async function check(page: Page, name: string): Promise<void> {
    for (const width of [375, 768, 1440]) {
        await page.setViewportSize({ width, height: 812 });
        await page.waitForLoadState('networkidle');
        expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), `${name} em ${width} px`).toBe(0);
        expect(await Contraste.failures(page), `${name} em ${width} px`).toEqual([]);
    }
}

async function photos(page: Page, name: string): Promise<void> {
    await check(page, name);

    for (const width of [375, 1440]) {
        await page.setViewportSize({ width, height: 812 });
        await Jornada.photo(page, name);
    }
}

async function openReceipt(page: Page, amount: string): Promise<void> {
    await page.goto('/extrato');
    await page.getByRole('row').filter({ hasText: `− ${amount}` }).getByRole('link').click();
    await expect(page.getByText('Identificador fim a fim')).toBeVisible();
}

test('a transferência fica em conferência, o operador aprova e ela chega uma vez', async ({ page }) => {
    await enter(page, JOEL, '/conta');
    await transfer(page, RENOVATION_NUMBER, '2.500,00');
    await expect(page.getByRole('heading', { name: 'Em conferência' })).toBeFocused();
    await expect(page.getByRole('main')).not.toContainText(INSIDE);
    await check(page, 'transferência em conferência');
    await page.getByRole('link', { name: 'Ver na conta' }).click();
    await expect(page.getByTestId('available')).toHaveText('R$ 17.500,00');
    await expect(page.getByRole('main')).toContainText('em conferência');
    await expect(page.getByRole('main')).not.toContainText(INSIDE);
    await check(page, 'conta com valor em conferência');

    await enter(page, OPERATOR, '/operador/analises');
    await page.getByRole('button', { name: 'Analisar Transferência de Joel Antunes' }).click();
    await page.getByLabel('Motivo da decisão').fill('curto');
    await page.getByRole('button', { name: 'Aprovar e enviar' }).click();
    await expect(page.getByText('pelo menos 10')).toBeVisible();
    await check(page, 'análise aberta');
    await page.getByLabel('Motivo da decisão').fill(NOTE);
    await page.getByRole('button', { name: 'Aprovar e enviar' }).click();
    await expect(page.getByText('Operação aprovada')).toBeVisible();
    await expect(page.getByText('Joel Antunes')).toHaveCount(0);

    await enter(page, JOEL, '/extrato');
    await expect(page.getByRole('row').filter({ hasText: 'Transferência para Casa Nova Reformas Ltda' })).toHaveCount(1);
    await page.goto('/conta');
    await expect(page.getByTestId('available')).toHaveText('R$ 17.500,00');
});

test('o operador rejeita, o valor volta, e o destino com golpe aceito é recusado sem dizer por quê', async ({ page }) => {
    await enter(page, OPERATOR, '/operador');
    await page.getByRole('main').getByRole('link', { name: 'Abrir a fila de operações em conferência' }).click();
    await page.getByRole('button', { name: 'Analisar Transferência de Íris Falcão' }).click();
    await page.getByLabel('Motivo da decisão').fill('A titular disse que não pediu esta transferência.');
    await page.getByRole('button', { name: 'Rejeitar e devolver' }).click();
    await expect(page.getByText('Operação rejeitada')).toBeVisible();
    await expect(page.getByText('Nenhuma operação em conferência')).toBeVisible();

    await enter(page, IRIS, '/conta');
    await expect(page.getByTestId('available')).toHaveText('R$ 20.000,00');
    await transfer(page, PRIZES_NUMBER, '10,00');
    await expect(page.getByText('Não foi possível concluir esta operação.')).toBeVisible();
    await expect(page.getByRole('main')).not.toContainText(INSIDE);
    await page.goto('/conta');
    await expect(page.getByTestId('available')).toHaveText('R$ 20.000,00');
});

test('o Pix fica em conferência', async ({ page }) => {
    await enter(page, JOEL, '/pix');
    await page.getByLabel('Chave Pix ou código copia e cola').fill(RENOVATION);
    await page.getByRole('button', { name: 'Continuar' }).click();
    await page.getByLabel('Valor em reais').pressSequentially('2.500,00');
    await page.getByRole('button', { name: 'Continuar' }).click();
    await page.getByRole('button', { name: 'Enviar Pix' }).dblclick();
    await expect(page.getByRole('heading', { name: 'Em conferência' })).toBeFocused();
    await expect(page.getByRole('main')).not.toContainText(INSIDE);
    await check(page, 'Pix em conferência');
});

test('contesta o Pix pelo comprovante, quem recebeu vê só o bloqueio, e aceitar devolve', async ({ page }) => {
    const story = 'Pediram um segundo sinal e sumiram.';

    await enter(page, NINA, '/conta');
    await openReceipt(page, '300,00');
    await page.getByRole('link', { name: 'Contestar por golpe' }).click();
    await check(page, 'situação');
    await page.getByRole('button', { name: 'Continuar' }).click();
    await expect(page.getByText('Escolha o que aconteceu.')).toBeVisible();
    await page.getByLabel('Golpe', { exact: true }).check();
    await page.getByRole('button', { name: 'Continuar' }).click();
    await expect(page.getByRole('heading', { name: 'Conte como foi' })).toBeFocused();
    await page.getByLabel('Relato (se quiser)').fill(story);
    await check(page, 'relato');
    await page.getByRole('button', { name: 'Continuar' }).click();
    await expect(page.getByRole('heading', { name: 'Confira antes de contestar' })).toBeFocused();
    await check(page, 'conferência da contestação');
    await page.getByRole('button', { name: 'Contestar este Pix' }).dblclick();
    await expect(page.getByRole('heading', { name: 'Em análise' })).toBeFocused();
    const protocol = await page.getByText(/^MED-\d{6}-[A-Z0-9]{6}$/).innerText();
    await check(page, 'protocolo');

    await enter(page, RENOVATION, '/conta');
    await expect(page.getByRole('main')).toContainText('contestação de um Pix que você recebeu');
    await expect(page.getByRole('main')).not.toContainText(story);
    await expect(page.getByRole('main')).not.toContainText(protocol);
    await check(page, 'conta de quem recebeu');

    await enter(page, OPERATOR, '/operador/contestacoes');
    await page.getByRole('listitem').filter({ hasText: 'R$ 300,00' }).getByRole('button', { name: /^Analisar/ }).click();
    await expect(page.getByText(story)).toBeVisible();
    await check(page, 'contestação aberta');
    await page.getByLabel('Motivo da decisão').fill('Relato confere com outros dois atendimentos.');
    await page.getByRole('button', { name: 'Aceitar e devolver R$ 300,00' }).click();
    await expect(page.getByText('Contestação aceita')).toBeVisible();

    await enter(page, NINA, '/conta');
    await openReceipt(page, '300,00');
    await page.getByRole('link', { name: 'Ver a contestação' }).click();
    await expect(page.getByText('Voltou para você')).toBeVisible();
    await expect(page.getByText(protocol)).toBeVisible();
});

test('quem contestou desiste, e a conta de quem recebeu é liberada', async ({ page }) => {
    page.on('dialog', (dialog) => dialog.accept());
    await enter(page, NINA, '/conta');
    await openReceipt(page, '900,00');
    await page.getByRole('link', { name: 'Ver a contestação' }).click();
    await page.getByRole('button', { name: 'Desistir da contestação' }).click();
    await expect(page.getByRole('heading', { name: 'Cancelada por quem pagou' })).toBeVisible();

    await enter(page, RENOVATION, '/conta');
    await expect(page.getByText('contestação de um Pix que você recebeu')).toHaveCount(0);
});

test('quem recebeu o golpe tentou mandar tudo embora: aceitar espera a análise, e o valor volta para quem pagou', async ({ page }) => {
    await enter(page, RENOVATION, '/conta');
    await Jornada.deposit(page, '1.000,00');
    await transfer(page, JOEL_NUMBER, '2.400,00');
    await expect(page.getByRole('heading', { name: 'Em conferência' })).toBeFocused();

    await enter(page, NINA, '/conta');
    await openReceipt(page, '300,00');
    await Jornada.run(page, ['link', 'Contestar por golpe'], ['escolher', 'Golpe'], ['clicar', 'Continuar'], ['esperar', 'Conte como foi'], ['clicar', 'Continuar'], ['esperar', 'Confira antes de contestar'], ['clicar', 'Contestar este Pix'], ['esperar', 'Em análise']);

    await enter(page, OPERATOR, '/operador/contestacoes');
    await page.getByRole('listitem').filter({ hasText: 'R$ 300,00' }).getByRole('button', { name: /^Analisar/ }).click();
    await expect(page.getByText('Quem recebeu tem uma operação em conferência.')).toBeVisible();
    await expect(page.getByText('Retido fora deste caso')).toBeVisible();
    await photos(page, 'v2-10-contestacao-espera-analise');
    await page.getByLabel('Motivo da decisão').fill(NOTE);
    await page.getByRole('button', { name: 'Aceitar e devolver R$ 0,00' }).click();
    await expect(page.getByText('Decida essa operação antes de aceitar.')).toBeVisible();

    await page.getByRole('main').getByRole('link', { name: 'Análises' }).click();
    await page.getByRole('button', { name: 'Analisar Transferência de Casa Nova Reformas Ltda' }).click();
    await page.getByLabel('Motivo da decisão').fill(NOTE);
    await page.getByRole('button', { name: 'Rejeitar e devolver' }).click();
    await expect(page.getByText('Operação rejeitada')).toBeVisible();

    await page.goto('/operador/contestacoes');
    await page.getByRole('listitem').filter({ hasText: 'R$ 300,00' }).getByRole('button', { name: /^Analisar/ }).click();
    await page.getByLabel('Motivo da decisão').fill(NOTE);
    await page.getByRole('button', { name: 'Aceitar e devolver R$ 300,00' }).click();
    await expect(page.getByText('Contestação aceita')).toBeVisible();
});

test('o operador que é parte do caso não lê a investigação', async ({ page }) => {
    const bank = new DatabaseSync(`${process.env.BANKING_E2E}/e2e.sqlite`);
    bank.prepare("update users set role = 'operator' where email = ?").run(RENOVATION);
    bank.close();
    // Só a linha do caso dela: as outras ela lê como qualquer operador.
    const own = page.getByRole('listitem').filter({ hasText: 'Sua conta é parte' });

    await enter(page, RENOVATION, '/operador/contestacoes');
    await page.getByRole('button', { name: 'Analisar contestação de Nina Couto' }).click();
    await expect(page.getByText('Você faz parte deste caso.')).toBeVisible();
    await expect(own).not.toContainText(/Disseram que a obra|MED-|Fui obrigado|Já separado/);
    await photos(page, 'v2-11-contestacao-do-proprio-operador');

    await page.goto('/operador/analises');
    await page.getByRole('button', { name: 'Analisar Transferência de Íris Falcão' }).click();
    await expect(page.getByText('Você faz parte deste caso.')).toBeVisible();
    await expect(own).not.toContainText(INSIDE);
    await photos(page, 'v2-12-analise-do-proprio-operador');

    await page.goto('/operador/auditoria');
    await page.locator('summary').filter({ hasText: 'Não mostrado' }).first().click();
    await expect(page.getByText('a sua conta é parte deste evento').first()).toBeVisible();
    await photos(page, 'v2-13-auditoria-do-proprio-operador');

    await page.goto('/operador/contas');
    await page.getByLabel('Nome, e-mail, documento ou número da conta').fill(RENOVATION);
    await page.getByRole('link', { name: /Casa Nova Reformas/ }).click();
    await expect(page.getByText('Esta conta é sua.')).toBeVisible();
    await expect(page.getByText('Eventos não mostrados')).toBeVisible();
    await expect(page.getByRole('main')).not.toContainText(/Nota interna|MED-|Olga/);
    await photos(page, 'v2-14-conta-do-proprio-operador');
});
