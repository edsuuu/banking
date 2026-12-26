<div class="max-w-6xl">
    <x-bank.header :title="$loan->identifier()">
        {{ $loan->system->label() }}, contratado em <span class="figure">{{ $loan->contracted_on->format('d/m/Y') }}</span>
        <x-slot:actions><a wire:navigate href="{{ route('loans.index') }}" class="button button-secondary">Todos os empréstimos</a></x-slot:actions>
    </x-bank.header>

    @if(session('loan')) <x-bank.notice tone="ok" class="mb-6">{{ session('loan') }}</x-bank.notice> @endif
    @if($receiptId)
        <x-bank.notice wire:key="paid-{{ $paidNumber }}" tone="ok" data-step-title tabindex="-1" class="mb-6 outline-none">Parcela {{ $paidNumber }} paga. <a wire:navigate href="{{ route('receipt.show', $receiptId) }}" class="font-bold underline underline-offset-3">Ver comprovante</a></x-bank.notice>
    @endif
    @if($loan->settled_on)
        <x-bank.notice tone="ok" class="mb-6">Quitado em <span class="figure">{{ $loan->settled_on->format('d/m/Y') }}</span>. O banco não tem mais nada a receber deste contrato.</x-bank.notice>
    @endif

    @if(count($payable) > 0)
        <section aria-labelledby="payable-title" class="mb-10">
            <h2 id="payable-title" class="text-lg font-bold">Para pagar agora</h2>
            <div class="mt-3 grid gap-4 md:grid-cols-2">
                @foreach($payable as $installment)
                    <article wire:key="payable-{{ $installment['number'] }}" class="sheet flex flex-col px-4 py-4">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="font-bold">Parcela {{ $installment['number'] }}, de <span class="figure">{{ $installment['dueDate'] }}</span></h3>
                            <x-bank.badge :tone="$installment['isLate'] ? 'error' : 'warn'">{{ $installment['badge'] }}</x-bank.badge>
                        </div>
                        <dl class="my-3 divide-y divide-rule text-sm">
                            @foreach($installment['lines'] as $label => $amount)
                                <div class="flex items-baseline justify-between gap-4 py-1.5"><dt class="text-ink-soft">{{ $label }}</dt><dd class="figure whitespace-nowrap font-semibold">{{ $amount }}</dd></div>
                            @endforeach
                            <div class="flex items-baseline justify-between gap-4 pt-2"><dt class="font-semibold">Total hoje</dt><dd class="figure whitespace-nowrap text-lg font-semibold">{{ $installment['total'] }}</dd></div>
                        </dl>
                        @error("payment.{$installment['number']}") <x-bank.notice tone="error" class="mb-3">{{ $message }}</x-bank.notice> @enderror
                        <x-bank.button wire:click="pay({{ $installment['number'] }})" class="mt-auto w-full" target="pay({{ $installment['number'] }})" loading="Pagando...">Pagar parcela {{ $installment['number'] }}</x-bank.button>
                    </article>
                @endforeach
            </div>
            @if($isLate)
                <p class="mt-3 max-w-3xl text-sm text-ink-soft">Você escolhe qual parcela paga primeiro. Este banco cobra só multa e mora no atraso; o IOF complementar, que um banco de verdade cobraria, aqui é só avisado.</p>
                <a wire:navigate href="{{ route('debts.propose', $loan->id) }}" class="button button-secondary mt-3 max-sm:w-full">Ver acordo para o que está em atraso</a>
            @endif
        </section>
    @endif

    @if($loan->agreements->isNotEmpty())
        <x-bank.notice class="mb-6">
            Este contrato tem parcela renegociada:
            @foreach($loan->agreements as $agreement)
                <a wire:navigate href="{{ route('debts.show', $agreement->id) }}" class="font-bold text-action underline underline-offset-3">{{ $agreement->identifier() }}</a> ({{ mb_strtolower($agreement->status->label()) }}){{ $loop->last ? '.' : ',' }}
            @endforeach
        </x-bank.notice>
    @endif

    <section class="sheet px-4 py-4" aria-labelledby="summary-title">
        <h2 id="summary-title" class="font-bold">Situação</h2>
        <dl class="statement-sum">
            <div><dt>Emprestado</dt><dd class="figure">{{ $principal }}</dd></div>
            <div><dt>Parcelas pagas</dt><dd class="figure">{{ $paidCount }} de {{ count($rows) }}</dd></div>
            <div><dt>Próximo vencimento</dt><dd class="figure">{{ $nextDue ?? 'Nenhum' }}</dd></div>
            <div class="statement-total"><dt>Principal que falta</dt><dd class="figure">{{ $owed }}</dd></div>
        </dl>
    </section>

    <h2 class="mt-10 text-lg font-bold">Parcelas</h2>
    <div class="sheet mt-3">
        @include('livewire.loans.schedule', ['rows' => $rows, 'caption' => 'Parcelas do contrato'])
    </div>

    <section class="sheet mt-10 px-4 py-4" aria-labelledby="terms-title">
        <h2 id="terms-title" class="font-bold">Condições contratadas</h2>
        <dl class="mt-2 grid gap-x-8 text-sm sm:grid-cols-2">
            <div class="flex items-baseline justify-between gap-4 border-t border-rule py-2"><dt class="text-ink-soft">Recebido</dt><dd class="figure whitespace-nowrap font-semibold">{{ $net }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 border-t border-rule py-2"><dt class="text-ink-soft">IOF</dt><dd class="figure whitespace-nowrap font-semibold">{{ $iof }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 border-t border-rule py-2"><dt class="text-ink-soft">Juros ao mês</dt><dd class="figure whitespace-nowrap font-semibold">{{ $monthlyRate }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 border-t border-rule py-2"><dt class="text-ink-soft">Juros ao ano</dt><dd class="figure whitespace-nowrap font-semibold">{{ $annualRate }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 border-t border-rule py-2"><dt class="text-ink-soft">CET ao ano</dt><dd class="figure whitespace-nowrap font-semibold">{{ $effectiveCost }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 border-t border-rule py-2"><dt class="text-ink-soft">Multa e mora ao mês</dt><dd class="figure whitespace-nowrap font-semibold">{{ $lateFee }} e {{ $lateInterest }}</dd></div>
        </dl>
    </section>
</div>
