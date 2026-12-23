<div class="min-w-0">
    <x-bank.header title="Receber">Um código com QR para quem vai pagar. Ele pode ser pago mais de uma vez.</x-bank.header>

    @if($keys->isEmpty())
        <div class="sheet max-w-2xl">
            <x-bank.empty title="Cadastre uma chave para receber">
                O código leva a sua chave dentro dele.
                <a wire:navigate href="{{ route('pix.keys') }}" class="button button-primary mt-4">Cadastrar chave</a>
            </x-bank.empty>
        </div>
    @else
        <div class="grid gap-10 lg:grid-cols-2">
            <form wire:submit="generate" class="space-y-6 self-start">
                <div>
                    <label for="keyId" class="mb-1.5 block text-sm font-semibold">Chave que recebe</label>
                    <select id="keyId" wire:model="keyId" class="field-input" @error('keyId') aria-invalid="true" aria-describedby="keyId-note" @enderror>
                        @foreach($keys as $registration)
                            <option value="{{ $registration->id }}">{{ $registration->type->label() }}: {{ $registration->format() }}</option>
                        @endforeach
                    </select>
                    @error('keyId') <p id="keyId-note" class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
                </div>
                <x-bank.field name="amount" label="Valor em reais (se quiser)" money hint="Sem valor, quem paga digita quanto vai mandar." />
                <x-bank.field name="description" label="Texto para quem paga (se quiser)" maxlength="72" autocomplete="off" hint="O espaço depende do tamanho da chave." />
                <x-bank.field name="txid" label="Identificador seu (se quiser)" maxlength="25" autocomplete="off" autocapitalize="off" spellcheck="false" hint="Letras sem acento e números. Aparece no comprovante." class="field-figure" />
                <x-bank.button type="submit" class="max-sm:w-full" target="generate" loading="Gerando...">Gerar código</x-bank.button>
            </form>

            <section aria-label="Código gerado" aria-live="polite" class="min-w-0 self-start">
                @if($qrCode)
                    <div class="sheet p-5">
                        <div role="img" aria-label="QR Code do Pix" class="mx-auto max-w-72 overflow-hidden rounded-field bg-white [&>svg]:h-auto [&>svg]:w-full">{!! $qrCode !!}</div>
                        <p class="figure mt-4 text-center text-lg font-semibold">{{ $payloadAmount }}</p>
                        <div x-data="{ copied: false }" class="mt-5">
                            <label for="payload" class="mb-1.5 block text-sm font-semibold">Copia e cola</label>
                            <textarea id="payload" readonly rows="5" x-ref="payload" x-on:focus="$el.select()" class="field-input figure text-sm [overflow-wrap:anywhere]">{{ $payload }}</textarea>
                            <x-bank.button variant="secondary" class="mt-3 w-full" x-on:click="$refs.payload.select(); navigator.clipboard.writeText($refs.payload.value).then(() => { copied = true; setTimeout(() => copied = false, 2500) })"><span x-text="copied ? 'Copiado' : 'Copiar código'" role="status">Copiar código</span></x-bank.button>
                        </div>
                    </div>
                @else
                    <div class="sheet overflow-hidden"><x-bank.empty title="O QR aparece aqui">Ele não vence, e quem ler vê o seu nome antes de pagar.</x-bank.empty></div>
                @endif
            </section>
        </div>
    @endif
</div>
