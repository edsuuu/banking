export class Passos {
    static ACTIONS = {
        ir: (page, path) => page.goto(path),
        preencher: (page, label, value) => Passos.whenReady(page.getByLabel(label, { exact: true }), (field) => field.fill(value)),
        escolher: (page, label) => Passos.whenReady(page.getByLabel(label, { exact: true }), (option) => option.check({ force: true })),
        clicar: (page, name) => Passos.whenReady(page.getByRole('button', { name, exact: true }).first(), (button) => button.click()),
        link: (page, name) => Passos.whenReady(page.getByRole('main').getByRole('link', { name }).first(), (link) => link.click()),
        linha: (page, amount) => Passos.whenReady(page.getByRole('row').filter({ hasText: `− ${amount}` }).getByRole('link').first(), (link) => link.click()),
        abrir: (page, text) => Passos.whenReady(page.getByRole('main').locator('summary', { hasText: text }).first(), (summary) => summary.click()),
        tecla: (page, key) => Passos.whenReady(page.locator('body'), () => page.keyboard.press(key)),
        esperar: (page, text) => page.getByText(text).first().waitFor(),
    };

    static async run(page, steps) {
        for (const [action, ...values] of steps) {
            await Passos.ACTIONS[action](page, ...values);
        }
    }

    /* O texto chega no HTML antes do script: sem esta espera, o clique cai num botão que o Livewire ainda não ligou e se perde. */
    static async whenReady(target, act) {
        await target.waitFor({ state: 'attached' });
        await target.page().waitForFunction(() => document.readyState === 'complete' && [...document.querySelectorAll('[wire\\:id]')].every((component) => window.Livewire?.find(component.getAttribute('wire:id'))));
        await act(target);
    }
}
