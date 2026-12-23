<x-bank.modal-sheet title="Conta que recebe" class="max-w-2xl">
    <p class="mb-5 text-ink-soft [overflow-wrap:anywhere]">
        @if($currentAccount)
            Hoje: <b class="text-ink">{{ $currentAccount->bank_name }}</b>, <span class="figure">{{ $currentAccount->formatted_account }}</span>. A troca vale para os próximos saques.
        @else
            Os saques vão para esta conta, em outro banco.
        @endif
    </p>

    @if($savedAccounts->isNotEmpty())
        <div class="choices mb-6" role="group" aria-label="Qual conta usar">
            <x-bank.button variant="{{ $activeTab === 'new' ? 'primary' : 'secondary' }}" wire:click="setTab('new')" aria-pressed="{{ $activeTab === 'new' ? 'true' : 'false' }}">Conta nova</x-bank.button>
            <x-bank.button variant="{{ $activeTab === 'saved' ? 'primary' : 'secondary' }}" wire:click="setTab('saved')" aria-pressed="{{ $activeTab === 'saved' ? 'true' : 'false' }}">Já usadas ({{ $savedAccounts->count() }})</x-bank.button>
        </div>
    @endif

    @if($activeTab === 'saved')
        <ul class="divide-y divide-rule border-y border-rule">
            @forelse($savedAccounts as $savedAccount)
                <li wire:key="saved-{{ $savedAccount->id }}" class="flex flex-wrap items-center justify-between gap-3 py-3">
                    <div class="min-w-0">
                        <p class="font-semibold [overflow-wrap:anywhere]">{{ $savedAccount->bank_name }}</p>
                        <p class="figure text-sm text-ink-soft">{{ $savedAccount->formatted_account }}</p>
                    </div>
                    <div class="flex gap-2">
                        <x-bank.button variant="secondary" wire:click="selectSavedAccount({{ $savedAccount->id }})" target="selectSavedAccount({{ $savedAccount->id }})">Usar</x-bank.button>
                        <x-bank.button variant="danger" wire:click="deleteSavedAccount({{ $savedAccount->id }})" wire:confirm="Deseja excluir esta conta?">Excluir</x-bank.button>
                    </div>
                </li>
            @empty
                <li class="py-6 text-center text-ink-soft">Nenhuma conta guardada.</li>
            @endforelse
        </ul>
    @else
        <form wire:submit="submit" class="space-y-5">
            <div class="relative" x-data="{ open: false }" x-on:click.outside="open = false">
                @if($selectedBankCode)
                    <p class="mb-1.5 text-sm font-semibold">Banco</p>
                    <div class="field-input flex items-center justify-between gap-3 py-0 pr-0">
                        <span class="min-w-0 truncate"><span class="figure">{{ $selectedBankCode }}</span> {{ $selectedBankName }}</span>
                        <button type="button" wire:click="clearSelectedBank" class="min-h-11 shrink-0 cursor-pointer px-4 text-sm font-semibold text-action underline underline-offset-4">Trocar</button>
                    </div>
                @else
                    <x-bank.field name="bankSearch" label="Banco" modifiers=".live.debounce.300ms" placeholder="Digite o código ou nome do banco..." autocomplete="off" x-on:focus="open = true" />
                    @if($this->bankResults->isNotEmpty())
                        <ul x-show="open" class="absolute z-50 mt-1 max-h-64 w-full divide-y divide-rule overflow-y-auto rounded-field border border-rule-strong bg-white shadow-lg">
                            @foreach($this->bankResults as $bank)
                                <li><button type="button" wire:click="selectBank(@js($bank['code']), @js($bank['name']))" x-on:click="open = false" class="flex min-h-11 w-full cursor-pointer items-center gap-3 px-4 text-left hover:bg-paper focus-visible:-outline-offset-2"><span class="figure text-sm font-semibold">{{ $bank['code'] }}</span><span class="truncate">{{ $bank['name'] }}</span></button></li>
                            @endforeach
                        </ul>
                    @elseif(mb_strlen($bankSearch) >= 2)
                        <p role="status" class="mt-1.5 text-sm text-ink-soft">Nenhum banco encontrado.</p>
                    @endif
                @endif
                @error('selectedBankCode') <p role="alert" class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
            </div>

            <div class="grid items-start gap-4 sm:grid-cols-3">
                <x-bank.field name="agency" label="Agência" x-mask="99999" maxlength="5" inputmode="numeric" placeholder="0000" class="field-figure" />
                <x-bank.field name="account" label="Conta" x-mask="999999999999-9" maxlength="14" inputmode="numeric" placeholder="00000-0" class="field-figure" />
                <div>
                    <label for="accountType" class="mb-1.5 block text-sm font-semibold">Tipo</label>
                    <select id="accountType" wire:model="accountType" class="field-input">
                        <option value="corrente">Corrente</option>
                        <option value="poupanca">Poupança</option>
                    </select>
                </div>
            </div>

            <div class="grid items-start gap-4 sm:grid-cols-2">
                <x-bank.field name="holderName" label="Nome do titular" maxlength="100" placeholder="Nome completo" autocomplete="name" />
                <x-bank.field name="holderDocument" label="CPF ou CNPJ do titular" inputmode="numeric" placeholder="000.000.000-00" x-data x-on:input="$event.target.value = window.documentMask($event.target.value)" class="field-figure" />
            </div>

            <div class="grid items-start gap-4 sm:grid-cols-2">
                <div>
                    <label for="pixKeyType" class="mb-1.5 block text-sm font-semibold">Chave Pix (se houver)</label>
                    <select id="pixKeyType" wire:model.live="pixKeyType" class="field-input">
                        <option value="">Sem chave</option>
                        @foreach($pixKeyTypes as $type => $label)
                            <option value="{{ $type }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div wire:key="pix-{{ $pixKeyType }}">
                    @switch($pixKeyType)
                        @case('cpf') <x-bank.field name="pixKey" label="Chave" inputmode="numeric" placeholder="000.000.000-00" x-mask="999.999.999-99" /> @break
                        @case('cnpj') <x-bank.field name="pixKey" label="Chave" inputmode="numeric" placeholder="00.000.000/0000-00" x-mask="99.999.999/9999-99" /> @break
                        @case('email') <x-bank.field name="pixKey" label="Chave" type="email" placeholder="nome@example.com" maxlength="60" /> @break
                        @case('phone') <x-bank.field name="pixKey" label="Chave" inputmode="tel" placeholder="(11) 99999-9999" x-mask="(99) 99999-9999" /> @break
                        @case('random') <x-bank.field name="pixKey" label="Chave" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" maxlength="36" x-data x-on:input="$event.target.value = window.uuidMask($event.target.value)" /> @break
                    @endswitch
                </div>
            </div>

            <div class="flex flex-wrap gap-2 pt-2">
                <x-bank.button type="submit" class="max-sm:w-full" target="submit" loading="Salvando...">Salvar Conta</x-bank.button>
                <x-bank.button variant="secondary" class="max-sm:w-full" wire:click="close">Cancelar</x-bank.button>
            </div>
        </form>
    @endif
</x-bank.modal-sheet>
