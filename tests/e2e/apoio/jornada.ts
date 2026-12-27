import { execFileSync } from 'node:child_process';
import type { Page } from '@playwright/test';
import { Passos } from '../../../tools/midia/Passos.mjs';
import { expect, Navegador } from './navegador';

export interface Traveller {
    width: number;
    name: string;
    email: string;
    document: string;
    phone: string;
}

export class Jornada {
    /** Roda os passos e confere, na tela onde parou, que nada escapou para o lado. */
    static async run(page: Page, ...steps: string[][]): Promise<void> {
        await Passos.run(page, steps);
        // Espera assentar: a tabela que acabou de nascer passa da tela por um quadro. Rolagem que fica reprova.
        await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), { message: `rolagem para o lado em ${page.url()}` }).toBe(0);
    }

    /** A foto da tela inteira vai para o artefato do CI, para alguém olhar. */
    static async photo(page: Page, name: string): Promise<void> {
        await page.waitForLoadState('networkidle');
        await page.screenshot({ path: `test-results/telas/${page.viewportSize()?.width}/${name}.png`, fullPage: true });
    }

    /** O comando de quem cuida do banco, no banco que o navegador acabou de usar. */
    static auditBank(): string {
        return execFileSync('php', ['artisan', 'bank:audit'], { encoding: 'utf8', env: { ...process.env, DB_CONNECTION: 'sqlite', DB_DATABASE: `${process.env.BANKING_E2E}/e2e.sqlite`, DB_URL: '' } });
    }

    static async deposit(page: Page, amount: string): Promise<void> {
        await this.run(page, ['ir', '/conta'], ['preencher', 'Receber um depósito, em reais', amount], ['clicar', 'Depositar'], ['esperar', `Depósito de R$ ${amount} creditado.`]);
    }

    /** Registro, abertura da conta e o primeiro depósito. */
    static async start(page: Page, person: Traveller, amount: string): Promise<void> {
        await page.setViewportSize({ width: person.width, height: 812 });
        await Navegador.register(page, person);
        await this.run(
            page,
            ['preencher', 'CEP', '01310-100'],
            ['preencher', 'Rua', 'Avenida Paulista'],
            ['preencher', 'Número', '1000'],
            ['preencher', 'Bairro', 'Bela Vista'],
            ['preencher', 'Cidade', 'São Paulo'],
            ['preencher', 'Estado', 'SP'],
        );
        await page.getByRole('checkbox', { name: /aceito abrir a conta/ }).check();
        await this.run(page, ['clicar', 'Abrir minha conta']);
        await page.waitForURL('**/conta');
        await this.deposit(page, amount);
    }
}
