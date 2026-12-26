<div class="max-w-6xl">
    <x-bank.header title="Extrato">
        <p class="[overflow-wrap:anywhere]">{{ $holderName }}</p>
        <p class="figure text-sm">Agência {{ $wallet->branch }} · Conta {{ $wallet->number }}</p>
        <x-slot:actions>
            <x-bank.button variant="secondary" wire:click="export" target="export" loading="Gerando..." :disabled="! $hasPeriod">Baixar CSV</x-bank.button>
            <x-bank.button variant="secondary" wire:click="printAll" target="printAll" loading="Montando..." :disabled="! $hasPeriod">Imprimir</x-bank.button>
        </x-slot:actions>
    </x-bank.header>

    <form wire:submit class="no-print mb-6 flex flex-wrap items-start gap-x-8 gap-y-5" aria-label="Filtros">
        <fieldset>
            <legend class="mb-1.5 text-sm font-semibold">Período</legend>
            <div class="choices">
                @foreach($periods as $value => $label)
                    <label class="choice"><input type="radio" name="period" wire:model.live="period" value="{{ $value }}">{{ $label }}</label>
                @endforeach
            </div>
        </fieldset>
        @if($period === 'custom')
            <div class="grid w-full max-w-sm grid-cols-2 items-start gap-3 sm:w-auto">
                <x-bank.field name="from" label="De" type="date" modifiers=".live.debounce.500ms" />
                <x-bank.field name="to" label="Até" type="date" modifiers=".live.debounce.500ms" />
            </div>
        @endif
        <fieldset>
            <legend class="mb-1.5 text-sm font-semibold">Sentido</legend>
            <div class="choices">
                @foreach($directions as $value => $label)
                    <label class="choice"><input type="radio" name="direction" wire:model.live="direction" value="{{ $value }}">{{ $label }}</label>
                @endforeach
            </div>
        </fieldset>
        @if(count($kinds) > 1)
            <div class="max-sm:w-full">
                <label for="kind" class="mb-1.5 block text-sm font-semibold">Tipo</label>
                <select id="kind" wire:model.live="kind" class="field-input min-h-11 py-2 text-sm">
                    <option value="">Todos</option>
                    @foreach($kinds as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        @endif
    </form>

    @if($hasPeriod)
        <section class="sheet scroll-mt-4" aria-labelledby="period-title" data-sheet>
            <header class="px-4 pt-4">
                <h2 id="period-title" class="font-bold">Período de {{ $periodText }}</h2>
                <dl class="statement-sum">
                    <div><dt>Saldo inicial</dt><dd class="figure">{{ $summary['opening'] }}</dd></div>
                    <div><dt><span aria-hidden="true">+ </span>Entradas</dt><dd class="figure">{{ $summary['credits'] }}</dd></div>
                    <div><dt><span aria-hidden="true">− </span>Saídas</dt><dd class="figure text-debit">{{ $summary['debits'] }}</dd></div>
                    <div class="statement-total"><dt><span aria-hidden="true">= </span>Saldo final</dt><dd class="figure" data-testid="closing">{{ $summary['closing'] }}</dd></div>
                </dl>
                @if($isNarrowed)
                    <p class="pb-3 text-sm text-ink-soft">A lista mostra só parte dos lançamentos. A soma acima é do período inteiro.</p>
                @endif
            </header>
            <p wire:loading.delay role="status" class="px-4 pb-3 text-sm font-semibold text-ink-soft">Buscando lançamentos...</p>
            <div wire:loading.delay.class="opacity-50">
                @if($entries->isNotEmpty())
                    <x-bank.entries :entries="$entries->items()" />
                    @if($entries->hasPages())
                        <div class="border-t border-rule p-3">{{ $entries->links('components.bank.pagination') }}</div>
                    @endif
                @elseif(! $hasMovement)
                    <x-bank.empty title="Nenhum lançamento ainda">Quando entrar ou sair dinheiro, a linha aparece aqui.</x-bank.empty>
                @else
                    <x-bank.empty title="Nenhum lançamento com esses filtros">
                        <x-bank.button variant="secondary" class="mt-3" wire:click="clearFilters">Voltar aos últimos 30 dias</x-bank.button>
                    </x-bank.empty>
                @endif
            </div>
        </section>
    @endif
</div>
