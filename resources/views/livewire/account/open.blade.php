<form wire:submit="open" class="max-w-3xl mx-auto space-y-8 rounded-2xl border border-slate-100 bg-white p-8 sm:p-12">
    <header>
        <h1 class="text-3xl font-extrabold tracking-tight text-slate-800">Abrir conta</h1>
        <p class="mt-1 text-sm font-medium text-slate-600">Confira seus dados, diga onde você mora e receba agência e número na hora.</p>
    </header>

    <dl class="grid gap-4 rounded-2xl bg-slate-50 p-6 text-sm sm:grid-cols-3">
        <div><dt class="text-slate-600">Titular</dt><dd class="font-bold text-slate-800 break-words">{{ $holderName }}</dd></div>
        <div><dt class="text-slate-600">CPF ou CNPJ</dt><dd class="font-bold text-slate-800">{{ $holderDocument ?? 'Não informado' }}</dd></div>
        <div><dt class="text-slate-600">Celular</dt><dd class="font-bold text-slate-800">{{ $holderPhone ?? 'Não informado' }}</dd></div>
    </dl>

    <fieldset class="grid gap-5 sm:grid-cols-6">
        <legend class="mb-4 text-lg font-bold text-slate-800">Endereço</legend>
        <div class="sm:col-span-2">
            <x-bank.field name="zipCode" label="CEP" wire:model.live.blur="zipCode" x-data x-mask="99999-999" inputmode="numeric" autocomplete="postal-code" />
            <p wire:loading wire:target="zipCode" class="mt-1 text-xs text-slate-600">Buscando o endereço...</p>
        </div>
        <x-bank.field class="sm:col-span-4" name="street" label="Rua" autocomplete="address-line1" />
        @if($zipCodeNotFound)
            <p role="status" class="text-sm font-semibold text-amber-800 sm:col-span-6">Não conseguimos buscar esse CEP agora. Digite o endereço nos campos abaixo e siga normalmente.</p>
        @endif
        <x-bank.field class="sm:col-span-2" name="number" label="Número" />
        <x-bank.field class="sm:col-span-4" name="complement" label="Complemento (se houver)" autocomplete="address-line2" />
        <x-bank.field class="sm:col-span-2" name="neighborhood" label="Bairro" />
        <x-bank.field class="sm:col-span-3" name="city" label="Cidade" autocomplete="address-level2" />
        <x-bank.field class="sm:col-span-1" name="state" label="Estado" maxlength="2" x-data x-mask:dynamic="'aa'" autocomplete="address-level1" />
    </fieldset>

    <div>
        <label class="flex items-start gap-3 text-sm font-medium text-slate-700">
            <input id="acceptsTerms" wire:model="acceptsTerms" type="checkbox" class="mt-0.5 h-5 w-5 rounded border-slate-300 text-primary focus:ring-primary" />
            <span>Os dados acima são meus e aceito abrir a conta. Entendo que este é um sistema de estudo e que o dinheiro aqui não existe.</span>
        </label>
        @error('acceptsTerms') <p role="alert" class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p> @enderror
    </div>

    <button type="submit" wire:loading.attr="disabled" wire:target="open" class="w-full rounded-pill bg-primary py-4 text-sm font-bold text-white disabled:opacity-60 cursor-pointer">Abrir minha conta</button>
</form>
