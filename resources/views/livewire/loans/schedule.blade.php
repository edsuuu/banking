<table role="table" class="ledger">
    <caption class="sr-only">{{ $caption }}</caption>
    <thead role="rowgroup">
        <tr role="row">
            <th role="columnheader" scope="col" class="ledger-day">Vencimento</th>
            <th role="columnheader" scope="col" class="ledger-memo">Parcela</th>
            <th role="columnheader" scope="col" class="ledger-money">Amortização</th>
            <th role="columnheader" scope="col" class="ledger-money">Juros</th>
            <th role="columnheader" scope="col" class="ledger-money">Total</th>
            <th role="columnheader" scope="col" class="ledger-money">Saldo devedor</th>
        </tr>
    </thead>
    <tbody role="rowgroup">
        @foreach($rows as $row)
            <tr role="row" wire:key="installment-{{ $row['number'] }}">
                <th role="rowheader" scope="row" class="ledger-day figure">{{ $row['dueDate'] }}</th>
                <td role="cell" class="ledger-memo">
                    <span class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="figure font-semibold">{{ $row['number'] }}ª</span>
                        @isset($row['status'])
                            <x-bank.badge :tone="$row['tone']">{{ $row['status'] }}</x-bank.badge>
                            @if($row['receiptUrl'])
                                <a wire:navigate href="{{ $row['receiptUrl'] }}" class="font-semibold text-action underline underline-offset-3" aria-label="em {{ $row['paidOn'] }}, comprovante da parcela {{ $row['number'] }}">em {{ $row['paidOn'] }}</a>
                            @elseif($row['paidOn'])
                                <span class="text-ink-soft">em {{ $row['paidOn'] }}</span>
                            @endif
                            @if($row['paidCharges'])<span class="text-ink-soft">+ {{ $row['paidCharges'] }} de encargos</span>@endif
                        @endisset
                    </span>
                </td>
                <td role="cell" class="ledger-money"><span class="ledger-tag">amortização </span>{{ $row['amortization'] }}</td>
                <td role="cell" class="ledger-money"><span class="ledger-tag">juros </span>{{ $row['interest'] }}</td>
                <td role="cell" class="ledger-money ledger-credit"><span class="ledger-tag">total </span>{{ $row['total'] }}</td>
                <td role="cell" class="ledger-money ledger-balance"><span class="ledger-tag">saldo </span>{{ $row['balance'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
