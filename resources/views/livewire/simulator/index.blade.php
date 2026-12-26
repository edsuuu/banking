<section aria-labelledby="simulator-title" class="no-print self-start rounded-sheet border border-ink bg-sim/20 p-5">
    <header class="flex items-start gap-4">
        <div class="w-16 shrink-0 overflow-hidden rounded-field border border-ink bg-white text-center">
            <p class="bg-sim text-xs font-bold leading-5">{{ $month }}</p>
            <p class="calendar-leaf figure text-2xl font-semibold leading-10" x-data="calendarLeaf" data-date="{{ $today }}">{{ $day }}</p>
        </div>
        <div>
            <h2 id="simulator-title" class="text-lg font-bold">Simulador</h2>
            <p class="text-sm">Hoje, no banco: <b class="figure whitespace-nowrap">{{ $today }}</b>. O dinheiro e os dias daqui são de mentira.</p>
        </div>
    </header>

    @if(session('simulator'))
        <x-bank.notice tone="ok" class="mt-5">{{ session('simulator') }}</x-bank.notice>
    @endif

    <div class="mt-6 grid gap-6 sm:grid-cols-2 xl:grid-cols-1">
        <form wire:submit="deposit" class="space-y-3">
            <x-bank.field name="amount" label="Receber um depósito, em reais" money />
            <x-bank.button type="submit" variant="sim" class="w-full border-ink" target="deposit" loading="Depositando...">Depositar</x-bank.button>
        </form>
        <form wire:submit="advanceDays" class="space-y-3">
            <x-bank.field name="days" label="Avançar dias, de 1 a {{ $maxDays }}" type="number" inputmode="numeric" min="1" max="{{ $maxDays }}" class="field-figure" />
            <x-bank.button type="submit" variant="sim" class="w-full border-ink" target="advanceDays" loading="Virando o dia...">Avançar</x-bank.button>
        </form>
    </div>
</section>
