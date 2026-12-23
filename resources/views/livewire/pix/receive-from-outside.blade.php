<section aria-labelledby="outside-title" class="no-print self-start rounded-sheet border border-ink bg-sim/20 p-5">
    <h2 id="outside-title" class="text-lg font-bold">Simulador</h2>
    <p class="text-sm">Faz o papel de alguém no {{ $institution }} mandando um Pix para você.</p>

    @if($message)
        <x-bank.notice tone="ok" class="mt-5">{{ $message }} <a wire:navigate href="{{ route('receipt.show', $transactionId) }}" class="underline underline-offset-4">Ver comprovante</a></x-bank.notice>
    @endif

    <form wire:submit="receive" class="mt-5 space-y-4">
        <div>
            <label for="payer" class="mb-1.5 block text-sm font-semibold">Quem envia</label>
            <select id="payer" wire:model="payer" class="field-input" @error('payer') aria-invalid="true" aria-describedby="payer-note" @enderror>
                @foreach($payers as $key => $name)
                    <option value="{{ $key }}">{{ $name }}</option>
                @endforeach
            </select>
            @error('payer') <p id="payer-note" class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
        </div>
        <div>
            <label for="outside-amount" class="mb-1.5 block text-sm font-semibold">Valor do Pix, em reais</label>
            <input id="outside-amount" wire:model="amount" x-data x-mask:dynamic="$money($input, ',', '.')" inputmode="decimal" autocomplete="off" placeholder="0,00" class="field-input field-money" @error('amount') aria-invalid="true" aria-describedby="outside-amount-note" @enderror>
            @error('amount') <p id="outside-amount-note" class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
        </div>
        <x-bank.button type="submit" variant="sim" class="w-full border-ink" target="receive" loading="Recebendo...">Receber de outro banco</x-bank.button>
    </form>
</section>
