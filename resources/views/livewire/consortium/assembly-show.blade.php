<div class="max-w-6xl">
    <x-bank.header title="Assembleia {{ $assembly->number }}">
        {{ $group->name }}, em <span class="figure">{{ $assembly->held_on->format('d/m/Y') }}</span>
        <x-slot:actions>
            @if($mine) <a wire:navigate href="{{ route('consortium.quota', $mine->id) }}" class="button button-secondary">Minha cota</a> @endif
            <a wire:navigate href="{{ route('consortium.group', $group->id) }}" class="button button-secondary">Ver o grupo</a>
        </x-slot:actions>
    </x-bank.header>

    <section aria-labelledby="winners-title">
        <h2 id="winners-title" class="text-lg font-bold">Quem foi contemplado</h2>
        @if(count($winners) === 0)
            <x-bank.notice class="mt-3">
                @if(count($assembly->draw_order) === 0)
                    Ninguém concorria: não havia cota em dia à espera da carta.
                @else
                    Ninguém. O fundo comum tinha <span class="figure whitespace-nowrap">{{ $fundBefore }}</span> e a carta custa <span class="figure whitespace-nowrap">{{ $credit }}</span>. O dinheiro fica para a próxima.
                @endif
            </x-bank.notice>
        @else
            <ul class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($winners as $winner)
                    <li wire:key="winner-{{ $winner['number'] }}" class="sheet px-4 py-4">
                        <p class="display text-3xl">Cota {{ $winner['number'] }}</p>
                        <p class="mt-2 flex flex-wrap items-baseline justify-between gap-2 text-sm"><span class="text-ink-soft">{{ $winner['form'] }}</span><span class="figure font-semibold">{{ $credit }}</span></p>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section class="mt-10" aria-labelledby="order-title">
        <h2 id="order-title" class="text-lg font-bold">Ordem do sorteio</h2>
        @if(count($assembly->draw_order) > 0)
            <p class="mt-1 text-sm text-ink-soft">Da primeira para a última. As contempladas estão cheias.</p>
            <ol class="mt-3 grid grid-cols-[repeat(auto-fill,minmax(2.5rem,1fr))] gap-1.5">
                @foreach($assembly->draw_order as $number)
                    <li wire:key="order-{{ $number }}" @class([
                        'figure flex h-10 items-center justify-center rounded-field border border-ink text-sm font-semibold',
                        'bg-ink text-paper' => in_array($number, $winnerNumbers, true),
                        'bg-paper-raised' => ! in_array($number, $winnerNumbers, true),
                        'outline-3 outline-offset-1 outline-action' => $mine?->number === $number,
                    ])>{{ $number }}@if(in_array($number, $winnerNumbers, true))<span class="sr-only">, contemplada</span>@endif @if($mine?->number === $number)<span class="sr-only">, sua cota</span>@endif</li>
                @endforeach
            </ol>
        @endif
        <div class="sheet mt-4 px-4 py-4 text-sm">
            <h3 class="font-bold">Refaça o sorteio</h3>
            <p class="mt-1">Semente: <span class="figure font-semibold [overflow-wrap:anywhere]">{{ $assembly->seed }}</span></p>
            <p class="mt-2 text-ink-soft">Para cada cota, calcule o SHA-256 do texto <span class="figure whitespace-nowrap">semente:número</span>. A ordem é a dos resultados, do menor para o maior. No terminal, a cota {{ $assembly->draw_order[0] ?? 1 }} sai assim:</p>
            <p class="figure mt-2 rounded-field bg-paper px-3 py-2 [overflow-wrap:anywhere]">printf '{{ $assembly->seed }}:{{ $assembly->draw_order[0] ?? 1 }}' | shasum -a 256</p>
        </div>
        @if(count($assembly->disqualified) > 0)
            <p class="mt-4 text-sm"><b>Fora do sorteio por parcela vencida sem pagamento:</b> {{ count($assembly->disqualified) === 1 ? 'cota' : 'cotas' }} <span class="figure">{{ implode(', ', $assembly->disqualified) }}</span>.</p>
        @endif
    </section>

    <section class="mt-10" aria-labelledby="bids-title">
        <h2 id="bids-title" class="mb-3 text-lg font-bold">Lances</h2>
        <div class="sheet">
            @if(count($bids) === 0)
                <x-bank.empty title="Nenhum lance">{{ $closing ? 'Na última assembleia não há lance, só sorteio.' : 'Nenhuma cota ofertou parcelas para esta assembleia.' }}</x-bank.empty>
            @else
                <table role="table" class="ledger">
                    <caption class="sr-only">Lances, do maior para o menor</caption>
                    <thead role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col" class="ledger-day">Cota</th>
                            <th role="columnheader" scope="col" class="ledger-memo">Resultado</th>
                            <th role="columnheader" scope="col" class="ledger-money">Parcelas</th>
                            <th role="columnheader" scope="col" class="ledger-money">% do crédito</th>
                            <th role="columnheader" scope="col" class="ledger-money">Valor</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @foreach($bids as $bid)
                            <tr role="row" wire:key="bid-{{ $bid['id'] }}">
                                <th role="rowheader" scope="row" class="ledger-day figure">Cota {{ $bid['quota'] }}</th>
                                <td role="cell" class="ledger-memo"><x-bank.badge :tone="$bid['isWinner'] ? 'ok' : 'info'">{{ $bid['status'] }}</x-bank.badge></td>
                                <td role="cell" class="ledger-money"><span class="ledger-tag">parcelas </span>{{ $bid['count'] }}</td>
                                <td role="cell" class="ledger-money">{{ $bid['share'] }}<span class="ledger-tag"> do crédito</span></td>
                                <td role="cell" class="ledger-money ledger-credit">{{ $bid['amount'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </section>

    @if($closing)
        <section class="sheet mt-10 px-4 py-4" aria-labelledby="closing-title">
            <h2 id="closing-title" class="font-bold">Encerramento do grupo</h2>
            <dl class="mt-2 divide-y divide-rule border-t border-rule text-sm">
                @foreach($closing['refunds'] as $refund)
                    <div wire:key="refund-{{ $refund['quota'] }}" class="flex flex-wrap items-baseline justify-between gap-x-4 py-2"><dt class="text-ink-soft">Restituição da cota {{ $refund['quota'] }}, excluída por atraso</dt><dd class="figure whitespace-nowrap font-semibold">{{ $refund['amount'] }}</dd></div>
                @endforeach
                @if($closing['reserveUsed'])
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4 py-2"><dt class="text-ink-soft">Tirado da reserva para completar cartas</dt><dd class="figure whitespace-nowrap font-semibold">{{ $closing['reserveUsed'] }}</dd></div>
                @endif
                @if($closing['advance'])
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4 py-2"><dt class="text-ink-soft">Adiantado pelo banco, a receber de cota contemplada em atraso</dt><dd class="figure whitespace-nowrap font-semibold">{{ $closing['advance'] }}</dd></div>
                @endif
                <div class="flex flex-wrap items-baseline justify-between gap-x-4 py-2"><dt class="text-ink-soft">Sobra da reserva dividida</dt><dd class="figure whitespace-nowrap font-semibold">{{ $closing['shareTotal'] }}</dd></div>
                @if($closing['share'])
                    <div class="flex flex-wrap items-baseline justify-between gap-x-4 py-2"><dt class="text-ink-soft">Parte de cada uma das {{ $closing['shareCount'] }} cotas que pagaram tudo</dt><dd class="figure whitespace-nowrap font-semibold">{{ $closing['share'] }}</dd></div>
                @endif
            </dl>
            <p class="mt-3 text-sm text-ink-soft">Se a divisão não for exata, os centavos que sobram ficam com a cota de menor número. Nesta simulação só divide a sobra quem pagou todas as parcelas. Num consórcio real ela é rateada entre os ativos, na proporção do que cada um pagou.@if($closing['advance']) Nesta simulação o banco adianta a diferença. Num consórcio real a garantia é executada e o grupo depende da cobrança.@endif</p>
        </section>
    @endif

    <section class="sheet mt-10 px-4 py-4" aria-labelledby="before-title">
        <h2 id="before-title" class="font-bold">Como o grupo estava</h2>
        <dl class="mt-2 grid gap-x-8 text-sm sm:grid-cols-2">
            <div class="flex items-baseline justify-between gap-4 border-t border-rule py-2"><dt class="text-ink-soft">Cotas em dia</dt><dd class="figure font-semibold">{{ $assembly->current_count }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 border-t border-rule py-2"><dt class="text-ink-soft">Cotas em atraso</dt><dd class="figure font-semibold">{{ $assembly->overdue_count }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 border-t border-rule py-2"><dt class="text-ink-soft">Fundo comum antes</dt><dd class="figure whitespace-nowrap font-semibold">{{ $fundBefore }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 border-t border-rule py-2"><dt class="text-ink-soft">Fundo comum depois</dt><dd class="figure whitespace-nowrap font-semibold">{{ $fundAfter }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 border-t border-rule py-2"><dt class="text-ink-soft">Reserva antes</dt><dd class="figure whitespace-nowrap font-semibold">{{ $reserveBefore }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 border-t border-rule py-2"><dt class="text-ink-soft">Reserva depois</dt><dd class="figure whitespace-nowrap font-semibold">{{ $reserveAfter }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 border-t border-rule py-2"><dt class="text-ink-soft">Já contempladas antes</dt><dd class="figure font-semibold">{{ $assembly->contemplated_count }}</dd></div>
        </dl>
    </section>
</div>
