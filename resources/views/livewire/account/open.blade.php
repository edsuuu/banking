<div class="max-w-3xl">
    <x-bank.header title="Abrir conta">Confira seus dados e diga onde você mora. A agência e o número saem na hora.</x-bank.header>

    <form wire:submit="open" class="space-y-10">
        <section aria-labelledby="holder-title">
            <h2 id="holder-title" class="mb-3 text-lg font-bold">Titular</h2>
            <dl class="sheet grid sm:grid-cols-3 sm:divide-x sm:divide-rule">
                <div class="px-4 py-3 max-sm:border-b max-sm:border-rule"><dt class="text-sm text-ink-soft">Nome</dt><dd class="font-semibold [overflow-wrap:anywhere]">{{ $holderName }}</dd></div>
                <div class="px-4 py-3 max-sm:border-b max-sm:border-rule"><dt class="text-sm text-ink-soft">CPF ou CNPJ</dt><dd class="figure font-semibold">{{ $holderDocument ?? 'Não informado' }}</dd></div>
                <div class="px-4 py-3"><dt class="text-sm text-ink-soft">Celular</dt><dd class="figure font-semibold">{{ $holderPhone ?? 'Não informado' }}</dd></div>
            </dl>
        </section>

        <fieldset class="grid items-start gap-5 sm:grid-cols-6">
            <legend class="mb-3 text-lg font-bold">Endereço</legend>
            <div class="sm:col-span-2">
                <x-bank.field name="zipCode" label="CEP" modifiers=".live.blur" x-data x-mask="99999-999" inputmode="numeric" autocomplete="postal-code" />
                <p wire:loading wire:target="zipCode" role="status" class="mt-1.5 text-sm text-ink-soft">Buscando o endereço...</p>
            </div>
            <x-bank.field class="sm:col-span-4" name="street" label="Rua" autocomplete="address-line1" />
            @if($zipCodeNotFound)
                <x-bank.notice tone="warn" class="sm:col-span-6">Não conseguimos buscar esse CEP agora. Digite o endereço nos campos abaixo e siga normalmente.</x-bank.notice>
            @endif
            <x-bank.field class="sm:col-span-2" name="number" label="Número" />
            <x-bank.field class="sm:col-span-4" name="complement" label="Complemento (se houver)" autocomplete="address-line2" />
            <x-bank.field class="sm:col-span-2" name="neighborhood" label="Bairro" />
            <x-bank.field class="sm:col-span-3" name="city" label="Cidade" autocomplete="address-level2" />
            <x-bank.field class="sm:col-span-1" name="state" label="Estado" maxlength="2" x-data x-mask:dynamic="'aa'" autocomplete="address-level1" />
        </fieldset>

        <div>
            <label class="flex min-h-11 cursor-pointer items-start gap-3">
                <input id="acceptsTerms" wire:model="acceptsTerms" type="checkbox" class="mt-0.5 size-5 shrink-0 accent-action" @error('acceptsTerms') aria-invalid="true" aria-describedby="acceptsTerms-note" @enderror />
                <span>Os dados acima são meus e aceito abrir a conta. Entendo que este é um sistema de estudo e que o dinheiro aqui não existe.</span>
            </label>
            @error('acceptsTerms') <p id="acceptsTerms-note" class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
        </div>

        <x-bank.button type="submit" class="max-sm:w-full" target="open" loading="Abrindo...">Abrir minha conta</x-bank.button>
    </form>
</div>
