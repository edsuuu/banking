export class LedgerMotion {
    static DURATION = 700;

    static register(Alpine) {
        Alpine.data('ledgerBalance', () => ({
            init() {
                let cents = Number(this.$el.dataset.cents);

                LedgerMotion.onChange(this.$el, 'data-cents', () => {
                    const next = Number(this.$el.dataset.cents);

                    LedgerMotion.count(this.$el, cents, next);
                    cents = next;
                });
            },
        }));

        Alpine.data('ledgerLines', () => ({
            init() {
                new MutationObserver((mutations) => {
                    mutations
                        .flatMap((mutation) => [...mutation.addedNodes])
                        .filter((node) => node instanceof HTMLElement)
                        .flatMap((node) => (node.matches('[data-line]') ? [node] : [...node.querySelectorAll('[data-line]')]))
                        .forEach((line) => LedgerMotion.enter(line));
                }).observe(this.$el, { childList: true, subtree: true });
            },
        }));

        Alpine.data('calendarLeaf', () => ({
            init() {
                LedgerMotion.onChange(this.$el, 'data-date', () => LedgerMotion.turn(this.$el));
            },
        }));
    }

    static get isStill() {
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    static onChange(element, attribute, callback) {
        new MutationObserver(callback).observe(element, { attributeFilter: [attribute] });
    }

    static count(element, from, to) {
        if (this.isStill || from === to) {
            return;
        }

        const label = element.textContent;
        const start = performance.now();
        const step = (now) => {
            const progress = Math.min(1, (now - start) / this.DURATION);

            if (Number(element.dataset.cents) !== to) {
                return;
            }

            element.textContent = progress === 1 ? label : this.format(from + (to - from) * (1 - (1 - progress) ** 3));

            if (progress < 1) {
                requestAnimationFrame(step);
            }
        };

        requestAnimationFrame(step);
    }

    static format(cents) {
        return `R$ ${(Math.round(cents) / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2 })}`;
    }

    static enter(line) {
        if (this.isStill) {
            return;
        }

        line.animate(
            [
                { opacity: 0, transform: 'translateY(-10px)', backgroundColor: 'rgb(242 201 76 / 0.6)' },
                { opacity: 1, transform: 'none', backgroundColor: 'rgb(242 201 76 / 0.45)', offset: 0.3 },
                { backgroundColor: 'transparent' },
            ],
            { duration: 1600, easing: 'cubic-bezier(0.2, 0.7, 0.2, 1)' },
        );
    }

    static turn(leaf) {
        if (this.isStill) {
            return;
        }

        leaf.animate(
            [
                { transform: 'perspective(400px) rotateX(-88deg)', opacity: 0.2 },
                { transform: 'none', opacity: 1 },
            ],
            { duration: 420, easing: 'cubic-bezier(0.2, 0.7, 0.2, 1)' },
        );
    }
}
