import { expect, test as base, type BrowserContext, type Page } from '@playwright/test';

interface Person {
    name: string;
    email: string;
    document: string;
    phone: string;
}

export class Navegador {
    static readonly PASSWORD = 'password';

    private static readonly BODIES: Record<string, { contentType: string; body: string }> = {
        stylesheet: { contentType: 'text/css', body: '' },
        script: { contentType: 'text/javascript', body: '' },
        image: { contentType: 'image/svg+xml', body: '<svg xmlns="http://www.w3.org/2000/svg"/>' },
    };

    static async prepare(context: BrowserContext, problems: string[]): Promise<void> {
        await context.route(
            (url) => url.hostname !== '127.0.0.1',
            (route) => route.fulfill(this.BODIES[route.request().resourceType()] ?? { status: 204 }),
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
        await page.getByPlaceholder('Ex: João Silva').fill(person.name);
        await page.getByPlaceholder('seu@email.com.br').fill(person.email);
        await page.getByPlaceholder('000.000.000-00').pressSequentially(person.document);
        await page.getByPlaceholder('(00) 00000-0000').pressSequentially(person.phone);
        await page.getByPlaceholder('Mínimo 8 caracteres').fill(this.PASSWORD);
        await page.getByPlaceholder('Confirme sua senha').fill(this.PASSWORD);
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
        await expect(modal).toBeHidden();
    }

    static async openSecurity(page: Page): Promise<void> {
        await page.goto('/settings?activeTab=security');

        if (page.url().includes('confirm-password')) {
            await this.confirmIdentity(page);
        }

        await expect(page.getByRole('heading', { name: 'Sessões Ativas' })).toBeVisible();
    }
}

export const test = base.extend<{ problems: string[] }>({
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
