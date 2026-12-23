<section class="max-w-2xl mx-auto rounded-2xl border border-slate-100 bg-white p-8 sm:p-12">
    <header class="mb-8">
        <h1 class="text-3xl font-extrabold tracking-tight text-slate-800">Transferir</h1>
        <p class="mt-1 text-sm font-medium text-slate-600">Disponível: <b class="tabular-nums">{{ $available }}</b></p>
    </header>

    @if($step === 'form')
        <form wire:submit="review" class="space-y-6">
            <div class="grid gap-5 sm:grid-cols-3">
                <x-bank.field name="branch" label="Agência" maxlength="4" inputmode="numeric" />
                <x-bank.field class="sm:col-span-2" name="number" label="Conta com dígito" placeholder="000012-3" maxlength="20" autocomplete="off" />
            </div>
            <x-bank.field name="amount" label="Valor em reais" placeholder="0,00" x-data x-mask:dynamic="$money($input, ',', '.')" inputmode="decimal" autocomplete="off" />
            <button type="submit" wire:loading.attr="disabled" class="w-full rounded-pill bg-primary py-4 text-sm font-bold text-white disabled:opacity-60 cursor-pointer">Continuar</button>
        </form>
    @elseif($step === 'review')
        <div class="space-y-6">
            <h2 class="text-lg font-bold text-slate-800">Confira antes de enviar</h2>
            <dl class="space-y-4 rounded-2xl bg-slate-50 p-6 text-sm">
                <div><dt class="text-slate-600">Para</dt><dd class="text-lg font-bold text-slate-800 break-words">{{ $destinationName }}</dd><dd class="text-slate-600">{{ $destinationAccount }}</dd></div>
                <div><dt class="text-slate-600">Valor</dt><dd class="text-2xl font-black tabular-nums text-slate-800">{{ $reviewedAmount }}</dd></div>
            </dl>
            @error('amount') <p role="alert" class="text-sm font-bold text-red-600">{{ $message }}</p> @enderror
            <div class="flex flex-col gap-3 sm:flex-row-reverse">
                <button type="button" wire:click="confirm" wire:loading.attr="disabled" class="w-full rounded-pill bg-primary py-4 text-sm font-bold text-white disabled:opacity-60 cursor-pointer">Confirmar transferência</button>
                <button type="button" wire:click="back" wire:loading.attr="disabled" class="w-full rounded-pill border border-slate-200 py-4 text-sm font-bold text-slate-600 cursor-pointer">Voltar e corrigir</button>
            </div>
        </div>
    @else
        <div role="status" class="space-y-6">
            <h2 class="text-lg font-bold text-green-800">Transferência feita</h2>
            <p class="text-sm text-slate-700"><b class="tabular-nums">{{ $reviewedAmount }}</b> para <b>{{ $destinationName }}</b>. {{ $destinationAccount }}.</p>
            <div class="flex flex-wrap gap-3 text-sm font-bold">
                <a wire:navigate href="{{ route('statement.index') }}" class="rounded-pill bg-primary px-6 py-3 text-white">Ver no extrato</a>
                <button type="button" wire:click="startOver" class="rounded-pill border border-slate-200 px-6 py-3 text-primary cursor-pointer">Fazer outra</button>
            </div>
        </div>
    @endif
</section>
