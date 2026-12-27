<div class="max-w-7xl">
    <x-bank.header title="Cartão">Crédito simulado: nenhuma bandeira e nenhuma loja de verdade.</x-bank.header>

    @if($done)
        <x-bank.notice wire:key="done-{{ $done }}" tone="ok" data-step-title tabindex="-1" class="mb-6 outline-none">{{ $done }} @if($receiptId)<a wire:navigate href="{{ route('receipt.show', $receiptId) }}" class="font-bold underline underline-offset-3">Ver comprovante</a>@endif</x-bank.notice>
    @endif

    @foreach($toPay as $invoice)
        <x-bank.notice wire:key="to-pay-{{ $invoice['id'] }}" :tone="$invoice['isOverdue'] ? 'error' : 'warn'" class="mb-6">
            @if($invoice['isOverdue'])
                A fatura de {{ $invoice['total'] }} venceu em {{ $invoice['dueOn'] }}. O cartão não aceita compra nova enquanto ela não for paga.
            @else
                A fatura de {{ $invoice['total'] }} fechou e vence em {{ $invoice['dueOn'] }}.
            @endif
            <a wire:navigate href="{{ route('cards.invoice', $invoice['id']) }}" class="font-bold underline underline-offset-3">Ver e pagar</a>
        </x-bank.notice>
    @endforeach

    <div class="grid items-start gap-x-10 gap-y-10 xl:grid-cols-[22rem_minmax(0,1fr)] xl:grid-rows-[auto_1fr]">
        <section aria-label="Cartão e limite" class="grid items-start gap-6 md:grid-cols-2 xl:grid-cols-1">
            <div @class(['credit-card', 'credit-card-blocked' => $isBlocked])>
                <div class="flex items-start justify-between gap-3">
                    <span class="text-lg font-bold">FinPay</span>
                    <span class="text-sm font-semibold">{{ $isBlocked ? 'Bloqueado' : 'Crédito' }}</span>
                </div>
                <p class="figure text-lg tracking-wide sm:text-xl"><span aria-hidden="true">•••• •••• •••• </span><span class="sr-only">Cartão final </span>{{ $last4 }}</p>
                <div class="flex items-end justify-between gap-3 text-sm">
                    <span class="min-w-0 truncate font-semibold" title="{{ $holderName }}">{{ $holderName }}</span>
                    <span class="shrink-0">Simulada</span>
                </div>
            </div>

            <div>
                <p class="text-sm font-semibold text-ink-soft">Limite disponível</p>
                <p class="figure text-2xl font-semibold" data-testid="card-available">{{ $available }}</p>
                <div class="mt-2 h-3 overflow-hidden rounded-field border border-rule-strong bg-paper" aria-hidden="true"><div class="h-full bg-ink" style="width: {{ $usedPercent }}%"></div></div>
                <dl class="mt-2 space-y-1 text-sm">
                    <div class="flex items-baseline justify-between gap-4"><dt class="text-ink-soft">Em uso</dt><dd class="figure font-semibold" data-testid="card-used">{{ $used }}</dd></div>
                    <div class="flex items-baseline justify-between gap-4"><dt class="text-ink-soft">Limite total</dt><dd class="figure font-semibold">{{ $limit }}</dd></div>
                </dl>
                @if($contestedLimit)<p class="mt-2 text-sm text-ink-soft"><span class="figure whitespace-nowrap">{{ $contestedLimit }}</span> em contestação. O limite só volta se você ganhar.</p>@endif

                @if($heldCredit)
                    <p class="mt-4 border-t border-rule pt-4 text-sm">Há <b class="figure whitespace-nowrap">{{ $heldCredit }}</b> de crédito provisório. Ele abate a fatura, mas só vai para a conta se você ganhar a contestação.</p>
                @endif
                @error('credit') <x-bank.notice tone="error" class="mt-3">{{ $message }}</x-bank.notice> @enderror
                @if($credit)
                    <div class="mt-4 border-t border-rule pt-4">
                        <p class="text-sm">Você tem <b class="figure whitespace-nowrap">{{ $credit }}</b> de crédito no cartão. Ele abate as próximas compras, ou vai para a conta agora.</p>
                        <x-bank.button wire:click="receiveCredit" variant="secondary" class="mt-3 w-full" target="receiveCredit" loading="Recebendo...">Receber crédito na conta</x-bank.button>
                    </div>
                @endif

                @error('card') <x-bank.notice tone="error" class="mt-4">{{ $message }}</x-bank.notice> @enderror
                @if($isBlocked)
                    <x-bank.button wire:click="unblock" class="mt-4 w-full" target="unblock" loading="Desbloqueando...">Desbloquear cartão</x-bank.button>
                    <p class="mt-2 text-sm text-ink-soft">Compra autorizada antes do bloqueio ainda pode entrar na fatura.</p>
                @else
                    <x-bank.button wire:click="block" variant="danger" class="mt-4 w-full" target="block" loading="Bloqueando...">Bloquear cartão</x-bank.button>
                @endif
            </div>
        </section>

        <div class="min-w-0 space-y-10 xl:col-start-2 xl:row-span-2 xl:row-start-1">
            <section aria-labelledby="open-title" class="sheet px-4 py-4">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="open-title" class="font-bold">Fatura aberta, de <span class="figure">{{ $openInvoice['month'] }}</span></h2>
                    <a wire:navigate href="{{ route('cards.invoice', $openInvoice['id']) }}" class="inline-flex min-h-11 items-center font-semibold text-action underline underline-offset-4">Ver linhas</a>
                </div>
                <dl class="statement-sum">
                    <div><dt>Fecha em</dt><dd class="figure">{{ $openInvoice['closesOn'] }}</dd></div>
                    <div><dt>Vence em</dt><dd class="figure">{{ $openInvoice['dueOn'] }}</dd></div>
                    <div class="statement-total"><dt>Total até agora</dt><dd class="figure" data-testid="open-invoice">{{ $openInvoice['total'] }}</dd></div>
                </dl>
            </section>

            <section aria-labelledby="purchases-title">
                <h2 id="purchases-title" class="text-lg font-bold">Compras</h2>
                <p class="mb-3 text-sm text-ink-soft">Dá para cancelar até a loja confirmar. Depois, o caminho é contestar.</p>
                <div class="sheet overflow-hidden">
                    @if($purchases === [])
                        <x-bank.empty title="Nenhuma compra ainda">Quando uma loja passar o cartão, a compra aparece aqui, mesmo a recusada.</x-bank.empty>
                    @else
                        <table role="table" class="ledger ledger-pair">
                            <caption class="sr-only">Compras no cartão, da mais nova para a mais velha</caption>
                            <thead role="rowgroup">
                                <tr role="row">
                                    <th role="columnheader" scope="col" class="ledger-day">Data</th>
                                    <th role="columnheader" scope="col" class="ledger-memo">Loja</th>
                                    <th role="columnheader" scope="col" class="ledger-money">Valor, em R$</th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                                @foreach($purchases as $purchase)
                                    <tr role="row" wire:key="purchase-{{ $purchase['id'] }}">
                                        <th role="rowheader" scope="row" class="ledger-day figure">{{ $purchase['date'] }}</th>
                                        <td role="cell" class="ledger-memo">
                                            <span class="font-semibold">{{ $purchase['merchant'] }}</span>
                                            <span class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-ink-soft">
                                                <x-bank.badge :tone="$purchase['tone']">{{ $purchase['status'] }}</x-bank.badge>
                                                <span>{{ $purchase['installments'] }}</span>
                                                @if($purchase['refunded'])<span>estornado <span class="figure whitespace-nowrap">{{ $purchase['refunded'] }}</span></span>@endif
                                                @if($purchase['disputed'])<span>contestado <span class="figure whitespace-nowrap">{{ $purchase['disputed'] }}</span></span>@endif
                                                @if($purchase['disputeLabel'])<a wire:navigate href="{{ route('cards.dispute', $purchase['id']) }}" class="inline-flex min-h-11 items-center font-semibold text-action underline underline-offset-4" aria-label="{{ $purchase['disputeLabel'] }}, compra em {{ $purchase['merchant'] }}">{{ $purchase['disputeLabel'] }}</a>@endif
                                                @if($purchase['isCancellable'])<x-bank.button wire:click="cancelPurchase({{ $purchase['id'] }})" wire:confirm="Cancelar a compra de R$ {{ $purchase['amount'] }} em {{ $purchase['merchant'] }}? O limite volta inteiro e a loja não consegue mais confirmar." variant="danger" target="cancelPurchase({{ $purchase['id'] }})" loading="Cancelando..." aria-label="Cancelar compra, {{ $purchase['merchant'] }}">Cancelar compra</x-bank.button>@endif
                                            </span>
                                            @error("cancellation.{$purchase['id']}") <x-bank.notice tone="error" class="mt-2">{{ $message }}</x-bank.notice> @enderror
                                        </td>
                                        <td role="cell" class="ledger-money font-semibold">{{ $purchase['amount'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if(count($purchases) === $purchasesShown)
                            <p class="border-t border-rule px-4 py-3 text-sm text-ink-soft">Só as {{ $purchasesShown }} últimas. As mais antigas estão nas faturas.</p>
                        @endif
                    @endif
                </div>
            </section>

            @foreach($invoiceLists as $title => $invoices)
                <section wire:key="{{ $title }}" aria-label="{{ $title }}">
                    <h2 class="mb-3 text-lg font-bold">{{ $title }}</h2>
                    <ul class="sheet divide-y divide-rule overflow-hidden">
                        @foreach($invoices as $invoice)
                            <li wire:key="invoice-{{ $invoice['id'] }}">
                                <a wire:navigate href="{{ route('cards.invoice', $invoice['id']) }}" class="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-6 gap-y-1 px-4 py-3 hover:bg-action/5 sm:grid-cols-[6rem_minmax(0,1fr)_auto_7rem]">
                                    <span class="figure font-semibold">{{ $invoice['month'] }}</span>
                                    <span class="figure font-semibold sm:order-last sm:text-right">{{ $invoice['total'] }}</span>
                                    <span class="text-sm text-ink-soft">vence em <span class="figure">{{ $invoice['dueOn'] }}</span></span>
                                    <span class="text-right"><x-bank.badge :tone="$invoice['tone']">{{ $invoice['status'] }}</x-bank.badge></span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>

        @if($store)
            @include('livewire.cards.store')
        @endif
    </div>
</div>
