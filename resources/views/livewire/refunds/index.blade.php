<div class="max-w-7xl">
    <x-bank.header title="Reembolsos">O que voltou e o que pode voltar para você, dos últimos {{ $days }} dias</x-bank.header>

    <section aria-label="Reembolsos" class="sheet overflow-hidden">
        @if($rows === [])
            <x-bank.empty title="Nenhum reembolso nos últimos {{ $days }} dias">Pix devolvido, Pix contestado, compra cancelada, estorno e compra contestada aparecem aqui.</x-bank.empty>
        @else
            <table role="table" class="ledger ledger-pair refunds">
                <caption class="sr-only">Reembolsos, do mais novo para o mais velho</caption>
                <thead role="rowgroup">
                    <tr role="row">
                        <th role="columnheader" scope="col" class="ledger-day">Data</th>
                        <th role="columnheader" scope="col" class="ledger-memo">O quê</th>
                        <th role="columnheader" scope="col" class="ledger-money">Valor</th>
                        <th role="columnheader" scope="col">Estado</th>
                        <th role="columnheader" scope="col">Prazo</th>
                    </tr>
                </thead>
                <tbody role="rowgroup">
                    @foreach($rows as $row)
                        <tr role="row">
                            <th role="rowheader" scope="row" class="ledger-day figure">{{ $row['date']->format('d/m/Y') }}</th>
                            <td role="cell" class="ledger-memo">
                                @if($row['url'])<a wire:navigate href="{{ $row['url'] }}" class="font-semibold">{{ $row['what'] }}</a>@else<span class="font-semibold">{{ $row['what'] }}</span>@endif
                                <span class="block text-ink-soft">{{ $row['who'] }}</span>
                            </td>
                            <td role="cell" class="ledger-money font-semibold">{{ $row['amount'] }}</td>
                            <td role="cell" class="refund-status"><x-bank.badge :tone="$row['tone']" class="whitespace-normal!">{{ $row['status'] }}</x-bank.badge></td>
                            <td role="cell" class="refund-deadline text-ink-soft">{{ $row['deadline'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>
