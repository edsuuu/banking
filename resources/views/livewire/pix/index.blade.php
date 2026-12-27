<div class="grid max-w-7xl gap-12 xl:grid-cols-[minmax(0,1fr)_23rem]">
    <div class="min-w-0 max-w-2xl">
        <x-bank.header title="Pix">Disponível: <b class="figure whitespace-nowrap text-ink">{{ $available }}</b></x-bank.header>

        <x-bank.steps :steps="['Destino', 'Valor', 'Conferência']" :current="$stepNumber" />

        @if($step === 'form')
            <form wire:key="step-form" wire:submit="find" class="mt-8 space-y-6">
                <x-bank.field name="code" label="Chave Pix ou código copia e cola" maxlength="1000" autocomplete="off" autocapitalize="off" spellcheck="false" hint="CPF, CNPJ, e-mail, celular com DDD, chave aleatória ou o código inteiro." />
                <x-bank.button type="submit" class="max-sm:w-full" target="find" loading="Procurando...">Continuar</x-bank.button>
            </form>
            <dl class="mt-10 border-t border-rule text-sm">
                <div class="flex flex-wrap items-baseline justify-between gap-x-6 border-b border-rule py-3"><dt class="text-ink-soft">Seu limite para pessoas, {{ $peopleUntil }}</dt><dd class="figure font-semibold">{{ $peopleRemaining }}</dd></div>
                <div class="flex flex-wrap items-baseline justify-between gap-x-6 border-b border-rule py-3"><dt class="text-ink-soft">Seu limite para empresas, hoje</dt><dd class="figure font-semibold">{{ $companyRemaining }}</dd></div>
            </dl>
        @elseif($step === 'amount')
            <form wire:key="step-amount" wire:submit="review" class="mt-8 space-y-6">
                <div>
                    <h2 data-step-title tabindex="-1" class="text-sm text-ink-soft outline-none">Quem recebe</h2>
                    <p class="display text-2xl [overflow-wrap:anywhere]">{{ $receiverName }}</p>
                    <p class="figure text-sm text-ink-soft">{{ $receiverDocument }}</p>
                    <p class="text-sm text-ink-soft">{{ $receiverInstitution }}</p>
                </div>
                @if($codeText)<p class="text-sm [overflow-wrap:anywhere]"><span class="text-ink-soft">Texto do código:</span> {{ $codeText }}</p>@endif
                <x-bank.field name="amount" label="Valor em reais" money />
                @unless($isCode)<x-bank.field name="description" label="Mensagem (se quiser)" maxlength="140" autocomplete="off" />@endunless
                <div class="flex flex-wrap gap-2">
                    <x-bank.button type="submit" class="max-sm:w-full" target="review" loading="Conferindo...">Continuar</x-bank.button>
                    <x-bank.button variant="secondary" wire:click="back" class="max-sm:w-full" target="back">Trocar o destino</x-bank.button>
                </div>
            </form>
        @elseif($step === 'review')
            <div wire:key="step-review" class="mt-8">
                <h2 data-step-title tabindex="-1" class="text-lg font-bold outline-none">Confira antes de enviar</h2>
                <div class="figure-fit mt-3 [--figure-size:3rem]"><p class="figure font-semibold" style="--characters: {{ mb_strlen($reviewedAmount) }}"><span class="sr-only">Valor: </span>{{ $reviewedAmount }}</p></div>
                <dl class="sheet mt-4 divide-y divide-rule">
                    <div class="px-4 py-4">
                        <dt class="text-sm text-ink-soft">Para</dt>
                        <dd class="display text-2xl [overflow-wrap:anywhere]">{{ $receiverName }}</dd>
                        <dd class="figure text-sm text-ink-soft">{{ $receiverDocument }}</dd>
                        <dd class="text-sm text-ink-soft">{{ $receiverInstitution }}</dd>
                    </div>
                    @if($shownKey)<div class="px-4 py-3"><dt class="text-sm text-ink-soft">Chave</dt><dd class="figure font-semibold [overflow-wrap:anywhere]">{{ $shownKey }}</dd></div>@endif
                    @if($sentDescription)<div class="px-4 py-3"><dt class="text-sm text-ink-soft">Mensagem</dt><dd class="[overflow-wrap:anywhere]">{{ $sentDescription }}</dd></div>@endif
                    @if($codeText)<div class="px-4 py-3"><dt class="text-sm text-ink-soft">Texto do código</dt><dd class="[overflow-wrap:anywhere]">{{ $codeText }}</dd></div>@endif
                    @if($txid)<div class="px-4 py-3"><dt class="text-sm text-ink-soft">Identificador do código</dt><dd class="figure [overflow-wrap:anywhere]">{{ $txid }}</dd></div>@endif
                    <div class="flex flex-wrap items-baseline justify-between gap-x-6 px-4 py-4"><dt class="text-sm text-ink-soft">Seu saldo depois</dt><dd class="figure font-semibold">{{ $availableAfter }}</dd></div>
                </dl>
                @error('amount') <x-bank.notice tone="error" class="mt-4">{{ $message }}</x-bank.notice> @enderror
                <div class="mt-6 flex flex-wrap gap-2">
                    <x-bank.button wire:click="confirm" class="max-sm:w-full" target="confirm" loading="Enviando...">Enviar Pix</x-bank.button>
                    <x-bank.button variant="secondary" wire:click="back" class="max-sm:w-full" target="back">Voltar e corrigir</x-bank.button>
                </div>
            </div>
        @elseif($step === 'held')
            <div wire:key="step-held" class="mt-8">
                <x-bank.held limit="O limite de Pix usado hoje não volta." :amount="$reviewedAmount" :to="$receiverName" :answer-by="$answerBy">
                    <x-bank.button variant="secondary" wire:click="startOver">Fazer outro</x-bank.button>
                </x-bank.held>
            </div>
        @else
            <div wire:key="step-done" class="mt-8">
                <h2 data-step-title tabindex="-1" class="display text-3xl text-ok outline-none">Pix enviado</h2>
                <p class="mt-3 text-lg"><b class="figure">{{ $reviewedAmount }}</b> para <b class="[overflow-wrap:anywhere]">{{ $receiverName }}</b></p>
                <p class="text-sm text-ink-soft">{{ $receiverInstitution }}</p>
                <div class="mt-6 flex flex-wrap gap-2">
                    <a wire:navigate href="{{ route('receipt.show', $transactionId) }}" class="button button-primary">Ver comprovante</a>
                    <a wire:navigate href="{{ route('statement.index') }}" class="button button-secondary">Ver no extrato</a>
                    <x-bank.button variant="secondary" wire:click="startOver">Fazer outro</x-bank.button>
                </div>
            </div>
        @endif
    </div>

    <section aria-labelledby="recent-title" @class(['min-w-0 self-start', 'max-xl:hidden' => in_array($step, ['amount', 'review'], true)])>
        <h2 id="recent-title" class="mb-3 text-lg font-bold">Últimos Pix</h2>
        <div class="sheet overflow-hidden">
            @if($recent === [])
                <x-bank.empty title="Nenhum Pix ainda">O que você enviar e receber por Pix aparece aqui.</x-bank.empty>
            @else
                <ul class="divide-y divide-rule">
                    @foreach($recent as $line)
                        <li wire:key="pix-{{ $line['transactionId'] }}" class="px-4 py-3">
                            <div class="flex items-baseline justify-between gap-4">
                                <p class="min-w-0"><span class="block text-sm text-ink-soft">{{ $line['title'] }}</span><a wire:navigate href="{{ route('receipt.show', $line['transactionId']) }}" class="line-clamp-2 font-semibold underline-offset-4 [overflow-wrap:anywhere] hover:underline">{{ $line['name'] }}</a></p>
                                <p @class(['figure whitespace-nowrap font-semibold', 'text-debit' => ! $line['isCredit']])>{{ $line['amount'] }}</p>
                            </div>
                            <div class="flex min-h-11 flex-wrap items-center justify-between gap-x-4 text-sm">
                                <p class="figure text-ink-soft">{{ $line['date'] }}</p>
                                @if($line['refundId'])<a wire:navigate href="{{ route('pix.refund', $line['refundId']) }}" class="inline-flex min-h-11 items-center font-semibold text-action underline underline-offset-4">Devolver</a>@endif
                                @if($line['refunded'])<p class="w-full text-ink-soft">Devolvido: <span class="figure font-semibold">{{ $line['refunded'] }}</span></p>@endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
</div>
