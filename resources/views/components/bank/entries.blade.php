@props(['entries', 'caption' => 'Lançamentos, do mais novo para o mais antigo'])

<table role="table" {{ $attributes->class('ledger') }}>
    <caption class="sr-only">{{ $caption }}</caption>
    <thead role="rowgroup">
        <tr role="row">
            <th role="columnheader" scope="col" class="ledger-day">Data</th>
            <th role="columnheader" scope="col" class="ledger-memo">Histórico</th>
            <th role="columnheader" scope="col" class="ledger-money">Débito</th>
            <th role="columnheader" scope="col" class="ledger-money">Crédito</th>
            <th role="columnheader" scope="col" class="ledger-money">Saldo</th>
        </tr>
    </thead>
    @foreach(collect($entries)->groupBy(fn ($entry) => $entry->transaction->business_date->format('d/m/Y')) as $day => $lines)
        <tbody role="rowgroup" wire:key="day-{{ $day }}">
            @foreach($lines as $entry)
                <tr role="row" wire:key="entry-{{ $entry->id }}" data-line>
                    @if($loop->first)
                        <th role="rowheader" scope="rowgroup" rowspan="{{ $lines->count() }}" class="ledger-day figure">{{ $day }}</th>
                    @endif
                    <td role="cell" class="ledger-memo"><a wire:navigate href="{{ route('receipt.show', $entry->ledger_transaction_id) }}">{{ $entry->memo }}</a></td>
                    @if($entry->isCredit())
                        <td role="cell" class="ledger-money"></td>
                        <td role="cell" class="ledger-money ledger-credit">{{ $entry->signedAmount() }}</td>
                    @else
                        <td role="cell" class="ledger-money ledger-debit">{{ $entry->signedAmount() }}</td>
                        <td role="cell" class="ledger-money"></td>
                    @endif
                    <td role="cell" class="ledger-money ledger-balance"><span class="ledger-tag">saldo </span>{{ $entry->balanceAfter() }}</td>
                </tr>
            @endforeach
        </tbody>
    @endforeach
</table>
