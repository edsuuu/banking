<div class="max-w-6xl">
    <x-bank.header title="Acordo">
        Contrato <a wire:navigate href="{{ $loanUrl }}" class="figure font-semibold text-action underline underline-offset-3">{{ $identifier }}</a>@if($cash), {{ $count === 1 ? 'parcela' : 'parcelas' }} {{ $numbers }} em atraso @endif
        <x-slot:actions><a wire:navigate href="{{ route('debts.index') }}" class="button button-secondary">Todas as dívidas</a></x-slot:actions>
    </x-bank.header>

    @if(! $cash)
        <div class="sheet"><x-bank.empty title="Nada em atraso neste contrato">As parcelas foram pagas ou entraram em outro acordo.</x-bank.empty></div>
    @else
        <section class="sheet px-4 py-4" aria-labelledby="debt-title">
            <h2 id="debt-title" class="font-bold">Dívida original, com encargos até hoje</h2>
            <dl class="statement-sum">
                <div><dt>Amortização</dt><dd class="figure">{{ $cash['amortization'] }}</dd></div>
                <div><dt>Juros do contrato</dt><dd class="figure">{{ $cash['interest'] }}</dd></div>
                <div><dt>Multa e mora</dt><dd class="figure">{{ $cash['charges'] }}</dd></div>
                <div class="statement-total"><dt>Total sem acordo</dt><dd class="figure">{{ $cash['original'] }}</dd></div>
            </dl>
        </section>

        <div class="mt-4 grid gap-4 md:grid-cols-2">
            <article class="sheet flex flex-col p-4 sm:p-6" aria-label="Acordo à vista">
                <h2 class="display text-3xl">À vista</h2>
                <p class="mt-2 text-sm text-ink-soft">Um pagamento, com o desconto maior. A dívida destas parcelas termina no aceite.</p>
                <dl class="mt-5 divide-y divide-rule border-y border-rule text-sm">
                    <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Desconto na multa e na mora</dt><dd class="figure whitespace-nowrap font-semibold">− {{ $cash['discount'] }}</dd></div>
                    <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Sai do saldo no aceite</dt><dd class="figure whitespace-nowrap font-semibold">{{ $cash['downPayment'] }}</dd></div>
                    <div class="flex items-baseline justify-between gap-4 py-2"><dt class="font-semibold">Você paga, somando tudo</dt><dd class="figure whitespace-nowrap text-lg font-semibold">{{ $cash['everything'] }}</dd></div>
                </dl>
                @error('cash') <x-bank.notice tone="error" class="mt-4">{{ $message }}</x-bank.notice> @enderror
                <x-bank.button wire:click="proposeCash" variant="secondary" class="mt-5 w-full md:mt-auto" target="proposeCash" loading="Preparando...">Ver termos à vista</x-bank.button>
            </article>

            <article class="sheet flex flex-col p-4 sm:p-6" aria-label="Acordo parcelado">
                <h2 class="display text-3xl">Parcelado</h2>
                <form wire:submit="calculate" class="mt-4 grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_7rem_auto]">
                    <x-bank.field name="downPayment" label="Entrada" money hint="A partir de {{ $minimum }}" />
                    <x-bank.field name="installments" label="Parcelas" type="number" min="1" step="1" inputmode="numeric" class="field-figure" hint="De {{ $installmentRange }}" />
                    <x-bank.button type="submit" variant="secondary" class="lg:mt-[1.6875rem] lg:min-h-12" target="calculate" loading="Calculando...">Calcular</x-bank.button>
                </form>
                @if($split)
                    <dl class="mt-5 divide-y divide-rule border-y border-rule text-sm" wire:loading.class="opacity-50" wire:target="calculate">
                        <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Desconto na multa e na mora</dt><dd class="figure whitespace-nowrap font-semibold">− {{ $split['discount'] }}</dd></div>
                        <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Entrada, que sai do saldo no aceite</dt><dd class="figure whitespace-nowrap font-semibold">{{ $split['downPayment'] }}</dd></div>
                        <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">1ª parcela, em <span class="figure">{{ $split['firstDate'] }}</span></dt><dd class="figure whitespace-nowrap font-semibold">{{ $split['firstAmount'] }}</dd></div>
                        <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">{{ $split['count'] }}ª e última, em <span class="figure">{{ $split['lastDate'] }}</span></dt><dd class="figure whitespace-nowrap font-semibold">{{ $split['lastAmount'] }}</dd></div>
                        <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Juros do acordo, {{ $split['monthlyRate'] }} ao mês</dt><dd class="figure whitespace-nowrap font-semibold">{{ $split['agreementInterest'] }}</dd></div>
                        <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Custo efetivo total (CET) ao ano</dt><dd class="figure whitespace-nowrap font-semibold">{{ $split['effectiveCost'] }}</dd></div>
                        <div class="flex items-baseline justify-between gap-4 py-2"><dt class="font-semibold">Você paga, somando tudo</dt><dd class="figure whitespace-nowrap text-lg font-semibold">{{ $split['everything'] }}</dd></div>
                    </dl>
                    <x-bank.button wire:click="proposeInstallments" variant="secondary" class="mt-5 w-full" target="proposeInstallments" loading="Preparando...">Ver termos do parcelado</x-bank.button>
                @endif
            </article>
        </div>

        <p class="mt-4 max-w-3xl text-sm text-ink-soft">Ver os termos guarda a proposta por {{ $validDays }} dias, com estes valores. Nada sai da sua conta antes de você aceitar.</p>
    @endif
</div>
