<div class="max-w-6xl">
    <x-bank.header title="Empréstimos">
        @if($canContract)
            Limite pré-aprovado disponível: <b class="figure whitespace-nowrap text-ink">{{ $limit }}</b>
        @else
            Nesta versão, só para conta de pessoa física
        @endif
    </x-bank.header>

    @if(count($loans) > 0)
        <section aria-labelledby="loans-title" class="mb-10">
            <h2 id="loans-title" class="mb-3 text-lg font-bold">Seus contratos</h2>
            <ul class="sheet divide-y divide-rule">
                @foreach($loans as $loan)
                    <li wire:key="loan-{{ $loan['identifier'] }}">
                        <a wire:navigate href="{{ $loan['url'] }}" class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 px-4 py-4 hover:bg-action/5">
                            <span class="figure font-semibold">{{ $loan['identifier'] }}</span>
                            <span class="figure font-semibold">{{ $loan['principal'] }}</span>
                            <span class="w-full text-sm text-ink-soft sm:w-auto sm:grow">{{ $loan['system'] }} · {{ $loan['progress'] }} parcelas pagas @if($loan['nextDue']) · próxima em {{ $loan['nextDue'] }}@endif</span>
                            <x-bank.badge :tone="$loan['tone']">{{ $loan['status'] }}</x-bank.badge>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section aria-labelledby="simulate-title">
        <h2 id="simulate-title" class="text-lg font-bold">Simular</h2>
        <p class="mt-1 max-w-2xl text-ink-soft">A mesma dívida nas duas tabelas. Na Price a parcela é igual do começo ao fim. Na SAC ela começa maior e vai caindo, e você paga menos juros.</p>
        <form wire:submit="simulate" class="mt-5 grid max-w-2xl items-start gap-4 sm:grid-cols-[minmax(0,1fr)_9rem_auto]">
            <x-bank.field name="amount" label="Quanto você precisa" money hint="De {{ $minimum }} a {{ $maximum }}" />
            <x-bank.field name="installments" label="Parcelas" type="number" min="1" step="1" inputmode="numeric" class="field-figure" hint="De {{ $installmentRange }}" />
            <x-bank.button type="submit" class="sm:mt-[1.6875rem] sm:min-h-12" target="simulate" loading="Calculando...">Simular</x-bank.button>
        </form>

        @if(! $shown)
            <div class="sheet mt-6"><x-bank.empty title="Nenhuma simulação ainda">Informe o valor e o número de parcelas para comparar as duas tabelas. Simular não muda nada na sua conta.</x-bank.empty></div>
        @else
            <div class="mt-8 grid gap-4 md:grid-cols-2" wire:loading.class="opacity-50" wire:target="simulate">
                @foreach($quotes as $quote)
                    <article wire:key="quote-{{ $quote['system'] }}" class="sheet p-4 sm:p-6" aria-label="Resumo: {{ $quote['label'] }}">
                        <h3 class="display text-3xl">{{ $quote['label'] }}</h3>
                        <div aria-hidden="true" class="mt-5 flex h-28 items-end gap-px border-b border-ink sm:gap-1">
                            @foreach($quote['bars'] as $bar)
                                <span class="flex h-full min-w-0 flex-1 flex-col justify-end gap-px">
                                    <span class="bg-debit" style="height: {{ $bar['interest'] }}%"></span>
                                    <span class="bg-ink" style="height: {{ $bar['amortization'] }}%"></span>
                                </span>
                            @endforeach
                        </div>
                        <p aria-hidden="true" class="mt-2 flex flex-wrap gap-x-4 text-xs font-semibold text-ink-soft">
                            <span class="flex items-center gap-1.5"><span class="size-2.5 bg-ink"></span>amortização: abate a dívida</span>
                            <span class="flex items-center gap-1.5"><span class="size-2.5 bg-debit"></span>juros</span>
                        </p>
                        <dl class="mt-5 divide-y divide-rule border-y border-rule text-sm">
                            <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">1ª parcela</dt><dd class="figure whitespace-nowrap text-lg font-semibold">R$ {{ $quote['first']['total'] }}</dd></div>
                            <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">{{ $quote['count'] }}ª e última</dt><dd class="figure whitespace-nowrap text-lg font-semibold">R$ {{ $quote['last']['total'] }}</dd></div>
                            <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Juros, {{ $quote['monthlyRate'] }} ao mês</dt><dd class="figure whitespace-nowrap font-semibold">{{ $quote['interest'] }}</dd></div>
                            <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">IOF, descontado na entrega</dt><dd class="figure whitespace-nowrap font-semibold">{{ $quote['iof'] }}</dd></div>
                            <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Você recebe</dt><dd class="figure whitespace-nowrap font-semibold">{{ $quote['net'] }}</dd></div>
                            <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Você devolve, somando as parcelas</dt><dd class="figure whitespace-nowrap font-semibold">{{ $quote['total'] }}</dd></div>
                            <div class="flex items-baseline justify-between gap-4 py-2"><dt class="font-semibold">Custo efetivo total (CET) ao ano</dt><dd class="figure whitespace-nowrap text-lg font-semibold">{{ $quote['effectiveCost'] }}</dd></div>
                        </dl>
                        @if($canContract)
                            <a wire:navigate href="{{ $quote['url'] }}" class="button button-secondary mt-5 w-full">Ver contrato pela {{ $quote['label'] }}</a>
                        @endif
                    </article>
                @endforeach
            </div>

            @unless($canContract)
                <x-bank.notice class="mt-4">Nesta versão, só conta de pessoa física contrata empréstimo. A simulação usa o IOF de pessoa física.</x-bank.notice>
            @endunless

            <div class="mt-10 flex flex-wrap items-end justify-between gap-4">
                <h3 class="text-lg font-bold">Parcela a parcela</h3>
                <fieldset>
                    <legend class="sr-only">Tabela mostrada</legend>
                    <div class="choices">
                        @foreach($quotes as $quote)
                            <label class="choice"><input type="radio" name="system" wire:model.live="system" value="{{ $quote['system'] }}">{{ $quote['label'] }}</label>
                        @endforeach
                    </div>
                </fieldset>
            </div>
            <div class="sheet mt-3" wire:loading.class="opacity-50" wire:target="system">
                @include('livewire.loans.schedule', ['rows' => $shown['rows'], 'caption' => "Parcelas pela {$shown['label']}"])
            </div>
        @endif
    </section>
</div>
