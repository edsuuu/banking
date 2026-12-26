<section aria-labelledby="store-title" class="no-print self-start rounded-sheet border border-ink bg-sim/20 p-5">
    <h2 id="store-title" class="text-lg font-bold">Simulador</h2>
    <p class="text-sm">Faz o papel da loja: passa o cartão, confirma, cancela e estorna.</p>

    @if($storeMessage)
        <x-bank.notice wire:key="store-{{ $storeMessage }}" :tone="$wasDeclined ? 'error' : 'ok'" class="mt-5">{{ $storeMessage }}</x-bank.notice>
    @endif

    <div class="mt-5 grid items-start gap-8 md:grid-cols-2 xl:grid-cols-1">
        <form wire:submit="authorizePurchase" class="space-y-4" aria-labelledby="buy-title">
            <h3 id="buy-title" class="font-bold">Passar uma compra</h3>
            <x-bank.field name="merchant" label="Loja" maxlength="60" autocomplete="off" />
            <x-bank.field name="amount" label="Valor da compra, em reais" money />
            <div>
                <label for="installments" class="mb-1.5 block text-sm font-semibold">Parcelas</label>
                <select id="installments" wire:model="installments" class="field-input" @error('installments') aria-invalid="true" aria-describedby="installments-note" @enderror>
                    @foreach(range(1, $store['maxInstallments']) as $count)
                        <option value="{{ $count }}">{{ $count === 1 ? 'À vista' : "{$count} vezes" }}</option>
                    @endforeach
                </select>
                @error('installments') <p id="installments-note" class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
            </div>
            <x-bank.button type="submit" variant="sim" class="w-full border-ink" target="authorizePurchase" loading="Passando...">Passar no cartão</x-bank.button>
        </form>

        @if($store['waiting'] !== [] || $store['refundable'] !== [])
        <div class="space-y-8">
            @if($store['waiting'] !== [])
                <div>
                    <h3 class="font-bold">Esperando a loja confirmar</h3>
                    <ul class="mt-2 divide-y divide-ink/25">
                        @foreach($store['waiting'] as $purchase)
                            <li wire:key="waiting-{{ $purchase['id'] }}" class="py-3">
                                <p class="flex items-baseline justify-between gap-4 text-sm"><span class="min-w-0 [overflow-wrap:anywhere]">{{ $purchase['merchant'] }}, {{ $purchase['installments'] }}</span><b class="figure whitespace-nowrap">R$ {{ $purchase['amount'] }}</b></p>
                                @error("purchase.{$purchase['id']}") <x-bank.notice tone="error" class="mt-2">{{ $message }}</x-bank.notice> @enderror
                                <div class="mt-2 grid grid-cols-2 gap-2">
                                    <x-bank.button wire:click="capture({{ $purchase['id'] }})" variant="sim" class="border-ink" target="capture({{ $purchase['id'] }})" loading="Confirmando..." aria-label="Confirmar compra em {{ $purchase['merchant'] }}">Confirmar</x-bank.button>
                                    <x-bank.button wire:click="cancel({{ $purchase['id'] }})" variant="secondary" target="cancel({{ $purchase['id'] }})" loading="Cancelando..." aria-label="Cancelar compra em {{ $purchase['merchant'] }}">Cancelar</x-bank.button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if($store['refundable'] !== [])
                <form wire:submit="refund" class="space-y-4" aria-labelledby="refund-title">
                    <h3 id="refund-title" class="font-bold">Estornar uma compra</h3>
                    <div>
                        <label for="refundPurchaseId" class="mb-1.5 block text-sm font-semibold">Compra, e quanto falta estornar</label>
                        <select id="refundPurchaseId" wire:model="refundPurchaseId" class="field-input" @error('refundPurchaseId') aria-invalid="true" aria-describedby="refundPurchaseId-note" @enderror>
                            <option value="">Escolha</option>
                            @foreach($store['refundable'] as $id => $label)
                                <option value="{{ $id }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('refundPurchaseId') <p id="refundPurchaseId-note" class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
                    </div>
                    <x-bank.field name="refundAmount" label="Valor do estorno, em reais" money />
                    <x-bank.button type="submit" variant="sim" class="w-full border-ink" target="refund" loading="Estornando...">Estornar</x-bank.button>
                </form>
            @endif
        </div>
        @endif
    </div>
</section>
