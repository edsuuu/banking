<div class="grid max-w-7xl gap-12 xl:grid-cols-[minmax(0,1fr)_23rem]">
    <div class="min-w-0 max-w-2xl">
        <x-bank.header title="Contestar Pix">Pix de <b class="figure whitespace-nowrap text-ink">{{ $pix['amount'] }}</b> para <b class="text-ink [overflow-wrap:anywhere]">{{ $pix['receiver'] }}</b>, em <span class="figure">{{ $pix['paidOn'] }}</span></x-bank.header>

        @if($refusal)
            <x-bank.notice tone="warn">{{ $refusal }}</x-bank.notice>
            <div class="mt-6 flex flex-wrap gap-2">
                <a wire:navigate href="{{ $pix['receiptUrl'] }}" class="button button-secondary">Voltar ao comprovante</a>
            </div>
        @else
            <x-bank.steps :steps="['Situação', 'Relato', 'Conferência', 'Protocolo']" :current="$stepNumber" />

            @if($case)
                <div wire:key="step-case" class="mt-8">
                    <h2 data-step-title tabindex="-1" class="display text-3xl outline-none">{{ $case['status'] }}</h2>
                    <p class="mt-3 max-w-prose">{{ $case['explanation'] }}</p>
                    <dl class="sheet mt-5 divide-y divide-rule">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Protocolo</dt><dd class="figure font-semibold">{{ $case['protocol'] }}</dd></div>
                        <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Aberta em</dt><dd class="figure font-semibold">{{ $case['openedAt'] }}</dd></div>
                        @if($case['isOpen'])<div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Resposta do banco até</dt><dd class="figure font-semibold">{{ $case['answerBy'] }}</dd></div>@endif
                        <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Valor contestado</dt><dd class="figure font-semibold">{{ $case['requested'] }}</dd></div>
                        @if($case['refunded'])<div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Voltou para você</dt><dd class="figure font-semibold text-ok">{{ $case['refunded'] }}</dd></div>@endif
                        <div class="px-4 py-3"><dt class="text-sm text-ink-soft">O que você contou</dt><dd class="font-semibold">{{ $case['situation'] }}</dd>@if($case['description'])<dd class="mt-1 text-sm whitespace-pre-line [overflow-wrap:anywhere]">{{ $case['description'] }}</dd>@endif</div>
                    </dl>
                    @error('case') <x-bank.notice tone="error" class="mt-4">{{ $message }}</x-bank.notice> @enderror
                    <div class="mt-6 flex flex-wrap gap-2">
                        <a wire:navigate href="{{ $pix['receiptUrl'] }}" class="button button-secondary max-sm:w-full">Voltar ao comprovante</a>
                        @if($case['isOpen'])<x-bank.button variant="danger" wire:click="giveUp" wire:confirm="Desistir da contestação? O valor separado é liberado para quem recebeu, e este Pix não pode ser contestado de novo." class="max-sm:w-full" target="giveUp" loading="Desistindo...">Desistir da contestação</x-bank.button>@endif
                    </div>
                </div>
            @elseif($step === 'situation')
                <form wire:key="step-situation" wire:submit="choose" class="mt-8 space-y-6">
                    <x-bank.notice>Serve para golpe, invasão de conta e coerção. Valor digitado errado e desacordo com a loja não entram aqui: fale com quem recebeu e peça a devolução.</x-bank.notice>
                    <fieldset>
                        <legend data-step-title tabindex="-1" class="mb-3 text-lg font-bold outline-none">O que aconteceu?</legend>
                        <div class="divide-y divide-rule rounded-field border border-rule-strong">
                            @foreach($situations as $option)
                                <label class="flex cursor-pointer items-start gap-3 px-3 py-3">
                                    <input type="radio" name="situation" wire:model="situation" value="{{ $option->value }}" aria-labelledby="situation-{{ $option->value }}" aria-describedby="situation-{{ $option->value }}-note" class="mt-1 size-5 shrink-0 accent-action">
                                    <span class="text-sm"><b id="situation-{{ $option->value }}">{{ $option->label() }}</b><span id="situation-{{ $option->value }}-note" class="block text-ink-soft">{{ $option->hint() }}</span></span>
                                </label>
                            @endforeach
                        </div>
                        @error('situation') <p role="alert" class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
                    </fieldset>
                    <div class="flex flex-wrap gap-2">
                        <x-bank.button type="submit" class="max-sm:w-full" target="choose">Continuar</x-bank.button>
                        <a wire:navigate href="{{ $pix['receiptUrl'] }}" class="button button-secondary max-sm:w-full">Voltar sem contestar</a>
                    </div>
                </form>
            @elseif($step === 'story')
                <form wire:key="step-story" wire:submit="review" class="mt-8 space-y-6">
                    <h2 data-step-title tabindex="-1" class="text-lg font-bold outline-none">Conte como foi</h2>
                    <x-bank.textarea name="description" :label="$situation === 'other' ? 'Relato' : 'Relato (se quiser)'" rows="6" :maxlength="config('pix.contest.description_max')" hint="Quem falou com você, por onde e o que pediram. Não escreva senha nem número de cartão." />
                    <div class="flex flex-wrap gap-2">
                        <x-bank.button type="submit" class="max-sm:w-full" target="review">Continuar</x-bank.button>
                        <x-bank.button variant="secondary" wire:click="back" class="max-sm:w-full" target="back">Trocar a situação</x-bank.button>
                    </div>
                </form>
            @else
                <div wire:key="step-review" class="mt-8">
                    <h2 data-step-title tabindex="-1" class="text-lg font-bold outline-none">Confira antes de contestar</h2>
                    <dl class="sheet mt-4 divide-y divide-rule">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-3"><dt class="text-sm text-ink-soft">Valor contestado</dt><dd class="figure font-semibold">{{ $contestable }}</dd></div>
                        <div class="px-4 py-3"><dt class="text-sm text-ink-soft">Recebido por</dt><dd class="font-semibold [overflow-wrap:anywhere]">{{ $pix['receiver'] }}</dd></div>
                        <div class="px-4 py-3"><dt class="text-sm text-ink-soft">O que aconteceu</dt><dd class="font-semibold">{{ $chosen }}</dd>@if($description !== '')<dd class="mt-1 text-sm whitespace-pre-line [overflow-wrap:anywhere]">{{ $description }}</dd>@endif</div>
                    </dl>
                    <x-bank.notice class="mt-4">Vamos separar o que houver na conta de quem recebeu, até esse valor, e responder em até {{ config('pix.contest.analysis_days') }} dias. Só dá para devolver o que ainda estiver lá: pode voltar tudo, uma parte ou nada.</x-bank.notice>
                    @error('case') <x-bank.notice tone="error" class="mt-4">{{ $message }}</x-bank.notice> @enderror
                    <div class="mt-6 flex flex-wrap gap-2">
                        <x-bank.button wire:click="open" class="max-sm:w-full" target="open" loading="Abrindo...">Contestar este Pix</x-bank.button>
                        <x-bank.button variant="secondary" wire:click="back" class="max-sm:w-full" target="back">Voltar e corrigir</x-bank.button>
                    </div>
                </div>
            @endif
        @endif
    </div>

    <aside aria-labelledby="pix-title" class="min-w-0 self-start max-xl:hidden">
        <h2 id="pix-title" class="mb-3 text-lg font-bold">O Pix contestado</h2>
        <dl class="sheet space-y-3 px-4 py-4">
            <div><dt class="text-sm text-ink-soft">Valor</dt><dd class="figure text-2xl font-semibold">{{ $pix['amount'] }}</dd></div>
            <div><dt class="text-sm text-ink-soft">Para</dt><dd class="font-semibold [overflow-wrap:anywhere]">{{ $pix['receiver'] }}</dd><dd class="figure text-sm text-ink-soft">{{ $pix['document'] }}</dd></div>
            <div><dt class="text-sm text-ink-soft">Quando</dt><dd class="figure font-semibold">{{ $pix['paidOn'] }}</dd></div>
            <div><dt class="text-sm text-ink-soft">Identificador fim a fim</dt><dd class="figure text-sm font-semibold [overflow-wrap:anywhere]">{{ $pix['endToEndId'] }}</dd></div>
        </dl>
    </aside>
</div>
