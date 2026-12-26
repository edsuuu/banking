<section aria-labelledby="hold-title" class="no-print self-start rounded-sheet border border-ink bg-sim/20 p-5">
    <h2 id="hold-title" class="text-lg font-bold">Simulador</h2>
    <p class="text-sm">Leva o banco inteiro até <span class="figure whitespace-nowrap font-semibold">{{ $date }}</span>, dia da assembleia {{ $number }}, e faz a assembleia. No caminho, tudo o que vence é cobrado.</p>
    @error('hold') <x-bank.notice tone="error" class="mt-4">{{ $message }}</x-bank.notice> @enderror
    <x-bank.button wire:click="hold" variant="sim" class="mt-5 w-full border-ink" target="hold" loading="Realizando...">Realizar assembleia</x-bank.button>
</section>
