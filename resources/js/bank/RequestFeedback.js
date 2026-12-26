export class RequestFeedback {
    static SEEN = new WeakSet();

    static focused = null;

    static MESSAGES = {
        401: 'Sua sessão terminou. Recarregue a página para entrar de novo.',
        404: 'Isso não está disponível aqui.',
        419: 'Sua sessão expirou. Recarregue a página e tente de novo.',
        429: 'Muitas tentativas seguidas. Espere um minuto e tente de novo.',
    };

    static FAILED = 'Algo falhou do nosso lado. Tente de novo: o que já tiver sido feito não se repete.';

    static OFFLINE = 'Sem resposta do servidor. Confira a conexão e tente de novo: o que já tiver sido feito não se repete.';

    static register(Livewire) {
        Livewire.interceptRequest(({ onError, onFailure, onSuccess }) => {
            onSuccess(() => this.hide());
            onFailure(() => this.show(this.OFFLINE));
            onError(({ response, preventDefault }) => {
                preventDefault();
                this.show(this.MESSAGES[response.status] ?? this.FAILED);
            });
        });

        document.addEventListener('focusin', ({ target }) => (this.focused = target));
        Livewire.interceptMessage(({ onFinish }) => onFinish(() => setTimeout(() => this.restoreFocus(this.focused))));
    }

    static show(message) {
        const alert = document.getElementById('request-alert');

        if (alert) {
            alert.querySelector('p').textContent = message;
            alert.hidden = false;
        }
    }

    static hide() {
        const alert = document.getElementById('request-alert');

        if (alert) {
            alert.hidden = true;
        }
    }

    static restoreFocus(focused) {
        if (document.activeElement !== document.body && document.activeElement !== focused) {
            return;
        }

        const step = document.querySelector('[data-step-title]');

        if (step && !this.SEEN.has(step)) {
            this.SEEN.add(step);
            step.focus();

            return;
        }

        if (!focused?.isConnected) {
            document.querySelector('main h1')?.focus({ preventScroll: true });

            return;
        }

        if (focused.matches('button')) {
            (focused.closest('form')?.querySelector('[aria-invalid="true"]') ?? focused).focus();
        }
    }
}
