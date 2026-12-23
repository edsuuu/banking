<section aria-labelledby="simulator-title" class="max-w-5xl mx-auto mt-8 rounded-2xl border-2 border-dashed border-amber-400 bg-amber-50 p-8">
    <header class="mb-6">
        <h2 id="simulator-title" class="text-xl font-bold text-amber-950">Simulador</h2>
        <p class="text-sm text-amber-950">Faz o papel do mundo de fora. Nada aqui existe num banco de verdade. Hoje, no banco: <b>{{ $today }}</b>.</p>
    </header>

    @if(session('simulator'))
        <p role="status" class="mb-6 text-sm font-bold text-green-800">{{ session('simulator') }}</p>
    @endif

    <div class="grid gap-8 md:grid-cols-2">
        <form wire:submit="deposit" class="space-y-4">
            <x-bank.field name="amount" label="Receber um depósito, em reais" placeholder="0,00" x-data x-mask:dynamic="$money($input, ',', '.')" inputmode="decimal" autocomplete="off" />
            <button type="submit" wire:loading.attr="disabled" class="rounded-pill bg-amber-300 px-6 py-3 text-sm font-bold text-amber-950 disabled:opacity-60 cursor-pointer">Depositar</button>
        </form>
        <form wire:submit="advanceDays" class="space-y-4">
            <x-bank.field name="days" label="Avançar dias, de 1 a {{ $maxDays }}" type="number" min="1" max="{{ $maxDays }}" />
            <button type="submit" wire:loading.attr="disabled" class="rounded-pill bg-amber-300 px-6 py-3 text-sm font-bold text-amber-950 disabled:opacity-60 cursor-pointer">Avançar</button>
        </form>
    </div>
</section>
