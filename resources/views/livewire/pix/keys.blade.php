<div class="grid max-w-6xl gap-10 lg:grid-cols-[minmax(0,1fr)_21rem]">
    <div class="min-w-0">
        <x-bank.header title="Chaves Pix">{{ $keys->count() }} de {{ $maximum }} usadas nesta conta</x-bank.header>

        @if(session('pix-keys'))
            <x-bank.notice tone="ok" class="mb-5 [overflow-wrap:anywhere]">{{ session('pix-keys') }}</x-bank.notice>
        @endif

        <div class="sheet overflow-hidden">
            @if($keys->isEmpty())
                <x-bank.empty title="Nenhuma chave ainda">Com uma chave, quem vai pagar não precisa da sua agência nem da sua conta.</x-bank.empty>
            @else
                <ul class="divide-y divide-rule">
                    @foreach($keys as $registration)
                        <li wire:key="key-{{ $registration->id }}" class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 px-4 py-3">
                            <div class="min-w-0">
                                <p class="text-sm text-ink-soft">{{ $registration->type->label() }}</p>
                                <p class="figure font-semibold [overflow-wrap:anywhere]">{{ $registration->format() }}</p>
                            </div>
                            <x-bank.button variant="danger" wire:click="remove({{ $registration->id }})" wire:confirm="Remover esta chave? Quem tentar usar não vai mais achar você." target="remove({{ $registration->id }})" loading="Removendo...">Remover<span class="sr-only"> {{ $registration->format() }}</span></x-bank.button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    <form wire:submit="register" class="space-y-5 self-start">
        <h2 class="text-lg font-bold">Nova chave</h2>
        <fieldset>
            <legend class="mb-1.5 text-sm font-semibold">Tipo</legend>
            <div class="choices">
                @foreach($types as $option)
                    <label class="choice"><input type="radio" wire:model="type" name="type" value="{{ $option->value }}" @error('type') aria-describedby="type-note" @enderror>{{ $option->label() }}</label>
                @endforeach
            </div>
            @error('type') <p id="type-note" class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
        </fieldset>
        <p class="text-sm text-ink-soft">CPF, CNPJ, e-mail e celular são os do seu cadastro. A aleatória é criada aqui. Cada chave fica em uma conta só.</p>
        <x-bank.notice>Quem tiver a chave vê seu nome completo e seu CPF mascarado. Quem souber seu e-mail ou celular pode descobrir que ele é uma chave.</x-bank.notice>
        <x-bank.button type="submit" class="w-full" target="register" loading="Cadastrando...">Cadastrar chave</x-bank.button>
        <p class="text-sm text-ink-soft">Simulação: um banco real confirmaria a posse por código.</p>
    </form>
</div>
