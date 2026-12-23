import { expect, test as base, type BrowserContext, type Page } from '@playwright/test';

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

    static async openSecurity(page: Page): Promise<void> {
        await page.goto('/settings?activeTab=security');

        if (page.url().includes('confirm-password')) {
            await page.locator('input[name="password"]').fill(this.PASSWORD);
            await page.getByRole('button', { name: 'Confirmar Acesso' }).click();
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
