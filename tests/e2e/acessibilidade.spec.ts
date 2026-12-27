import { execFileSync } from 'node:child_process';
import AxeBuilder from '@axe-core/playwright';
import type { Page } from '@playwright/test';
import { expect, Navegador, test } from './apoio/navegador';

const WIDTHS = [375, 1440];

type Route = { uri: string; middleware: string[] };

// Endereços com conta aberta ou da operação já conferidos. A última prova compara com as rotas do Laravel: tela nova sem conferência reprova.
const seen = new Set<string>();

async function audit(page: Page, label: string, ignored: string[] = []): Promise<void> {
    for (const width of WIDTHS) {
        await page.setViewportSize({ width, height: 812 });
        await page.waitForLoadState('networkidle');
        // A entrada da página anima a opacidade: medir no meio daria contraste falso. Animação cancelada também acabou.
        await page.evaluate(() => Promise.allSettled(document.getAnimations().filter((animation) => animation.effect?.getTiming().iterations !== Infinity).map((animation) => animation.finished)));
        // "region" não é regra da WCAG e acusa o nome de quem entrou, no rodapé do menu lateral (docs/decisoes/T7.md).
        const { violations } = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'best-practice']).disableRules(['region', ...ignored]).analyze();

        expect(
            violations.map((violation) => `${violation.id}: ${violation.nodes.map((node) => node.target.join(' ')).slice(0, 3).join(' | ')}`),
            `${label} em ${width} px`,
        ).toEqual([]);
    }
}

async function visit(page: Page, path: string): Promise<void> {
    const response = await page.goto(path);
    expect(response?.status(), path).toBe(200);
    expect(page.url(), path).toContain(path);
    seen.add(new URL(page.url()).pathname.replace(/\d+/g, '{id}'));
    await audit(page, path);
}

/** Segue o primeiro link da tela que aponta para um endereço com identificador. */
async function follow(page: Page, from: string, selector: string): Promise<void> {
    await page.goto(from);
    const href = await page.getByRole('main').locator(selector).first().getAttribute('href');
    await visit(page, new URL(href!).pathname);
}

async function enter(page: Page, email: string): Promise<void> {
    await page.context().clearCookies();
    await Navegador.login(page, email);
    await page.waitForURL('**/conta');
}

async function confirm(page: Page, path: string): Promise<void> {
    await page.goto(path);
    await Navegador.confirmIdentity(page);
    await page.waitForURL(`**${path}`);
}

test('telas de visitante e da abertura de conta', async ({ page }) => {
    for (const path of ['/', '/login', '/register', '/design-system']) {
        await visit(page, path);
    }

    await Navegador.login(page, 'nova@example.com');
    await page.waitForURL('**/conta/abrir');
    await audit(page, '/conta/abrir');
});

test('conta, extrato, comprovante, transferência, saques e parâmetros, com a confirmação e os modais', async ({ page }) => {
    await enter(page, 'cheia@example.com');

    for (const path of ['/conta', '/extrato', '/parametros']) {
        await visit(page, path);
    }

    await follow(page, '/extrato', 'a[href*="/comprovante/"]');

    await page.goto('/transferir');
    await page.waitForURL('**/user/confirm-password');
    await audit(page, 'confirmação de identidade');
    await confirm(page, '/transferir');
    await visit(page, '/transferir');
    await page.getByLabel('Conta com dígito').fill('1-9');
    await page.getByLabel('Valor em reais').pressSequentially('10,00');
    await page.getByRole('button', { name: 'Continuar' }).click();
    await expect(page.getByRole('heading', { name: 'Confira antes de enviar' })).toBeVisible();
    await audit(page, 'conferência da transferência');

    await visit(page, '/withdrawals');
    await page.getByRole('button', { name: 'Cadastrar Conta' }).first().click();
    await expect(page.getByRole('dialog').getByRole('button', { name: 'Salvar Conta' })).toBeVisible();
    // O cabeçalho da folha do modal conta como segundo "banner". Regra de boa prática, em componente congelado.
    await audit(page, 'modal da conta bancária', ['landmark-no-duplicate-banner', 'landmark-unique']);
});

test('Pix, chaves, cobrança, limites e devolução', async ({ page }) => {
    await enter(page, 'teo@example.com');
    await confirm(page, '/pix');

    for (const path of ['/pix', '/pix/receber', '/pix/chaves', '/pix/limites']) {
        await visit(page, path);
    }

    await follow(page, '/pix', 'a[href*="/pix/devolver/"]');
});

test('Pix contestado, por quem pagou e por quem recebeu, e o que está em conferência', async ({ page }) => {
    await enter(page, 'contestou@example.com');
    await confirm(page, '/pix');

    for (const amount of ['300,00', '900,00']) {
        await page.goto('/extrato');
        await page.getByRole('row').filter({ hasText: `− ${amount}` }).getByRole('link').click();
        await page.waitForURL('**/comprovante/*');
        await follow(page, new URL(page.url()).pathname, 'a[href*="/pix/contestar/"]');
    }

    for (const email of ['contestada@example.com', 'emconferencia@example.com']) {
        await enter(page, email);
        await audit(page, `conta de ${email}`);
    }
});

test('empréstimos, dívidas e acordos', async ({ page }) => {
    await enter(page, 'atraso@example.com');
    await visit(page, '/emprestimos');
    await follow(page, '/emprestimos', 'a[href*="/emprestimos/"]:not([href*="contratar"])');
    await confirm(page, '/pix');
    await visit(page, '/emprestimos/contratar?sistema=price&valor=1000000&parcelas=12');

    await enter(page, 'renegocia@example.com');
    await visit(page, '/dividas');
    await follow(page, '/dividas', 'a[href*="/proposta"]');

    for (const email of ['acordo@example.com', 'quebrado@example.com']) {
        await enter(page, email);
        await follow(page, '/dividas', 'a[href*="/dividas/acordos/"]');
    }
});

test('cartão e fatura: sem cartão, em uso, vencida e com crédito', async ({ page }) => {
    await enter(page, 'vazia@example.com');
    await visit(page, '/cartao');

    for (const email of ['cartao@example.com', 'faturavencida@example.com', 'creditocartao@example.com']) {
        await enter(page, email);
        await visit(page, '/cartao');
        await follow(page, '/cartao', 'a[href*="/cartao/faturas/"]');
    }
});

test('cancelar compra: depois da loja, com o motivo, e antes dela', async ({ page }) => {
    await enter(page, 'cartao@example.com');
    await page.goto('/cartao');
    page.on('dialog', (dialog) => dialog.accept());
    // A loja confirma em outra aba: quem cancela depois lê por quê.
    const store = await page.context().newPage();
    await store.goto('/cartao');
    await store.getByRole('button', { name: 'Confirmar compra em Hotel Beira-Mar' }).click();
    await expect(store.getByText('Hotel Beira-Mar já está na fatura')).toBeVisible();
    await page.getByRole('button', { name: 'Cancelar compra, Hotel Beira-Mar' }).click();
    await expect(page.getByRole('alert')).toContainText('já foi confirmada pela loja');
    await audit(page, 'cancelar compra que a loja já confirmou');

    await store.getByLabel('Loja', { exact: true }).fill('Banca Central');
    await store.getByLabel('Valor da compra, em reais').pressSequentially('10,00');
    await store.getByRole('button', { name: 'Passar no cartão' }).click();
    await expect(store.getByText('Compra autorizada: R$ 10,00')).toBeVisible();
    await page.reload();
    await page.getByRole('button', { name: 'Cancelar compra, Banca Central' }).click();
    await expect(page.getByText('Compra em Banca Central cancelada')).toBeVisible();
    await audit(page, 'compra cancelada pelo cliente');
});

test('compra contestada, em análise e passo a passo, e reembolsos com e sem linhas', async ({ page }) => {
    await enter(page, 'vazia@example.com');
    await visit(page, '/reembolsos');

    await enter(page, 'reembolsos@example.com');
    await visit(page, '/reembolsos');
    await page.goto('/cartao');
    await page.getByRole('link', { name: 'Ver a contestação, compra em Móveis do Bairro' }).click();
    await expect(page.getByRole('heading', { name: 'Em análise' })).toBeVisible();
    await visit(page, new URL(page.url()).pathname);

    await page.goto('/cartao');
    await page.getByRole('link', { name: 'Contestar, compra em Livraria Aurora' }).click();
    await page.getByRole('button', { name: 'Continuar' }).click();
    await expect(page.getByText('Escolha o motivo.')).toBeVisible();
    await audit(page, 'motivo da contestação de compra, com erro');
    await page.getByLabel('Fui cobrado em dobro').check();
    await page.getByRole('button', { name: 'Continuar' }).click();
    await expect(page.getByRole('heading', { name: 'Quanto, e o que houve' })).toBeFocused();
    await audit(page, 'valor e relato da contestação de compra');
    await page.getByRole('button', { name: 'Continuar' }).click();
    await expect(page.getByRole('heading', { name: 'Confira antes de contestar' })).toBeFocused();
    await audit(page, 'conferência da contestação de compra');
});

test('consórcio: grupos, cota e ata da assembleia', async ({ page }) => {
    await enter(page, 'consorcio@example.com');
    await visit(page, '/consorcio');
    await follow(page, '/consorcio', 'a[href*="/consorcio/grupos/"]');
    await follow(page, '/consorcio', 'a[href*="/consorcio/cotas/"]');

    await enter(page, 'encerrada@example.com');
    await page.goto('/consorcio');
    await follow(page, '/consorcio', 'a[href*="/consorcio/cotas/"]');
    const group = await page.getByRole('main').locator('a[href*="/consorcio/grupos/"]').first().getAttribute('href');
    await follow(page, new URL(group!).pathname, 'a[href*="/assembleias/"]');
});

test('operação: painel, contas, conta, filas e auditoria, e o aviso para quem está bloqueado', async ({ page }) => {
    await Navegador.login(page, 'operadora@example.com');
    await page.waitForURL('**/operador');

    for (const path of ['/operador', '/operador/contas', '/operador/saude', '/operador/auditoria']) {
        await visit(page, path);
    }

    await page.locator('summary', { hasText: 'Conta bloqueada' }).first().click();
    await audit(page, 'evento aberto');
    await page.goto('/user/confirm-password');
    await Navegador.confirmIdentity(page);
    await page.waitForURL('**/operador');

    for (const path of ['/operador/analises', '/operador/contestacoes', '/operador/contestacoes/cartao']) {
        await visit(page, path);
        await page.getByRole('button', { name: /^Analisar/ }).first().click();
        await expect(page.getByLabel('Motivo da decisão')).toBeVisible();
        await audit(page, `${path} com o caso aberto`);
    }

    await follow(page, '/operador/contas?bloqueadas=1', 'a[href*="/operador/contas/"]');

    await enter(page, 'bloqueiovalor@example.com');
    await audit(page, 'conta com aviso de bloqueio');
});

test('nenhuma tela com conta aberta ou da operação ficou sem conferência', () => {
    const routes = JSON.parse(execFileSync('php', ['artisan', 'route:list', '--json'], { encoding: 'utf8' })) as Route[];
    const expected = routes
        .filter((route) => route.middleware.some((middleware) => /Ensure(AccountIsOpen|Operator)$/.test(middleware)))
        .map((route) => `/${route.uri.replace(/\{\w+\}/g, '{id}')}`);

    expect(expected.length).toBeGreaterThan(20);
    expect(expected.filter((path) => !seen.has(path))).toEqual([]);
});
