<div class="max-w-2xl">
    <x-bank.header title="Transferir">Disponível: <b class="figure whitespace-nowrap text-ink">{{ $available }}</b></x-bank.header>

    <x-bank.steps :steps="['Dados', 'Conferência', $step === 'held' ? 'Resposta' : 'Comprovante']" :current="$stepNumber" />

    @if($step === 'form')
        <form wire:key="step-form" wire:submit="review" class="mt-8 space-y-6">
            <div class="grid grid-cols-[6.5rem_minmax(0,1fr)] items-start gap-4">
                <x-bank.field name="branch" label="Agência" maxlength="4" inputmode="numeric" class="field-figure" />
                <x-bank.field name="number" label="Conta com dígito" placeholder="000012-3" maxlength="20" autocomplete="off" class="field-figure" />
            </div>
            <x-bank.field name="amount" label="Valor em reais" money />
            <x-bank.button type="submit" class="max-sm:w-full" target="review" loading="Procurando a conta...">Continuar</x-bank.button>
        </form>
    @elseif($step === 'review')
        <div wire:key="step-review" class="mt-8">
            <h2 data-step-title tabindex="-1" class="text-lg font-bold outline-none">Confira antes de enviar</h2>
            <div class="figure-fit mt-3 [--figure-size:3rem]"><p class="figure font-semibold" style="--characters: {{ mb_strlen($reviewedAmount) }}"><span class="sr-only">Valor: </span>{{ $reviewedAmount }}</p></div>
            <dl class="sheet mt-4 divide-y divide-rule">
                <div class="grid gap-x-6 gap-y-1 px-4 py-4 sm:grid-cols-[minmax(0,1fr)_auto]">
                    <dt class="text-sm text-ink-soft sm:col-span-2">Sai de</dt>
                    <dd><span class="block font-semibold [overflow-wrap:anywhere]">{{ $holderName }}</span><span class="figure text-sm text-ink-soft">{{ $holderAccount }}</span></dd>
                    <dd class="figure self-end font-semibold whitespace-nowrap text-debit">− {{ $postedAmount }}</dd>
                </div>
                <div class="grid gap-x-6 gap-y-1 px-4 py-4 sm:grid-cols-[minmax(0,1fr)_auto]">
                    <dt class="text-sm text-ink-soft sm:col-span-2">Entra em</dt>
                    <dd><span class="display block text-2xl [overflow-wrap:anywhere]">{{ $destinationName }}</span><span class="figure text-sm text-ink-soft">{{ $destinationAccount }}</span></dd>
                    <dd class="figure self-end font-semibold whitespace-nowrap">+ {{ $postedAmount }}</dd>
                </div>
                <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-4">
                    <dt class="text-sm text-ink-soft">Seu saldo depois</dt>
                    <dd class="figure font-semibold">{{ $availableAfter }}</dd>
                </div>
            </dl>
            @error('amount') <x-bank.notice tone="error" class="mt-4">{{ $message }}</x-bank.notice> @enderror
            <div class="mt-6 flex flex-wrap gap-2">
                <x-bank.button wire:click="confirm" class="max-sm:w-full" target="confirm" loading="Enviando...">Confirmar transferência</x-bank.button>
                <x-bank.button variant="secondary" wire:click="back" class="max-sm:w-full" target="back">Voltar e corrigir</x-bank.button>
            </div>
        </div>
    @elseif($step === 'held')
        <div wire:key="step-held" class="mt-8">
            <x-bank.held limit="Se foi entre pessoas e à noite, o limite noturno usado não volta." :amount="$reviewedAmount" :to="$destinationName" :answer-by="$answerBy">
                <x-bank.button variant="secondary" wire:click="startOver">Fazer outra</x-bank.button>
            </x-bank.held>
        </div>
    @else
        <div wire:key="step-done" class="mt-8">
            <h2 data-step-title tabindex="-1" class="display text-3xl text-ok outline-none">Transferência feita</h2>
            <p class="mt-3 text-lg"><b class="figure">{{ $reviewedAmount }}</b> para <b class="[overflow-wrap:anywhere]">{{ $destinationName }}</b></p>
            <p class="figure text-sm text-ink-soft">{{ $destinationAccount }}</p>
            <div class="mt-6 flex flex-wrap gap-2">
                <a wire:navigate href="{{ route('receipt.show', $transactionId) }}" class="button button-primary">Ver comprovante</a>
                <a wire:navigate href="{{ route('statement.index') }}" class="button button-secondary">Ver no extrato</a>
                <x-bank.button variant="secondary" wire:click="startOver">Fazer outra</x-bank.button>
            </div>
        </div>
    @endif
</div>
