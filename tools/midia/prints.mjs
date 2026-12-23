/*
 * Fotografa as telas do produto, com navegador sem janela, em docs/evidencias/design/<grupo>/.
 *   node tools/midia/prints.mjs base      um grupo de tools/midia/grupos
 *   node tools/midia/prints.mjs todos     todos os grupos
 *
 * Cada tela do grupo: { "nome", "como": e-mail de quem entra (sem ele, visitante), "confirma": true pede a senha
 * antes, "elemento": só esse pedaço, em dobro, até "altura", e "destino": onde gravar; "larguras": só essas, "dobra": true só a primeira dobra, "passos": [[ação, ...]] }. Ações: ir, preencher, escolher, clicar, link, tecla, esperar.
 */
import { mkdir, readdir, readFile } from 'node:fs/promises';
import { Produto } from './Produto.mjs';

class Prints {
    static SIZES = [[375, 812], [768, 1024], [1440, 900]];

    static STEPS = {
        ir: (page, path) => page.goto(path),
        preencher: (page, label, value) => page.getByLabel(label, { exact: true }).fill(value),
        escolher: (page, label) => page.getByLabel(label, { exact: true }).check({ force: true }),
        clicar: (page, name) => page.getByRole('button', { name, exact: true }).first().click(),
        link: (page, name) => page.getByRole('main').getByRole('link', { name }).first().click(),
        tecla: (page, key) => page.keyboard.press(key),
        esperar: (page, text) => page.getByText(text).first().waitFor(),
    };

    sessions = new Map();

    constructor(produto) {
        this.produto = produto;
    }

    async group(name) {
        const screens = JSON.parse(await readFile(`tools/midia/grupos/${name}.json`, 'utf8'));
        await mkdir(`docs/evidencias/design/${name}`, { recursive: true });

        for (const [width, height] of Prints.SIZES) {
            for (const screen of screens.filter(({ larguras = [width] }) => larguras.includes(width))) {
                await this.shoot(name, screen, width, height);
            }
        }
    }

    async shoot(group, screen, width, height) {
        const storageState = await this.session(screen);
        const page = await this.produto.page({ viewport: { width, height }, deviceScaleFactor: screen.elemento ? 2 : 1, reducedMotion: 'reduce', storageState });

        for (const [action, ...values] of screen.passos) {
            await Prints.STEPS[action](page, ...values);
        }

        await page.waitForLoadState('networkidle');
        await page.evaluate(() => document.fonts.ready);
        const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

        if (overflow > 0) {
            this.produto.problems.push(`${screen.nome} em ${width} px rola ${overflow} px para o lado`);
        }

        const path = screen.destino ?? `docs/evidencias/design/${group}/${screen.nome}-${width}.png`;
        await this.capture(page, screen, path);
        await page.context().close();
        console.log(path);
    }

    async session({ como, confirma = false }) {
        const key = `${como} ${confirma}`;

        if (como && !this.sessions.has(key)) {
            const page = await this.produto.page();
            await this.produto.login(page, como);

            if (confirma) {
                await this.produto.confirm(page);
            }

            this.sessions.set(key, await page.context().storageState());
            await page.context().close();
        }

        return this.sessions.get(key);
    }

    async capture(page, screen, path) {
        if (!screen.dobra) {
            const { width } = page.viewportSize();
            await page.setViewportSize({ width, height: await page.evaluate(() => document.documentElement.scrollHeight) });
        }

        const box = screen.elemento && (await page.locator(screen.elemento).boundingBox());
        await page.screenshot({ path, clip: box ? { ...box, height: Math.min(box.height, screen.altura ?? box.height) } : undefined });
    }
}

const [wanted] = process.argv.slice(2);
const groups = (await readdir('tools/midia/grupos')).map((file) => file.replace('.json', ''));
const chosen = wanted === 'todos' ? groups : groups.filter((group) => group === wanted);

if (chosen.length === 0) {
    console.error(`Diga o grupo: ${groups.join(', ')} ou todos.`);
    process.exit(1);
}

const produto = await Produto.open();

try {
    for (const group of chosen) {
        await new Prints(produto).group(group);
    }
} finally {
    await produto.close();
}

if (produto.problems.length > 0) {
    console.error(produto.problems.join('\n'));
    process.exitCode = 1;
}
