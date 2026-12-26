<div class="max-w-6xl">
    <x-bank.header title="Fatura de {{ $invoice['month'] }}">
        <span class="flex flex-wrap items-center gap-3">Cartão final <span class="figure">{{ $last4 }}</span> <x-bank.badge :tone="$invoice['tone']">{{ $invoice['status'] }}</x-bank.badge></span>
        <x-slot:actions><a wire:navigate href="{{ route('cards.index') }}" class="button button-secondary">Voltar ao cartão</a></x-slot:actions>
    </x-bank.header>

    @if($wasJustPaid && $receiptId)
        <x-bank.notice tone="ok" data-step-title tabindex="-1" class="mb-6 outline-none">Fatura paga. O limite já voltou. <a wire:navigate href="{{ route('receipt.show', $receiptId) }}" class="font-bold underline underline-offset-3">Ver comprovante</a></x-bank.notice>
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_19rem]">
        <section aria-label="Linhas da fatura" class="sheet min-w-0 overflow-hidden">
            @if($items === [])
                <x-bank.empty title="Nenhuma linha nesta fatura">Compra confirmada pela loja, estorno e pagamento aparecem aqui.</x-bank.empty>
            @else
                <table role="table" class="ledger ledger-pair">
                    <caption class="sr-only">Linhas da fatura de {{ $invoice['month'] }}</caption>
                    <thead role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col" class="ledger-day">Data</th>
                            <th role="columnheader" scope="col" class="ledger-memo">Descrição</th>
                            <th role="columnheader" scope="col" class="ledger-money">Valor, em R$</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @foreach($items as $item)
                            <tr role="row" wire:key="item-{{ $item['id'] }}">
                                <th role="rowheader" scope="row" class="ledger-day figure">{{ $item['date'] }}</th>
                                <td role="cell" class="ledger-memo">{{ $item['description'] }}</td>
                                <td role="cell" @class(['ledger-money font-semibold', 'text-ok' => $item['isCredit']])>{{ $item['amount'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section aria-labelledby="invoice-summary" class="sheet px-4 py-4 max-lg:sticky max-lg:bottom-[calc(4.25rem+env(safe-area-inset-bottom))]">
            <h2 id="invoice-summary" class="sr-only">Resumo</h2>
            <dl class="space-y-1 text-sm">
                <div class="flex items-baseline justify-between gap-4 max-md:hidden"><dt class="text-ink-soft">Compras e débitos</dt><dd class="figure font-semibold whitespace-nowrap">{{ $charges }}</dd></div>
                <div class="flex items-baseline justify-between gap-4 max-md:hidden"><dt class="text-ink-soft">Pagamentos e créditos</dt><dd class="figure font-semibold whitespace-nowrap">{{ $credits }}</dd></div>
                <div class="flex items-baseline justify-between gap-4"><dt class="text-ink-soft">{{ $invoice['isOpen'] ? 'Fecha em' : 'Fechamento' }}</dt><dd class="figure font-semibold">{{ $invoice['closesOn'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-4"><dt class="text-ink-soft">Vencimento</dt><dd class="figure font-semibold">{{ $invoice['dueOn'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-4 border-t border-ink pt-2"><dt class="font-semibold">{{ $invoice['isPaid'] ? 'Falta pagar' : 'Total' }}</dt><dd class="figure text-lg font-semibold whitespace-nowrap" data-testid="invoice-total">{{ $invoice['total'] }}</dd></div>
            </dl>
            @error('payment') <x-bank.notice tone="error" class="mt-3">{{ $message }}</x-bank.notice> @enderror
            @if($invoice['isPayable'])
                <x-bank.button wire:click="pay" class="mt-3 w-full" target="pay" loading="Pagando...">Pagar {{ $invoice['total'] }}</x-bank.button>
            @elseif($receiptId && ! $wasJustPaid)
                <a wire:navigate href="{{ route('receipt.show', $receiptId) }}" class="button button-secondary mt-3 w-full">Ver comprovante</a>
            @endif
        </section>
    </div>
</div>
