<div class="max-w-5xl mx-auto space-y-8">
    @if(session('status'))
        <p role="status" class="rounded-2xl bg-green-50 px-6 py-4 text-sm font-bold text-green-800">{{ session('status') }}</p>
    @endif

    <header class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold tracking-tight text-slate-800">Conta</h1>
            <p class="mt-1 text-sm font-medium text-slate-600">{{ $holderName }}</p>
            <p class="text-sm font-medium text-slate-600">Agência <b>{{ $wallet->branch }}</b> · Conta <b>{{ $wallet->number }}</b></p>
        </div>
        <nav aria-label="Atalhos da conta" class="flex flex-wrap gap-3 text-sm font-bold">
            <a wire:navigate href="{{ route('transfer.index') }}" class="rounded-pill bg-primary px-6 py-3 text-white">Transferir</a>
            <a wire:navigate href="{{ route('withdrawals.index') }}" class="rounded-pill border border-slate-200 bg-white px-6 py-3 text-primary">Sacar</a>
            <a wire:navigate href="{{ route('statement.index') }}" class="rounded-pill border border-slate-200 bg-white px-6 py-3 text-primary">Extrato</a>
        </nav>
    </header>

    <section aria-label="Saldo" class="rounded-2xl bg-primary p-8 text-white">
        <p class="text-xs font-bold uppercase tracking-widest">Disponível</p>
        <p class="mt-2 text-4xl font-black tabular-nums sm:text-5xl" data-testid="available">{{ $available }}</p>
        <dl class="mt-6 flex flex-wrap gap-8 text-sm">
            <div><dt>Retido</dt><dd class="font-bold tabular-nums">{{ $held }}</dd></div>
            <div><dt>A liberar</dt><dd class="font-bold tabular-nums">{{ $pending }}</dd></div>
        </dl>
    </section>

    <section class="rounded-2xl border border-slate-100 bg-white p-8">
        <div class="mb-4 flex items-center justify-between">
            <h2 class="text-xl font-bold text-slate-800">Últimos lançamentos</h2>
            <a wire:navigate href="{{ route('statement.index') }}" class="text-sm font-bold text-primary hover:underline">Ver extrato</a>
        </div>
        <x-bank.entries :entries="$entries" />
    </section>
</div>
