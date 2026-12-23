<section class="max-w-5xl mx-auto rounded-2xl border border-slate-100 bg-white p-8 sm:p-12">
    <header class="mb-6">
        <h1 class="text-3xl font-extrabold tracking-tight text-slate-800">Extrato</h1>
        <p class="mt-1 text-sm font-medium text-slate-600">Agência {{ $wallet->branch }} · Conta {{ $wallet->number }}</p>
    </header>

    <x-bank.entries :entries="$entries" />

    <div class="mt-6">{{ $entries->links() }}</div>
</section>
