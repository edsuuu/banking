<x-bank.modal-sheet title="Novo Saque" class="max-w-lg">
    <form wire:submit="submit" class="space-y-6">
        <p class="text-ink-soft">Disponível: <b class="figure whitespace-nowrap text-ink">{{ $available }}</b></p>

        <fieldset>
            <legend class="mb-1.5 text-sm font-semibold">Receber por</legend>
            <div class="choices">
                @foreach($withdrawalMethods as $method)
                    <label class="choice"><input type="radio" name="method" wire:model="withdrawalMethodId" value="{{ $method->id }}">{{ $method->label }}</label>
                @endforeach
            </div>
            @error('withdrawalMethodId') <p class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
        </fieldset>

        <div>
            <x-bank.field name="amount" label="Valor do Saque" money hint="Mínimo {{ $minimum }}. O valor fica retido até o saque terminar." />
            <button type="button" wire:click="withdrawEverything" class="min-h-11 cursor-pointer text-sm font-semibold text-action underline underline-offset-4">Sacar tudo</button>
        </div>

        <div class="flex flex-wrap gap-2">
            <x-bank.button type="submit" class="max-sm:w-full" target="submit" loading="Pedindo...">Solicitar Saque</x-bank.button>
            <x-bank.button variant="secondary" class="max-sm:w-full" wire:click="close">Cancelar</x-bank.button>
        </div>
    </form>
</x-bank.modal-sheet>
