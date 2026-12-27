<div class="max-w-7xl">
    <x-bank.header :title="$holder">
        <span class="figure text-sm">{{ $account }}</span>
        <x-slot:actions><a wire:navigate href="{{ route('operator.accounts.index') }}" class="button button-secondary">Todas as contas</a></x-slot:actions>
    </x-bank.header>

    @if($done)
        <x-bank.notice tone="ok" class="mb-6">{{ $done }}</x-bank.notice>
    @endif

    <div class="grid items-start gap-x-8 gap-y-10 md:grid-cols-2 md:grid-rows-[auto_1fr] xl:grid-rows-none xl:grid-cols-[16rem_minmax(0,1fr)_20rem]">
        <section aria-labelledby="data-title">
            <h2 id="data-title" class="mb-3 text-lg font-bold">Dados e saldo</h2>
            <dl class="sheet divide-y divide-rule px-4 py-2 text-sm">
                @foreach($balances as $label => $value)
                    <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">{{ $label }}</dt><dd class="figure font-semibold">{{ $value }}</dd></div>
                @endforeach
                <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Documento</dt><dd class="figure font-semibold">{{ $document }}</dd></div>
                <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Aberta em</dt><dd class="figure font-semibold">{{ $openedOn }}</dd></div>
            </dl>
        </section>

        <section aria-labelledby="blocks-title" class="min-w-0 md:row-span-2 xl:row-span-1">
            <h2 id="blocks-title" class="mb-3 text-lg font-bold">Bloqueios</h2>

            @if($isOwn)
                <x-bank.notice tone="warn" class="mb-4">Esta conta é sua. Quem bloqueia ou desbloqueia é outro operador, e só ele vê as notas e os eventos.</x-bank.notice>
            @endif

            <div class="sheet overflow-hidden">
                @forelse($blocks as $block)
                    <article wire:key="block-{{ $block['id'] }}" class="border-b border-rule px-4 py-4 last:border-b-0">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="font-bold">{{ $block['type'] }}</h3>
                            <x-bank.badge :tone="$block['isActive'] ? 'error' : 'info'">{{ $block['status'] }}</x-bank.badge>
                        </div>
                        <p class="mt-1 text-sm text-ink-soft">Desde <span class="figure">{{ $block['since'] }}</span>. A pessoa lê: {{ $block['reason'] }}.</p>
                        @if($block['amount'])
                            <p class="mt-1 text-sm">Valor: <b class="figure whitespace-nowrap">{{ $block['amount'] }}</b>@if($block['isActive'] && $block['pending']). Falta separar <b class="figure whitespace-nowrap">{{ $block['pending'] }}</b>@endif</p>
                        @endif
                        @if($block['note'])
                            <p class="mt-1 text-sm [overflow-wrap:anywhere]">Nota interna: {{ $block['note'] }}</p>
                        @endif
                        @if($block['releasedAt'])
                            <p class="mt-1 text-sm [overflow-wrap:anywhere]">Encerrado em <span class="figure">{{ $block['releasedAt'] }}</span>@if($block['releaseNote']): {{ $block['releaseNote'] }}@endif</p>
                        @elseif($block['hasOrigin'])
                            <p class="mt-2 text-sm font-semibold">Este bloqueio nasceu de um caso{{ $block['isFromOwnCase'] ? ' em que a sua conta é parte' : '' }} e sai pelo resultado dele.</p>
                        @elseif(! $isOwn)
                            <form wire:submit="releaseBlock({{ $block['id'] }})" class="mt-3 space-y-3">
                                <x-bank.textarea name="releaseNotes.{{ $block['id'] }}" label="Motivo para desbloquear" maxlength="500" />
                                <x-bank.button type="submit" variant="secondary" target="releaseBlock({{ $block['id'] }})" loading="Desbloqueando...">Desbloquear</x-bank.button>
                            </form>
                        @endif
                    </article>
                @empty
                    <x-bank.empty title="Nenhum bloqueio">Esta conta nunca foi bloqueada.</x-bank.empty>
                @endforelse
            </div>

            @unless($isOwn)
                <form wire:submit="block" class="sheet mt-6 space-y-5 px-4 py-4" aria-labelledby="new-block-title">
                    <h3 id="new-block-title" class="font-bold">Bloquear a conta</h3>
                    <fieldset>
                        <legend class="mb-1.5 text-sm font-semibold">Tipo</legend>
                        <div class="divide-y divide-rule rounded-field border border-rule-strong">
                            @foreach($types as $option)
                                <label class="flex cursor-pointer items-start gap-3 px-3 py-3">
                                    <input type="radio" name="type" wire:model.live="type" value="{{ $option->value }}" aria-labelledby="type-{{ $option->value }}" aria-describedby="type-{{ $option->value }}-note" class="mt-1 size-5 shrink-0 accent-action">
                                    <span class="text-sm"><b id="type-{{ $option->value }}">{{ $option->label() }}</b><span id="type-{{ $option->value }}-note" class="block text-ink-soft">{{ $option->description() }}</span></span>
                                </label>
                            @endforeach
                        </div>
                        @error('type') <p class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
                    </fieldset>
                    @if($type === 'amount')
                        <x-bank.field name="amount" label="Valor em reais" money hint="Se o saldo for menor, separa o que houver e o resto quando entrar." />
                    @endif
                    <div>
                        <label for="reason" class="mb-1.5 block text-sm font-semibold">Motivo que a pessoa lê</label>
                        <select id="reason" wire:model="reason" class="field-input">
                            @foreach($reasons as $code => $label)
                                <option value="{{ $code }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('reason') <p class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
                    </div>
                    <x-bank.textarea name="note" label="Motivo da decisão" hint="De 10 a 500 caracteres. A pessoa não lê; fica na trilha de auditoria." maxlength="500" />
                    <x-bank.button type="submit" variant="danger" target="block" loading="Bloqueando...">Bloquear conta</x-bank.button>
                </form>
            @endunless
        </section>

        <section aria-labelledby="events-title" class="min-w-0">
            <h2 id="events-title" class="mb-3 text-lg font-bold">Eventos da conta</h2>
            <div class="sheet divide-y divide-rule overflow-hidden">
                @forelse($events as $event)
                    @include('livewire.operator.audit-event', ['isWide' => false])
                @empty
                    <x-bank.empty title="Eventos não mostrados">Os eventos da sua própria conta só aparecem para outro operador.</x-bank.empty>
                @endforelse
            </div>
        </section>
    </div>
</div>
