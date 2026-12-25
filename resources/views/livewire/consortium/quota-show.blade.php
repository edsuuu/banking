<div @class(['grid max-w-7xl gap-10', 'xl:grid-cols-[minmax(0,1fr)_19rem] xl:gap-12' => $hasSimulator])>
    <div class="min-w-0">
        <x-bank.header title="Cota {{ $quota->number }}">
            {{ $group->name }}, carta de <b class="figure whitespace-nowrap text-ink">{{ $credit }}</b>
            <x-slot:actions><a wire:navigate href="{{ route('consortium.group', $group->id) }}" class="button button-secondary">Ver o grupo</a></x-slot:actions>
        </x-bank.header>

        @if(session('consortium')) <x-bank.notice tone="ok" class="mb-6">{{ session('consortium') }}</x-bank.notice> @endif
        @if($message)
            <x-bank.notice wire:key="message-{{ $message }}" tone="ok" data-step-title tabindex="-1" class="mb-6 outline-none">{{ $message }} @if($receiptId)<a wire:navigate href="{{ route('receipt.show', $receiptId) }}" class="font-bold underline underline-offset-3">Ver comprovante</a>@endif</x-bank.notice>
        @endif

        @if($quota->isContemplated())
            <section class="sheet mb-8 p-4 sm:p-6" aria-labelledby="letter-title">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="letter-title" class="text-lg font-bold">Contemplada na assembleia {{ $quota->contemplated_assembly }}</h2>
                    <x-bank.badge tone="ok">{{ $quota->contemplation_form->label() }}</x-bank.badge>
                </div>
                <p class="mt-2">A carta de <b class="figure whitespace-nowrap">{{ $credit }}</b> está na sua conta. <a wire:navigate href="{{ route('receipt.show', $quota->credit_transaction_id) }}" class="font-bold text-action underline underline-offset-3">Ver comprovante</a>@if(! $group->isClosed()) As parcelas continuam até o fim.@endif</p>
                <p class="mt-2 text-sm text-ink-soft">Simulação: a carta cai na conta na hora. Num consórcio real o pagamento vai direto ao vendedor; em dinheiro, em regra só após 180 dias da contemplação e com a cota quitada.</p>
            </section>
        @endif

        @if($refund)
            <section class="sheet mb-8 p-4 sm:p-6" aria-labelledby="refund-title">
                <h2 id="refund-title" class="text-lg font-bold">Restituição de <span class="figure whitespace-nowrap">{{ $refund }}</span></h2>
                <p class="mt-2">O grupo encerrou com esta cota em atraso e sem contemplação. Você recebeu de volta o que pôs no fundo comum. A taxa e a reserva não voltam.</p>
                <p class="mt-2 text-sm text-ink-soft">Num consórcio real o excluído concorre à contemplação para receber antes; aqui recebe no encerramento.</p>
            </section>
        @endif

        @if($reserveShare)
            <x-bank.notice tone="ok" class="mb-8">O grupo encerrou, e a sua parte da sobra do fundo de reserva foi de <b class="figure whitespace-nowrap">{{ $reserveShare }}</b>. Nesta simulação só divide a sobra quem pagou todas as parcelas. Num consórcio real ela é rateada entre os ativos, na proporção do que cada um pagou.</x-bank.notice>
        @elseif($group->isClosed() && ! $refund)
            <x-bank.notice class="mb-8">O grupo encerrou em <span class="figure">{{ $group->closed_on->format('d/m/Y') }}</span>. Esta cota não entrou na divisão da reserva: ou faltou parcela, ou não sobrou nada para dividir.</x-bank.notice>
        @endif

        <section class="sheet px-4 py-4" aria-labelledby="summary-title">
            <h2 id="summary-title" class="font-bold">Situação</h2>
            <dl class="statement-sum">
                <div><dt>Próxima assembleia</dt><dd class="figure">{{ $nextAssembly ?? 'Nenhuma' }}</dd></div>
                <div><dt>Parcelas pagas</dt><dd class="figure">{{ $paidCount }} de {{ $installmentCount }}</dd></div>
                <div><dt>Crédito já pago</dt><dd class="figure">{{ $paidShare }}</dd></div>
                <div class="statement-total"><dt>{{ $refund ? 'Deixou de pagar' : 'Falta pagar' }}</dt><dd class="figure">{{ $owed }}</dd></div>
            </dl>
        </section>

        @if(count($payable) > 0)
            <section aria-labelledby="payable-title" class="mt-10">
                <h2 id="payable-title" class="text-lg font-bold">Parcelas para pagar</h2>
                @if($isLate)
                    @if($quota->isContemplated())
                        <x-bank.notice tone="warn" class="mt-3">Esta cota já recebeu a carta, e as parcelas continuam devidas. Com parcela em aberto no encerramento, ela não divide a sobra da reserva. Num consórcio real a garantia é executada.</x-bank.notice>
                    @else
                        <x-bank.notice tone="warn" class="mt-3">Cota em atraso não entra no sorteio nem dá lance. Num consórcio real, três vencimentos sem pagar levam à exclusão do grupo. Aqui a cota só deixa de concorrer até você pagar o que venceu.</x-bank.notice>
                    @endif
                @endif
                <div class="mt-3 grid gap-4 md:grid-cols-2">
                    @foreach($payable as $installment)
                        <article wire:key="payable-{{ $installment['number'] }}" class="sheet flex flex-col px-4 py-4">
                            <div class="flex flex-wrap items-baseline justify-between gap-2">
                                <h3 class="font-bold">Parcela {{ $installment['number'] }}, de <span class="figure">{{ $installment['dueDate'] }}</span></h3>
                                <x-bank.badge :tone="$installment['isLate'] ? 'error' : 'info'">{{ $installment['isLate'] ? 'Atrasada' : 'A vencer' }}</x-bank.badge>
                            </div>
                            @include('livewire.consortium.parts', ['parts' => $installment['parts'], 'total' => $installment['total'], 'share' => $installment['share']])
                            @error("payment.{$installment['number']}") <x-bank.notice tone="error" class="mt-3">{{ $message }}</x-bank.notice> @enderror
                            <div class="mt-auto pt-4"><x-bank.button wire:click="pay({{ $installment['number'] }})" class="w-full" target="pay({{ $installment['number'] }})" loading="Pagando...">Pagar parcela {{ $installment['number'] }}</x-bank.button></div>
                        </article>
                    @endforeach
                </div>
                <p class="mt-3 max-w-3xl text-sm text-ink-soft">No vencimento a parcela sai sozinha do saldo. Se faltar dinheiro nesse dia, você paga por aqui. Esta simulação não cobra multa nem juros da parcela de consórcio. Contratos reais costumam prever.</p>
            </section>
        @endif

        @if(! $quota->isContemplated() && ! $group->isClosed())
            <section class="mt-10" aria-labelledby="bid-title">
                <h2 id="bid-title" class="text-lg font-bold">Lance</h2>
                <p class="mt-1 max-w-3xl text-ink-soft">Você oferece as últimas parcelas da cota. Se o lance vencer, elas ficam pagas e a carta sai. Se perder, o valor volta inteiro.</p>
                @if($held)
                    <div class="sheet mt-4 p-4 sm:p-6">
                        <p class="text-sm text-ink-soft">Retido até a assembleia {{ $held['assembly'] }}, em <span class="figure">{{ $nextAssembly }}</span></p>
                        <p class="figure mt-1 text-3xl font-semibold">{{ $held['amount'] }}</p>
                        <p class="mt-1 text-sm">{{ $held['count'] }} {{ $held['count'] === 1 ? 'parcela' : 'parcelas' }}, <span class="figure">{{ $held['share'] }}</span> do crédito</p>
                        @error('installments') <x-bank.notice tone="error" class="mt-4">{{ $message }}</x-bank.notice> @enderror
                        <x-bank.button wire:click="cancelBid" variant="danger" class="mt-5 max-sm:w-full" target="cancelBid" loading="Cancelando...">Cancelar lance</x-bank.button>
                    </div>
                @elseif($offer)
                    <form wire:submit="bid" class="sheet mt-4 grid items-start gap-x-10 gap-y-5 p-4 sm:p-6 md:grid-cols-2">
                        <x-bank.field name="installments" label="Quantas parcelas" modifiers=".live.debounce.300ms" type="number" min="1" :max="$offer['maximum']" step="1" inputmode="numeric" class="field-figure" hint="De 1 a {{ $offer['maximum'] }}" />
                        <div wire:loading.class="opacity-50" wire:target="installments" aria-live="polite">
                            <p class="text-sm text-ink-soft">Valor do lance</p>
                            @if($offer['amount'])
                                <p class="figure text-3xl font-semibold">{{ $offer['amount'] }}</p>
                                <p class="mt-1 text-sm">Paga {{ $offer['which'] }} parcela, <span class="figure">{{ $offer['share'] }}</span> do crédito</p>
                            @else
                                <p class="mt-1">Escolha de 1 a {{ $offer['maximum'] }} parcelas para ver o valor.</p>
                            @endif
                        </div>
                        <p class="text-sm text-ink-soft md:col-span-2">O lance sai do saldo da conta. Não há lance embutido nesta simulação. Deixe no saldo também a parcela do mês: sem ela paga, a cota não concorre e o lance volta.</p>
                        <x-bank.button type="submit" class="md:col-span-2 md:justify-self-start" target="bid" loading="Retendo...">Dar lance</x-bank.button>
                    </form>
                @else
                    <x-bank.notice class="mt-4">{{ $refusal }}</x-bank.notice>
                @endif
            </section>
        @endif

        @if(count($pastBids) > 0)
            <section class="mt-8" aria-labelledby="past-title">
                <h2 id="past-title" class="mb-3 font-bold">Lances anteriores</h2>
                <ul class="sheet divide-y divide-rule text-sm">
                    @foreach($pastBids as $bid)
                        <li wire:key="past-{{ $bid['id'] }}" class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 px-4 py-3">
                            <span>Assembleia {{ $bid['assembly'] }} <span class="text-ink-soft">· {{ $bid['count'] }} {{ $bid['count'] === 1 ? 'parcela' : 'parcelas' }}, {{ $bid['share'] }} do crédito</span></span>
                            <span class="flex items-baseline gap-3"><span class="figure font-semibold">{{ $bid['amount'] }}</span><x-bank.badge :tone="$bid['tone']">{{ $bid['status'] }}</x-bank.badge></span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="mt-10" aria-labelledby="rows-title">
            <h2 id="rows-title" class="mb-3 text-lg font-bold">Todas as parcelas</h2>
            <div class="sheet">
                <table role="table" class="ledger">
                    <caption class="sr-only">Parcelas da cota</caption>
                    <thead role="rowgroup">
                        <tr role="row">
                            <th role="columnheader" scope="col" class="ledger-day">Vencimento</th>
                            <th role="columnheader" scope="col" class="ledger-memo">Parcela</th>
                            <th role="columnheader" scope="col" class="ledger-money">Fundo comum</th>
                            <th role="columnheader" scope="col" class="ledger-money">Reserva</th>
                            <th role="columnheader" scope="col" class="ledger-money">Taxa</th>
                            <th role="columnheader" scope="col" class="ledger-money">Total</th>
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        @foreach($rows as $row)
                            <tr role="row" wire:key="row-{{ $row['number'] }}">
                                <th role="rowheader" scope="row" class="ledger-day figure">{{ $row['dueDate'] }}</th>
                                <td role="cell" class="ledger-memo">
                                    <span class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <span class="figure font-semibold">{{ $row['number'] }}ª</span>
                                        <x-bank.badge :tone="$row['tone']">{{ $row['status'] }}</x-bank.badge>
                                        @if($row['byBid'])
                                            <span class="text-ink-soft">quitada pelo lance em {{ $row['paidOn'] }}</span>
                                        @elseif($row['receiptUrl'])
                                            <a wire:navigate href="{{ $row['receiptUrl'] }}" class="font-semibold text-action underline underline-offset-3" aria-label="em {{ $row['paidOn'] }}, comprovante da parcela {{ $row['number'] }}">em {{ $row['paidOn'] }}</a>
                                        @endif
                                    </span>
                                </td>
                                <td role="cell" class="ledger-money"><span class="ledger-tag">fundo </span>{{ $row['fund'] }}</td>
                                <td role="cell" class="ledger-money"><span class="ledger-tag">reserva </span>{{ $row['reserve'] }}</td>
                                <td role="cell" class="ledger-money"><span class="ledger-tag">taxa </span>{{ $row['fee'] }}</td>
                                <td role="cell" class="ledger-money ledger-credit"><span class="ledger-tag">total </span>{{ $row['total'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    @if($hasSimulator) <livewire:consortium.hold-assembly :group="$group->id" :key="'hold-'.$group->nextAssembly()" /> @endif
</div>
