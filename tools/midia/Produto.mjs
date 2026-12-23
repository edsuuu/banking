import { spawn } from 'node:child_process';
import { chromium } from '@playwright/test';

export class Produto {
    static ADDRESS = 'http://127.0.0.1:4502';

    static PASSWORD = 'password';

    problems = [];

    static async open() {
        const produto = new Produto();
        await produto.start();

        return produto;
    }

    async start() {
        this.server = spawn('sh', ['tools/e2e/servidor.sh'], { stdio: ['ignore', 'ignore', 'inherit'] });
        this.stopped = new Promise((resolve) => this.server.once('exit', resolve));

        try {
            await this.waitForServer();
            this.browser = await chromium.launch({ channel: 'chrome' });
        } catch (error) {
            await this.close();
            throw error;
        }
    }

    async waitForServer() {
        for (let attempt = 0; attempt < 120; attempt++) {
            if (this.server.exitCode !== null) {
                throw new Error('O servidor de teste não subiu.');
            }

            const isUp = await fetch(`${Produto.ADDRESS}/up`).then((response) => response.ok, () => false);

            if (isUp) {
                return;
            }

            await new Promise((resolve) => setTimeout(resolve, 500));
        }

        throw new Error('O servidor de teste não respondeu em 60 segundos.');
    }

    async page(options) {
        const context = await this.browser.newContext({ baseURL: Produto.ADDRESS, locale: 'pt-BR', timezoneId: 'America/Sao_Paulo', ...options });

        await context.route((url) => url.hostname !== '127.0.0.1', (route) => {
            this.problems.push(`pedido para fora: ${route.request().url()}`);

            return route.abort();
        });
        context.on('weberror', (webError) => this.problems.push(`exceção: ${webError.error().message}`));

        return context.newPage();
    }

    async login(page, email) {
        await page.goto('/login');
        await page.getByLabel('E-mail').fill(email);
        await page.getByLabel('Senha').fill(Produto.PASSWORD);
        await page.getByRole('button', { name: 'Entrar', exact: true }).click();
        await page.waitForURL((url) => url.pathname !== '/login');
    }

    async confirm(page) {
        await page.goto('/user/confirm-password');
        await page.getByLabel('Senha').fill(Produto.PASSWORD);
        await page.getByRole('button', { name: 'Confirmar Acesso' }).click();
        await page.waitForURL((url) => url.pathname !== '/user/confirm-password');
    }

    async close() {
        await this.browser?.close();
        this.server.kill('SIGTERM');
        await this.stopped;
    }
}
