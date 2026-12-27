<div class="grid max-w-7xl gap-12 xl:grid-cols-[minmax(0,1fr)_23rem]">
    <div class="min-w-0 max-w-2xl">
        <x-bank.header title="Contestar compra">Compra de <b class="figure whitespace-nowrap text-ink">{{ $purchase['amount'] }}</b> em <b class="text-ink [overflow-wrap:anywhere]">{{ $purchase['merchant'] }}</b>, <span class="figure">{{ $purchase['date'] }}</span></x-bank.header>

        @if($refusal)
            <x-bank.notice tone="warn">{{ $refusal }}</x-bank.notice>
            <a wire:navigate href="{{ route('cards.index') }}" class="button button-secondary mt-6">Voltar ao cartão</a>
        @else
            <x-bank.steps :steps="['Motivo', 'Valor e relato', 'Conferência', 'Protocolo']" :current="$stepNumber" />

            @if($case)
                <div wire:key="step-case" class="mt-8">
                    <h2 data-step-title tabindex="-1" class="display text-3xl outline-none">{{ $case['status'] }}</h2>
                    <p class="mt-3 max-w-prose">{{ $case['explanation'] }}</p>
                    <dl class="sheet mt-5 divide-y divide-rule">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Protocolo</dt><dd class="figure font-semibold" data-testid="protocol">{{ $case['protocol'] }}</dd></div>
                        <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Aberta em</dt><dd class="figure font-semibold">{{ $case['openedAt'] }}</dd></div>
                        @if($case['isOpen'])<div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Resposta do banco até</dt><dd class="figure font-semibold">{{ $case['answerBy'] }}</dd></div>@endif
                        <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Valor contestado</dt><dd class="figure font-semibold">{{ $case['amount'] }}</dd></div>
                        <div class="px-4 py-3"><dt class="text-sm text-ink-soft">O que você contou</dt><dd class="font-semibold">{{ $case['reason'] }}</dd>@if($case['description'])<dd class="mt-1 text-sm whitespace-pre-line [overflow-wrap:anywhere]">{{ $case['description'] }}</dd>@endif</div>
                    </dl>
                    <div class="mt-6 flex flex-wrap gap-2">
                        <a wire:navigate href="{{ route('cards.index') }}" class="button button-secondary max-sm:w-full">Voltar ao cartão</a>
                        <a wire:navigate href="{{ route('refunds.index') }}" class="button button-secondary max-sm:w-full">Ver meus reembolsos</a>
                    </div>
                </div>
            @elseif($step === 'reason')
                <form wire:key="step-reason" wire:submit="choose" class="mt-8 space-y-6">
                    <fieldset>
                        <legend data-step-title tabindex="-1" class="mb-3 text-lg font-bold outline-none">Por que você contesta?</legend>
                        <div class="divide-y divide-rule rounded-field border border-rule-strong">
                            @foreach($reasons as $option)
                                <label class="flex cursor-pointer items-start gap-3 px-3 py-3">
                                    <input type="radio" name="reason" wire:model="reason" value="{{ $option->value }}" aria-labelledby="reason-{{ $option->value }}" aria-describedby="reason-{{ $option->value }}-note" class="mt-1 size-5 shrink-0 accent-action">
                                    <span class="text-sm"><b id="reason-{{ $option->value }}">{{ $option->label() }}</b><span id="reason-{{ $option->value }}-note" class="block text-ink-soft">{{ $option->hint() }}</span></span>
                                </label>
                            @endforeach
                        </div>
                        @error('reason') <p role="alert" class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
                    </fieldset>
                    <div class="flex flex-wrap gap-2">
                        <x-bank.button type="submit" class="max-sm:w-full" target="choose">Continuar</x-bank.button>
                        <a wire:navigate href="{{ route('cards.index') }}" class="button button-secondary max-sm:w-full">Voltar sem contestar</a>
                    </div>
                </form>
            @elseif($step === 'story')
                <form wire:key="step-story" wire:submit="review" class="mt-8 space-y-6">
                    <h2 data-step-title tabindex="-1" class="text-lg font-bold outline-none">Quanto, e o que houve</h2>
                    <x-bank.field name="amount" label="Valor contestado, em reais" money :hint="'Até '.$purchase['remaining'].', que é o que resta desta compra.'" />
                    <x-bank.textarea name="description" label="Relato (se quiser)" rows="5" :maxlength="config('cards.dispute.description_max')" hint="O que foi combinado, o que a loja respondeu e quando. Não escreva senha nem número de cartão." />
                    <div class="flex flex-wrap gap-2">
                        <x-bank.button type="submit" class="max-sm:w-full" target="review">Continuar</x-bank.button>
                        <x-bank.button variant="secondary" wire:click="back" class="max-sm:w-full" target="back">Trocar o motivo</x-bank.button>
                    </div>
                </form>
            @else
                <div wire:key="step-review" class="mt-8">
                    <h2 data-step-title tabindex="-1" class="text-lg font-bold outline-none">Confira antes de contestar</h2>
                    <dl class="sheet mt-4 divide-y divide-rule">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Valor contestado</dt><dd class="figure font-semibold">R$ {{ $amount }}</dd></div>
                        <div class="px-4 py-3"><dt class="text-sm text-ink-soft">Loja</dt><dd class="font-semibold [overflow-wrap:anywhere]">{{ $purchase['merchant'] }}</dd></div>
                        <div class="px-4 py-3"><dt class="text-sm text-ink-soft">Motivo</dt><dd class="font-semibold">{{ $chosen }}</dd>@if($description !== '')<dd class="mt-1 text-sm whitespace-pre-line [overflow-wrap:anywhere]">{{ $description }}</dd>@endif</div>
                        <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Resposta do banco até</dt><dd class="figure font-semibold">{{ $answerBy }}</dd></div>
                    </dl>
                    <x-bank.notice class="mt-4">O valor entra agora na fatura aberta, como crédito provisório. Ele só libera limite, e só vai para a conta, se a decisão for a seu favor. Se for contra, é cobrado de novo. Cada compra só pode ser contestada uma vez.</x-bank.notice>
                    @error('case') <x-bank.notice tone="error" class="mt-4">{{ $message }}</x-bank.notice> @enderror
                    @error('amount') <x-bank.notice tone="error" class="mt-4">{{ $message }}</x-bank.notice> @enderror
                    <div class="mt-6 flex flex-wrap gap-2">
                        <x-bank.button wire:click="open" class="max-sm:w-full" target="open" loading="Abrindo...">Contestar esta compra</x-bank.button>
                        <x-bank.button variant="secondary" wire:click="back" class="max-sm:w-full" target="back">Voltar e corrigir</x-bank.button>
                    </div>
                </div>
            @endif
        @endif
    </div>

    <aside aria-labelledby="purchase-title" class="min-w-0 self-start max-xl:hidden">
        <h2 id="purchase-title" class="mb-3 text-lg font-bold">A compra</h2>
        <dl class="sheet space-y-3 px-4 py-4">
            <div><dt class="text-sm text-ink-soft">Valor</dt><dd class="figure text-2xl font-semibold">{{ $purchase['amount'] }}</dd><dd class="text-sm text-ink-soft">{{ $purchase['installments'] }}</dd></div>
            <div><dt class="text-sm text-ink-soft">Loja</dt><dd class="font-semibold [overflow-wrap:anywhere]">{{ $purchase['merchant'] }}</dd></div>
            <div><dt class="text-sm text-ink-soft">Data</dt><dd class="figure font-semibold">{{ $purchase['date'] }}</dd></div>
            <div><dt class="text-sm text-ink-soft">Cartão final</dt><dd class="figure font-semibold">{{ $purchase['last4'] }}</dd></div>
            @if($purchase['returned'])<div><dt class="text-sm text-ink-soft">Já voltou</dt><dd class="figure font-semibold">{{ $purchase['returned'] }}</dd></div>@endif
        </dl>
    </aside>
</div>
