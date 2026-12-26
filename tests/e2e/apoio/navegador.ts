import { backup, DatabaseSync } from 'node:sqlite';
import { expect, test as base, type BrowserContext, type Page } from '@playwright/test';

interface Person {
    name: string;
    email: string;
    document: string;
    phone: string;
}

export class Navegador {
    static readonly PASSWORD = 'password';

    static async prepare(context: BrowserContext, problems: string[]): Promise<void> {
        await context.route(
            (url) => url.hostname !== '127.0.0.1',
            (route) => {
                problems.push(`pedido para outro servidor: ${route.request().url()}`);

                return route.abort();
            },
        );
        context.on('console', (message) => {
            if (['error', 'warning'].includes(message.type())) {
                problems.push(`${message.type()} em ${message.page()?.url()}: ${message.text()}`);
            }
        });
        context.on('weberror', (webError) => problems.push(`exceção em ${webError.page()?.url()}: ${webError.error().message}`));
        context.on('response', (response) => {
            if (response.status() >= 400) {
                problems.push(`${response.status()} em ${response.url()}`);
            }
        });
    }

    static async login(page: Page, email: string): Promise<void> {
        await page.goto('/login');
        await page.locator('#email').fill(email);
        await page.locator('#password').fill(this.PASSWORD);
        await page.getByRole('button', { name: 'Entrar', exact: true }).click();
    }

    static async confirmIdentity(page: Page): Promise<void> {
        await page.waitForURL('**/user/confirm-password');
        await page.locator('input[name="password"]').fill(this.PASSWORD);
        await page.getByRole('button', { name: 'Confirmar Acesso' }).click();
    }

    static async register(page: Page, person: Person): Promise<void> {
        await page.goto('/register');
        await page.getByLabel('Nome completo').fill(person.name);
        await page.getByLabel('E-mail').fill(person.email);
        await page.getByLabel('CPF ou CNPJ').pressSequentially(person.document);
        await page.getByLabel('Celular').pressSequentially(person.phone);
        await page.getByLabel('Senha de Acesso').fill(this.PASSWORD);
        await page.getByLabel('Repita a senha').fill(this.PASSWORD);
        await page.locator('#terms').check();
        await page.getByRole('button', { name: 'Criar Minha Conta' }).click();
        await page.waitForURL('**/conta/abrir');
    }

    static async addBankAccount(page: Page, holder: string): Promise<void> {
        await page.getByRole('button', { name: 'Cadastrar Conta' }).first().click();

        const modal = page.getByRole('dialog');
        await modal.getByPlaceholder('Digite o código ou nome do banco...').pressSequentially('itau');
        await modal.getByRole('button', { name: /341/ }).click();
        await modal.getByPlaceholder('0000', { exact: true }).fill('1234');
        await modal.getByPlaceholder('00000-0').pressSequentially('1234567890129');
        await modal.getByPlaceholder('Nome completo').fill(holder);
        await modal.getByPlaceholder('000.000.000-00').first().pressSequentially('52998224725');
        await expect(modal.getByPlaceholder('000.000.000-00').first()).toHaveValue('529.982.247-25');
        await modal.getByRole('button', { name: 'Salvar Conta' }).click();
        await expect(modal).toHaveCount(0);
    }

    static async openSecurity(page: Page): Promise<void> {
        await page.goto('/settings?activeTab=security');

        if (page.url().includes('confirm-password')) {
            await this.confirmIdentity(page);
        }

        await expect(page.getByRole('heading', { name: 'Sessões Ativas' })).toBeVisible();
    }
}

export const test = base.extend<{ freshBank: void; problems: string[] }>({
    // Todo teste começa no banco recém-semeado: o calendário é um só, e quem avança os dias mudaria a história dos outros.
    freshBank: [
        async ({}, use) => {
            const seed = new DatabaseSync(`${process.env.BANKING_E2E}/semente.sqlite`, { readOnly: true });
            // Repete se o servidor ainda estiver gravando o último pedido do teste anterior.
            await expect(() => backup(seed, `${process.env.BANKING_E2E}/e2e.sqlite`)).toPass({ timeout: 10_000 });
            seed.close();
            await use();
        },
        { auto: true },
    ],
    problems: [
        async ({ context }, use) => {
            const problems: string[] = [];
            await Navegador.prepare(context, problems);
            await use(problems);
            expect(problems).toEqual([]);
        },
        { auto: true },
    ],
});

export { expect };
