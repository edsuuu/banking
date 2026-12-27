<div class="max-w-3xl">
    <x-bank.header title="Cartão">Um cartão de crédito de mentira, para ver por dentro como compra, fatura e estorno funcionam.</x-bank.header>

    <section class="sheet px-4 py-5 sm:px-6" aria-labelledby="order-title">
        <h2 id="order-title" class="text-lg font-bold">Você ainda não tem cartão</h2>
        <dl class="mt-3 divide-y divide-rule text-sm">
            <div class="flex items-baseline justify-between gap-4 py-2.5"><dt class="text-ink-soft">Limite</dt><dd class="figure font-semibold whitespace-nowrap">{{ $limit }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 py-2.5"><dt class="text-ink-soft">A fatura fecha</dt><dd class="font-semibold">todo dia {{ $closingDay }}</dd></div>
            <div class="flex items-baseline justify-between gap-4 py-2.5"><dt class="text-ink-soft">E vence</dt><dd class="font-semibold">{{ $dueDays }} dias depois</dd></div>
            <div class="flex items-baseline justify-between gap-4 py-2.5"><dt class="text-ink-soft">Bandeira</dt><dd class="font-semibold">Nenhuma, é simulado</dd></div>
        </dl>
        @error('card') <x-bank.notice tone="error" class="mt-4">{{ $message }}</x-bank.notice> @enderror
        <x-bank.button wire:click="order" class="mt-5 max-sm:w-full" target="order" loading="Pedindo...">Pedir cartão</x-bank.button>
    </section>
</div>
