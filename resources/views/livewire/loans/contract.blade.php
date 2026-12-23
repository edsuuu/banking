<div class="max-w-4xl">
    <x-bank.header title="Contratar">
        {{ $quote['label'] }}, {{ $quote['count'] }} parcelas, a primeira em <span class="figure">{{ $quote['first']['dueDate'] }}</span>
    </x-bank.header>

    <p class="text-ink-soft">Entra na sua conta agora</p>
    <div class="figure-fit mt-1 [--figure-size:3.5rem]"><p class="figure font-semibold" style="--characters: {{ mb_strlen($quote['net']) }}">{{ $quote['net'] }}</p></div>
    <p class="mt-2 text-ink-soft">Você devolve <b class="figure whitespace-nowrap text-ink">{{ $quote['total'] }}</b> em {{ $quote['count'] }} parcelas: a primeira de <b class="figure whitespace-nowrap text-ink">R$ {{ $quote['first']['total'] }}</b> e a última de <b class="figure whitespace-nowrap text-ink">R$ {{ $quote['last']['total'] }}</b>.</p>

    <div class="mt-8 grid items-start gap-4 md:grid-cols-2">
        <section class="sheet px-4 py-4" aria-labelledby="cost-title">
            <h2 id="cost-title" class="font-bold">Quanto custa</h2>
            <dl class="mt-2 divide-y divide-rule text-sm">
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 py-2"><dt class="text-ink-soft">Juros do contrato</dt><dd class="figure text-right font-semibold"><span class="whitespace-nowrap">{{ $quote['monthlyRate'] }} ao mês</span><br><span class="whitespace-nowrap">{{ $quote['annualRate'] }} ao ano</span></dd></div>
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 py-2"><dt class="font-semibold">Custo efetivo total (CET)</dt><dd class="figure whitespace-nowrap font-semibold">{{ $quote['effectiveCost'] }} ao ano</dd></div>
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 py-2"><dt class="text-ink-soft">Juros somados</dt><dd class="figure whitespace-nowrap font-semibold">{{ $quote['interest'] }}</dd></div>
            </dl>
        </section>
        <section class="sheet px-4 py-4" aria-labelledby="statement-title">
            <h2 id="statement-title" class="font-bold">Para onde vai o valor financiado</h2>
            <table class="mt-2 w-full text-sm">
                <caption class="sr-only">Demonstrativo do custo efetivo total em reais e em porcentagem</caption>
                <thead class="sr-only"><tr><th scope="col">Parte</th><th scope="col">Em reais</th><th scope="col">Em porcentagem</th></tr></thead>
                <tbody class="divide-y divide-rule">
                    @foreach($statement as [$label, $amount, $percent])
                        <tr>
                            <th scope="row" @class(['py-2 pr-3 text-left', 'font-semibold' => $loop->last, 'font-normal text-ink-soft' => ! $loop->last])>{{ $label }}</th>
                            <td class="figure whitespace-nowrap py-2 text-right font-semibold">{{ $amount }}</td>
                            <td class="figure whitespace-nowrap py-2 pl-3 text-right text-ink-soft">{{ $percent }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    </div>

    <section class="sheet mt-4 px-4 py-4" aria-labelledby="terms-title">
        <h2 id="terms-title" class="font-bold">O que você está aceitando</h2>
        <dl class="mt-2 divide-y divide-rule text-sm">
            <div class="py-3"><dt class="font-semibold">Pagamento</dt><dd class="mt-0.5 text-ink-soft">No vencimento, a parcela sai do seu saldo. Vencimento em dia sem banco aberto pode ser pago no dia útil seguinte, sem encargos.</dd></div>
            <div class="py-3"><dt class="font-semibold">Atraso</dt><dd class="mt-0.5 text-ink-soft">Multa de {{ $lateFee }} da parcela, uma vez, e mora de {{ $lateInterest }} ao mês, contada por dia desde o vencimento. A norma permite cobrar também os juros do contrato durante o atraso; este banco cobra só multa e mora. O IOF complementar do atraso também não é cobrado aqui.</dd></div>
            <div class="py-3"><dt class="font-semibold">Quitar antes</dt><dd class="mt-0.5 text-ink-soft">Pela lei você pode quitar antes, com desconto dos juros. Este sistema de estudo ainda não faz essa conta.</dd></div>
        </dl>
    </section>

    @error('contract')
        <x-bank.notice tone="error" class="mt-4">
            {{ $message }}
        </x-bank.notice>
    @enderror

    <div class="mt-6 flex flex-wrap gap-2">
        @if($canContract)
            <x-bank.button wire:click="confirm" class="max-sm:w-full" target="confirm" loading="Contratando...">Contratar empréstimo</x-bank.button>
        @endif
        <a wire:navigate href="{{ route('loans.index') }}" class="button button-secondary max-sm:w-full">Voltar e simular outro valor</a>
    </div>

    <h2 class="mt-10 text-lg font-bold">Parcela a parcela</h2>
    <div class="sheet mt-3">
        @include('livewire.loans.schedule', ['rows' => $quote['rows'], 'caption' => "Parcelas pela {$quote['label']}"])
    </div>
</div>
