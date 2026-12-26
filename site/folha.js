class Folha {
    static STEP_IN_MS = 170;

    constructor(sheet) {
        this.lines = [...sheet.querySelectorAll('li')];
        this.balance = sheet.querySelector('#saldo');
        this.replay = sheet.querySelector('button');
        this.calm = matchMedia('(prefers-reduced-motion: reduce)');
    }

    start() {
        this.replay.hidden = this.calm.matches;
        this.calm.addEventListener('change', () => (this.replay.hidden = this.calm.matches));
        this.replay.addEventListener('click', () => this.play());

        if (!this.calm.matches) {
            this.play();
        }
    }

    play() {
        clearTimeout(this.timer);
        this.lines.forEach((line) => line.classList.add('espera'));
        this.enter(0, 0);
    }

    enter(index, from) {
        const line = this.lines[index];

        if (!line) {
            return;
        }

        const to = Number(line.querySelector('details').dataset.saldo);
        line.classList.remove('espera');
        line.animate([{ opacity: 0, transform: 'translateY(-8px)' }, { opacity: 1, transform: 'none' }], { duration: 260, easing: 'cubic-bezier(.2,.7,.2,1)' });
        this.count(from, to);
        this.timer = setTimeout(() => this.enter(index + 1, to), Folha.STEP_IN_MS);
    }

    count(from, to) {
        const started = performance.now();
        cancelAnimationFrame(this.frame);
        const tick = (now) => {
            const done = Math.min(1, Math.max(0, now - started) / (Folha.STEP_IN_MS - 30));
            this.balance.textContent = this.reais(Math.round(from + (to - from) * done));

            if (done < 1) {
                this.frame = requestAnimationFrame(tick);
            }
        };
        this.frame = requestAnimationFrame(tick);
    }

    reais(cents) {
        return `R$ ${(cents / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2 })}`;
    }
}

new Folha(document.querySelector('.folha')).start();
