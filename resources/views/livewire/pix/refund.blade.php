<div class="max-w-2xl">
    <x-bank.header title="Devolver Pix">Disponível: <b class="figure whitespace-nowrap text-ink">{{ $available }}</b></x-bank.header>

    @if($transactionId)
        <div wire:key="step-done">
            <h2 data-step-title tabindex="-1" class="display text-3xl text-ok outline-none">Devolução feita</h2>
            <p class="mt-3 text-lg"><b class="figure">{{ $refundedAmount }}</b> para <b class="[overflow-wrap:anywhere]">{{ $payment->payer_name }}</b></p>
            <p class="text-sm text-ink-soft">Ainda dá para devolver {{ $refundable }}.</p>
            <div class="mt-6 flex flex-wrap gap-2">
                <a wire:navigate href="{{ route('receipt.show', $transactionId) }}" class="button button-primary">Ver comprovante</a>
                <a wire:navigate href="{{ route('pix.index') }}" class="button button-secondary">Voltar ao Pix</a>
            </div>
        </div>
    @else
        <dl class="sheet divide-y divide-rule">
            <div class="px-4 py-4">
                <dt class="text-sm text-ink-soft">Volta para</dt>
                <dd class="display text-2xl [overflow-wrap:anywhere]">{{ $payment->payer_name }}</dd>
                <dd class="figure text-sm text-ink-soft">{{ $payment->payer_document }}</dd>
                <dd class="text-sm text-ink-soft">{{ $payment->payer_institution }}</dd>
            </div>
            <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Pix original, de {{ $payment->created_at->format('d/m/Y \à\s H:i') }}</dt><dd class="figure font-semibold">{{ $original }}</dd></div>
            <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Já devolvido</dt><dd class="figure font-semibold">{{ $returned }}</dd></div>
            <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Pode ser devolvido até {{ $deadline }}</dt><dd class="figure font-semibold">{{ $refundable }}</dd></div>
        </dl>

        @if($isOpen)
            <form wire:key="step-form" wire:submit="refund" class="mt-8 space-y-6">
                <x-bank.field name="amount" label="Valor a devolver, em reais" money hint="Pode ser uma parte. O resto continua podendo ser devolvido." />
                <x-bank.field name="description" label="Motivo (se quiser)" maxlength="140" autocomplete="off" />
                <x-bank.notice>Esta devolução é feita por quem recebeu. Em caso de golpe, num banco real, a contestação (MED) é pedida ao seu banco em até 80 dias. Esta simulação não faz isso.</x-bank.notice>
                <div class="flex flex-wrap gap-2">
                    <x-bank.button type="submit" class="max-sm:w-full" target="refund" loading="Devolvendo...">Devolver</x-bank.button>
                    <a wire:navigate href="{{ route('pix.index') }}" class="button button-secondary max-sm:w-full">Voltar sem devolver</a>
                </div>
            </form>
        @else
            <x-bank.notice tone="warn" class="mt-6">Este Pix não pode mais ser devolvido: {{ $payment->refundableCents() > 0 ? 'o prazo passou.' : 'o valor inteiro já voltou.' }}</x-bank.notice>
        @endif
    @endif
</div>
