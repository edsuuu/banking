<div class="max-w-5xl">
    <x-bank.header :title="$agreement->identifier()">
        @if($acceptedAt)
            Acordo do contrato <a wire:navigate href="{{ $loanUrl }}" class="figure font-semibold text-action underline underline-offset-3">{{ $loanIdentifier }}</a>, aceito em <span class="figure">{{ $acceptedAt }}</span>
        @else
            Proposta para o contrato <a wire:navigate href="{{ $loanUrl }}" class="figure font-semibold text-action underline underline-offset-3">{{ $loanIdentifier }}</a>, válida até <span class="figure">{{ $agreement->valid_until->format('d/m/Y') }}</span>
        @endif
        <x-slot:actions><a wire:navigate href="{{ route('debts.index') }}" class="button button-secondary">Todas as dívidas</a></x-slot:actions>
    </x-bank.header>

    @if($receiptId)
        <x-bank.notice wire:key="done-{{ $receiptId }}" tone="ok" data-step-title tabindex="-1" class="mb-6 outline-none">{{ $done }} <a wire:navigate href="{{ route('receipt.show', $receiptId) }}" class="font-bold underline underline-offset-3">Ver comprovante</a></x-bank.notice>
    @endif

    @switch($agreement->status->value)
        @case('proposed')
            @if($whyItFell)
                <x-bank.notice tone="warn" class="mb-6">{{ $whyItFell }} Nada foi cobrado. <a wire:navigate href="{{ route('debts.index') }}" class="font-bold underline underline-offset-3">Ver o que está em atraso hoje</a></x-bank.notice>
            @else
                <p class="text-ink-soft">Sai do seu saldo no aceite</p>
                <div class="figure-fit mt-1 [--figure-size:3.5rem]"><p class="figure font-semibold" style="--characters: {{ mb_strlen($quote['downPayment']) }}">{{ $quote['downPayment'] }}</p></div>
                @if($quote['count'] > 0)
                    <p class="mt-2 text-ink-soft">Depois, {{ $quote['count'] }} parcelas: a primeira de <b class="figure whitespace-nowrap text-ink">{{ $quote['firstAmount'] }}</b> em <span class="figure">{{ $quote['firstDate'] }}</span> e a última de <b class="figure whitespace-nowrap text-ink">{{ $quote['lastAmount'] }}</b> em <span class="figure">{{ $quote['lastDate'] }}</span>.</p>
                @endif
            @endif
            @break
        @case('fulfilled')
            <x-bank.notice tone="ok" class="mb-6">Cumprido em <span class="figure">{{ $agreement->closed_on->format('d/m/Y') }}</span>. A dívida ({{ $covered }}) terminou, e o desconto de <span class="figure whitespace-nowrap">{{ $quote['discount'] }}</span> ficou valendo.</x-bank.notice>
            @break
        @case('broken')
            <x-bank.notice tone="error" role="status" class="mb-6">Quebrado em <span class="figure">{{ $agreement->closed_on->format('d/m/Y') }}</span>. {{ $agreement->break_reason }}</x-bank.notice>
            <section aria-labelledby="debts-title" class="mb-10">
                <h2 id="debts-title" class="text-lg font-bold">Para onde foi o que você pagou</h2>
                <p class="mt-1 max-w-3xl text-ink-soft">O desconto de <span class="figure whitespace-nowrap">{{ $quote['discount'] }}</span> foi desfeito, e a mora do período voltou. Os <b class="figure whitespace-nowrap text-ink">{{ $paid }}</b> pagos no acordo abateram a dívida original, na data de cada pagamento. O que falta segue com encargos.</p>
                <div class="sheet mt-3">
                    <table role="table" class="ledger">
                        <caption class="sr-only">O que já foi pago em cada parcela original e o que falta hoje</caption>
                        <thead role="rowgroup">
                            <tr role="row">
                                <th role="columnheader" scope="col" class="ledger-day">Vencimento</th>
                                <th role="columnheader" scope="col" class="ledger-memo">Parcela do contrato</th>
                                <th role="columnheader" scope="col" class="ledger-money">Multa e mora pagas</th>
                                <th role="columnheader" scope="col" class="ledger-money">Juros pagos</th>
                                <th role="columnheader" scope="col" class="ledger-money">Amortização paga</th>
                                <th role="columnheader" scope="col" class="ledger-money">Falta hoje</th>
                            </tr>
                        </thead>
                        <tbody role="rowgroup">
                            @foreach($debts as $debt)
                                <tr role="row" wire:key="debt-{{ $debt['number'] }}">
                                    <th role="rowheader" scope="row" class="ledger-day figure">{{ $debt['dueDate'] }}</th>
                                    <td role="cell" class="ledger-memo">
                                        <span class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                            <span class="figure font-semibold">{{ $debt['number'] }}ª</span>
                                            <x-bank.badge :tone="$debt['tone']">{{ $debt['status'] }}</x-bank.badge>
                                        </span>
                                    </td>
                                    <td role="cell" class="ledger-money"><span class="ledger-tag">multa e mora pagas </span>{{ $debt['charges'] }}</td>
                                    <td role="cell" class="ledger-money"><span class="ledger-tag">juros pagos </span>{{ $debt['interest'] }}</td>
                                    <td role="cell" class="ledger-money"><span class="ledger-tag">amortização paga </span>{{ $debt['amortization'] }}</td>
                                    <td role="cell" class="ledger-money ledger-credit"><span class="ledger-tag">falta hoje </span>{{ $debt['left'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <a wire:navigate href="{{ $loanUrl }}" class="button button-secondary mt-4 max-sm:w-full">Abrir o contrato {{ $loanIdentifier }}</a>
            </section>
            @break
    @endswitch

    @if($payable)
        <article class="sheet mb-6 px-4 py-4 sm:max-w-md" aria-labelledby="payable-title">
            <h2 id="payable-title" class="font-bold">Parcela {{ $payable['number'] }}, de <span class="figure">{{ $payable['dueDate'] }}</span></h2>
            <dl class="my-3 divide-y divide-rule text-sm">
                <div class="flex items-baseline justify-between gap-4 py-1.5"><dt class="text-ink-soft">Principal</dt><dd class="figure whitespace-nowrap font-semibold">{{ $payable['principal'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-4 py-1.5"><dt class="text-ink-soft">Juros do acordo</dt><dd class="figure whitespace-nowrap font-semibold">{{ $payable['interest'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-4 pt-2"><dt class="font-semibold">Total</dt><dd class="figure whitespace-nowrap text-lg font-semibold">{{ $payable['total'] }}</dd></div>
            </dl>
            <p class="mb-3 text-sm text-ink-soft">Sem acréscimo até <span class="figure">{{ $payable['graceUntil'] }}</span>. Depois desse dia, sem pagamento, o acordo quebra.</p>
            @error('payment') <x-bank.notice tone="error" class="mb-3">{{ $message }}</x-bank.notice> @enderror
            <x-bank.button wire:click="pay({{ $payable['number'] }})" class="w-full" target="pay" loading="Pagando...">Pagar parcela {{ $payable['number'] }}</x-bank.button>
        </article>
    @endif

    @if($acceptedAt && $quote['count'] > 0)
        <section class="sheet mb-4 px-4 py-4" aria-labelledby="summary-title">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="summary-title" class="font-bold">Situação</h2>
                <x-bank.badge :tone="$tone">{{ $status }}</x-bank.badge>
            </div>
            <dl class="statement-sum">
                <div><dt>Já pago</dt><dd class="figure">{{ $paid }}</dd></div>
                <div><dt>Parcelas pagas</dt><dd class="figure">{{ $paidCount }} de {{ $quote['count'] }}</dd></div>
                @if($agreement->status->value === 'active')
                    <div><dt>Próximo vencimento</dt><dd class="figure">{{ $nextDue }}</dd></div>
                    <div><dt>Último vencimento</dt><dd class="figure">{{ $quote['lastDate'] }}</dd></div>
                    <div class="statement-total"><dt>Saldo devedor do acordo</dt><dd class="figure">{{ $owed }}</dd></div>
                @endif
            </dl>
        </section>
    @endif

    <div @class(['grid items-start gap-4', 'mt-8' => ! $acceptedAt, 'md:grid-cols-2' => $quote['count'] > 0])>
        <section class="sheet px-4 py-4" aria-labelledby="account-title">
            <h2 id="account-title" class="font-bold">A conta do acordo</h2>
            <dl class="mt-2 divide-y divide-rule text-sm">
                <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Amortização, {{ $covered }}</dt><dd class="figure whitespace-nowrap font-semibold">{{ $quote['amortization'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Juros do contrato</dt><dd class="figure whitespace-nowrap font-semibold">{{ $quote['interest'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Multa e mora até o acordo</dt><dd class="figure whitespace-nowrap font-semibold">{{ $quote['charges'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Desconto na multa e na mora</dt><dd class="figure whitespace-nowrap font-semibold">− {{ $quote['discount'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-4 py-2"><dt class="font-semibold">Total do acordo</dt><dd class="figure whitespace-nowrap text-lg font-semibold">{{ $quote['total'] }}</dd></div>
            </dl>
        </section>
        @if($quote['count'] > 0)
            <section class="sheet px-4 py-4" aria-labelledby="cost-title">
                <h2 id="cost-title" class="font-bold">Quanto custa parcelar</h2>
                <dl class="mt-2 divide-y divide-rule text-sm">
                    <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Entrada</dt><dd class="figure whitespace-nowrap font-semibold">{{ $quote['downPayment'] }}</dd></div>
                    <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Juros do acordo</dt><dd class="figure text-right font-semibold"><span class="whitespace-nowrap">{{ $quote['monthlyRate'] }} ao mês</span> <span class="whitespace-nowrap">ou {{ $quote['annualRate'] }} ao ano</span></dd></div>
                    <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Custo efetivo total (CET)</dt><dd class="figure whitespace-nowrap font-semibold">{{ $quote['effectiveCost'] }} ao ano</dd></div>
                    <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Juros somados</dt><dd class="figure whitespace-nowrap font-semibold">{{ $quote['agreementInterest'] }}</dd></div>
                    <div class="flex items-baseline justify-between gap-4 py-2"><dt class="font-semibold">Você paga, somando tudo</dt><dd class="figure whitespace-nowrap text-lg font-semibold">{{ $quote['everything'] }}</dd></div>
                </dl>
            </section>
        @endif
    </div>

    @if(count($rows) > 0)
        <h2 class="mt-10 text-lg font-bold">Parcelas do acordo</h2>
        <div class="sheet mt-3">
            @include('livewire.loans.schedule', ['rows' => $rows, 'caption' => 'Parcelas do acordo'])
        </div>
    @endif

    <div class="mt-10">
        @include('livewire.debts.terms', ['title' => $acceptedAt ? 'Termos aceitos' : 'O que você está aceitando'])
    </div>

    @if($agreement->status->value === 'proposed' && ! $whyItFell)
        @error('accept') <x-bank.notice tone="error" class="mt-4">{{ $message }}</x-bank.notice> @enderror
        <div class="mt-6 flex flex-wrap items-center gap-x-6 gap-y-3">
            <p class="text-ink-soft max-sm:w-full">Sai do seu saldo agora <b class="figure whitespace-nowrap text-lg text-ink">{{ $quote['downPayment'] }}</b></p>
            <x-bank.button wire:click="accept" class="max-sm:w-full" target="accept" loading="Aceitando...">Aceitar acordo</x-bank.button>
            <a wire:navigate href="{{ route('debts.index') }}" class="button button-secondary max-sm:w-full">Voltar sem aceitar</a>
        </div>
    @endif
</div>
