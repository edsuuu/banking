<div class="min-w-0">
    @if(session('status'))
        <x-bank.notice tone="ok" class="mb-8">{{ session('status') }}</x-bank.notice>
    @endif

    <header class="flex flex-wrap items-baseline justify-between gap-x-8 gap-y-1">
        <h1 tabindex="-1" class="display text-3xl [overflow-wrap:anywhere]">{{ $holderName }}</h1>
        <p class="figure text-sm text-ink-soft">Agência {{ $wallet->branch }} · Conta {{ $wallet->number }}</p>
    </header>

    @if($blockNotice)
        <x-bank.notice tone="warn" class="mt-6 max-w-3xl">
            @foreach($blockNotice['items'] as $block)
                <p wire:key="block-{{ $block['id'] }}" class="font-bold">{{ $block['type'] }} desde <span class="figure">{{ $block['since'] }}</span>. Motivo: {{ $block['reason'] }}.</p>
                @if($block['amount'])
                    <p class="mb-1 text-ink">Valor bloqueado: <b class="figure whitespace-nowrap">{{ $block['amount'] }}</b>. Já separado: <b class="figure whitespace-nowrap">{{ $block['held'] }}</b>.@if($block['pending']) O que entrar completa os <b class="figure whitespace-nowrap">{{ $block['pending'] }}</b> que faltam, e até lá nada sai da conta.@endif</p>
                @endif
                @if($block['contest'])
                    <p class="mb-1 text-ink">É o Pix de <b class="figure whitespace-nowrap">{{ $block['contest']['amount'] }}</b> que <b class="[overflow-wrap:anywhere]">{{ $block['contest']['payer'] }}</b> enviou em <span class="figure">{{ $block['contest']['paidOn'] }}</span>. O banco responde até <b class="figure whitespace-nowrap">{{ $block['contest']['answerBy'] }}</b>.</p>
                    <p><a wire:navigate href="{{ $block['contest']['receiptUrl'] }}" class="inline-flex min-h-11 items-center font-semibold text-action underline underline-offset-4">Ver este Pix</a></p>
                @endif
            @endforeach
            <p class="mt-1 text-ink"><b>O que parou:</b> {{ $blockNotice['stops'] }}</p>
            <p class="mt-1 text-ink"><b>O que continua:</b> {{ $blockNotice['keeps'] }}</p>
        </x-bank.notice>
    @endif

    @if($reviews !== [])
        <x-bank.notice tone="warn" class="mt-6 max-w-3xl">
            @foreach($reviews as $review)
                <p wire:key="review-{{ $review['id'] }}" class="text-ink"><b>{{ $review['operation'] }} de <span class="figure whitespace-nowrap">{{ $review['amount'] }}</span> em conferência.</b> Resposta até <span class="figure whitespace-nowrap">{{ $review['answerBy'] }}</span>.</p>
            @endforeach
            <p class="mt-1 text-ink">O valor está separado do seu saldo. Se não for aprovado, ele volta.</p>
        </x-bank.notice>
    @endif

    <section aria-label="Saldo" class="mt-8">
        <p class="font-semibold text-ink-soft">Saldo disponível</p>
        <div class="closing-rule pb-3 [--figure-size:4.75rem]">
            <x-bank.balance :cents="$availableCents" :text="$available" data-testid="available" />
        </div>
        <dl class="mt-4 flex flex-wrap gap-x-10 gap-y-2 text-sm">
            <div class="flex items-baseline gap-2"><dt class="text-ink-soft">Retido</dt><dd><span class="figure font-semibold">{{ $held }}</span>@if($heldParts !== [])<span class="text-ink-soft"> (@foreach($heldParts as $reason => $value){{ $reason }} <span class="figure whitespace-nowrap">{{ $value }}</span>{{ $loop->last ? '' : ', ' }}@endforeach)</span>@endif</dd></div>
            <div class="flex items-baseline gap-2"><dt class="text-ink-soft">A liberar</dt><dd class="figure font-semibold">{{ $pending }}</dd></div>
        </dl>
        <nav aria-label="Atalhos da conta" class="mt-6 flex flex-wrap gap-2">
            <a wire:navigate href="{{ route('transfer.index') }}" class="button button-primary">Transferir</a>
            <a wire:navigate href="{{ route('withdrawals.index') }}" class="button button-secondary">Sacar</a>
        </nav>
    </section>

    <section class="mt-12" aria-labelledby="latest-title">
        <div class="mb-3 flex items-center justify-between gap-4">
            <h2 id="latest-title" class="text-lg font-bold">Últimos lançamentos</h2>
            <a wire:navigate href="{{ route('statement.index') }}" class="inline-flex min-h-11 items-center font-semibold text-action underline underline-offset-4">Ver extrato</a>
        </div>
        <div class="sheet overflow-hidden" x-data="ledgerLines">
            @if($entries === [])
                <x-bank.empty title="Nenhum lançamento ainda">Quando entrar ou sair dinheiro, a linha aparece aqui.</x-bank.empty>
            @else
                <x-bank.entries :entries="$entries" />
            @endif
        </div>
    </section>
</div>
