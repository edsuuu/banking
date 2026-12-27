<div class="max-w-6xl">
    <x-bank.header title="Auditoria">Quem decidiu o quê, quando e por quê. Nenhuma linha muda depois de gravada</x-bank.header>

    @if($check['violations'] === [])
        <x-bank.notice tone="ok" class="mb-8">
            A trilha fecha: {{ $check['count'] }} {{ $check['count'] === 1 ? 'evento conferido' : 'eventos conferidos' }} ao abrir esta tela.
            <span class="mt-1 block text-xs">Último hash, para guardar fora daqui: <span class="figure [overflow-wrap:anywhere]">{{ $check['last_hash'] }}</span></span>
        </x-bank.notice>
    @else
        <x-bank.notice tone="error" class="mb-8">
            A trilha não fecha. Alguém mexeu nela por fora.
            <ul class="mt-1 list-disc pl-5">
                @foreach(array_slice($check['violations'], 0, 5) as $violation)
                    <li>{{ $violation }}</li>
                @endforeach
            </ul>
        </x-bank.notice>
    @endif

    <div x-data="{ open: @js($isFiltering) }" class="mb-6">
        <button type="button" class="button button-secondary w-full md:hidden" aria-controls="filters" x-bind:aria-expanded="open" x-on:click="open = ! open"><x-bank.icon name="tune" class="text-xl" />Filtros</button>
        <form id="filters" wire:submit x-bind:class="{ 'max-md:hidden': ! open }" class="grid items-end gap-4 max-md:mt-4 max-md:hidden md:grid-cols-2 lg:grid-cols-4" aria-label="Filtros">
            <div>
                <label for="event" class="mb-1.5 block text-sm font-semibold">Evento</label>
                <select id="event" wire:model.live="event" class="field-input">
                    <option value="">Todos</option>
                    @foreach($actions as $action)
                        <option value="{{ $action->value }}">{{ $action->label() }}</option>
                    @endforeach
                </select>
            </div>
            <x-bank.field name="account" label="Conta com dígito" modifiers=".live.debounce.400ms" maxlength="20" autocomplete="off" />
            <x-bank.field name="from" label="De" type="date" modifiers=".live.debounce.500ms" />
            <x-bank.field name="to" label="Até" type="date" modifiers=".live.debounce.500ms" />
        </form>
    </div>

    <p wire:loading.delay role="status" class="mb-3 text-sm font-semibold text-ink-soft">Buscando eventos...</p>
    <section class="sheet overflow-hidden" aria-label="Eventos" data-sheet wire:loading.delay.class="opacity-50">
        @if($rows === [])
            <x-bank.empty title="Nenhum evento com esses filtros">Troque o evento, a conta ou as datas.</x-bank.empty>
        @else
            <div class="divide-y divide-rule">
                @foreach($rows as $event)
                    @include('livewire.operator.audit-event', ['isWide' => true])
                @endforeach
            </div>
            @if($events->hasPages())
                <div class="border-t border-rule p-3">{{ $events->links('components.bank.pagination') }}</div>
            @endif
        @endif
    </section>
</div>
