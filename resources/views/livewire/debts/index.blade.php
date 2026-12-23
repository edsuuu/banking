<div class="max-w-6xl">
    <x-bank.header title="Dívidas">O que está em atraso, com multa e mora até <span class="figure">{{ $today }}</span></x-bank.header>

    @if(count($debts) === 0)
        <div class="sheet"><x-bank.empty title="Nenhuma parcela em atraso">Quando uma parcela de empréstimo passa do vencimento sem pagamento, ela aparece aqui com os encargos e com as opções de acordo.</x-bank.empty></div>
    @else
        <p class="text-ink-soft">Total em atraso hoje</p>
        <div class="figure-fit mt-1 [--figure-size:3.5rem]"><p class="figure font-semibold" style="--characters: {{ mb_strlen($total) }}">{{ $total }}</p></div>

        @foreach($debts as $debt)
            <section wire:key="debt-{{ $debt['identifier'] }}" class="mt-8" aria-labelledby="debt-{{ $debt['identifier'] }}">
                <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                    <h2 id="debt-{{ $debt['identifier'] }}" class="figure text-lg font-bold">{{ $debt['identifier'] }}</h2>
                    <p class="text-ink-soft">Total <b class="figure whitespace-nowrap text-ink">{{ $debt['total'] }}</b></p>
                </div>
                <div class="sheet mt-3">
                    <table role="table" class="ledger">
                        <caption class="sr-only">Parcelas em atraso do contrato {{ $debt['identifier'] }}</caption>
                        <thead role="rowgroup">
                            <tr role="row">
                                <th role="columnheader" scope="col" class="ledger-day">Venceu em</th>
                                <th role="columnheader" scope="col" class="ledger-memo">Parcela</th>
                                <th role="columnheader" scope="col" class="ledger-money">Valor</th>
                                <th role="columnheader" scope="col" class="ledger-money">Multa</th>
                                <th role="columnheader" scope="col" class="ledger-money">Mora</th>
                                <th role="columnheader" scope="col" class="ledger-money">Falta hoje</th>
                            </tr>
                        </thead>
                        <tbody role="rowgroup">
                            @foreach($debt['rows'] as $row)
                                <tr role="row" wire:key="{{ $debt['identifier'] }}-{{ $row['number'] }}">
                                    <th role="rowheader" scope="row" class="ledger-day figure">{{ $row['dueDate'] }}</th>
                                    <td role="cell" class="ledger-memo">
                                        <span class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <span class="figure font-semibold">{{ $row['number'] }}ª</span>
                                            <span class="text-ink-soft">há {{ $row['lateDays'] }} {{ $row['lateDays'] === 1 ? 'dia' : 'dias' }}</span>
                                            @if($row['paid'])<span>já pago <b class="figure whitespace-nowrap">{{ $row['paid'] }}</b></span>@endif
                                        </span>
                                    </td>
                                    <td role="cell" class="ledger-money"><span class="ledger-tag">valor </span>{{ $row['amount'] }}</td>
                                    <td role="cell" class="ledger-money"><span class="ledger-tag">multa </span>{{ $row['fee'] }}</td>
                                    <td role="cell" class="ledger-money"><span class="ledger-tag">mora </span>{{ $row['lateInterest'] }}</td>
                                    <td role="cell" class="ledger-money ledger-credit"><span class="ledger-tag">falta hoje </span>{{ $row['total'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    <a wire:navigate href="{{ $debt['proposeUrl'] }}" class="button button-primary max-sm:w-full">Ver acordo do {{ $debt['identifier'] }}</a>
                    <a wire:navigate href="{{ $debt['loanUrl'] }}" class="button button-secondary max-sm:w-full">Pagar parcela sem acordo</a>
                </div>
            </section>
        @endforeach
    @endif

    @if(count($agreements) > 0)
        <section aria-labelledby="agreements-title" class="mt-10">
            <h2 id="agreements-title" class="mb-3 text-lg font-bold">Acordos e propostas</h2>
            <ul class="sheet divide-y divide-rule">
                @foreach($agreements as $agreement)
                    <li wire:key="agreement-{{ $agreement['identifier'] }}">
                        <a wire:navigate href="{{ $agreement['url'] }}" class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 px-4 py-4 hover:bg-action/5">
                            <span class="figure font-semibold">{{ $agreement['identifier'] }}</span>
                            <span class="figure font-semibold">{{ $agreement['total'] }}</span>
                            <span class="w-full text-sm text-ink-soft sm:w-auto sm:grow">{{ $agreement['terms'] }} · contrato {{ $agreement['loan'] }} · {{ $agreement['date'] }}</span>
                            <x-bank.badge :tone="$agreement['tone']">{{ $agreement['status'] }}</x-bank.badge>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <p class="mt-8 max-w-3xl text-sm text-ink-soft">Se as parcelas não cabem na sua renda, a lei prevê uma renegociação com todos os credores, em órgão de defesa do consumidor ou na Justiça. Este simulador não faz isso e não avalia sua renda.</p>
</div>
