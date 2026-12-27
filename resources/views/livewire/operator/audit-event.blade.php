<details wire:key="event-{{ $event['id'] }}">
    <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-3 px-4 py-3 hover:bg-action/5">
        <span @class(['grid min-w-0 grow gap-x-6 gap-y-0.5', 'md:grid-cols-[11rem_minmax(0,1fr)_minmax(0,1fr)_6.5rem] md:items-baseline' => $isWide])>
            <span class="figure text-sm text-ink-soft">{{ $event['when'] }}</span>
            <span class="text-sm [overflow-wrap:anywhere]">{{ $event['who'] }}</span>
            <span class="font-semibold">{{ $event['what'] }}</span>
            @if($isWide)
                <span class="figure text-sm">{{ $event['account'] ?? 'Sem conta' }}</span>
            @endif
        </span>
        <x-bank.icon name="expand_more" class="summary-arrow shrink-0 text-xl" />
    </summary>
    <dl @class(['grid gap-x-8 gap-y-3 border-t border-rule bg-paper px-4 py-4 text-sm', 'md:grid-cols-2' => $isWide])>
        @if($event['isHidden'])
            <div @class(['md:col-span-2' => $isWide])><dt class="font-semibold text-ink-soft">Detalhes</dt><dd>Não aparecem para você, porque a sua conta é parte deste evento. Outro operador pode ver.</dd></div>
        @else
            @if($event['reason'])
                <div @class(['md:col-span-2' => $isWide])><dt class="font-semibold text-ink-soft">Motivo</dt><dd class="[overflow-wrap:anywhere]">{{ $event['reason'] }}</dd></div>
            @endif
            @foreach(['Antes' => $event['before'], 'Depois' => $event['after']] as $title => $lines)
                <div>
                    <dt class="font-semibold text-ink-soft">{{ $title }}</dt>
                    @forelse($lines as $label => $value)
                        <dd class="flex flex-wrap justify-between gap-x-4 border-b border-rule py-1"><span>{{ $label }}</span><span class="figure font-semibold">{{ $value }}</span></dd>
                    @empty
                        <dd>Nada registrado</dd>
                    @endforelse
                </div>
            @endforeach
            <div><dt class="font-semibold text-ink-soft">De onde</dt><dd class="figure">{{ $event['ip'] ?? 'Sem endereço: comando do servidor' }}</dd></div>
            <div><dt class="font-semibold text-ink-soft">Pedido</dt><dd class="figure [overflow-wrap:anywhere]">{{ $event['requestId'] ?? 'Sem identificador' }}</dd></div>
        @endif
        <div @class(['md:col-span-2' => $isWide])><dt class="font-semibold text-ink-soft">Hash do evento {{ $event['id'] }}</dt><dd class="figure text-xs [overflow-wrap:anywhere]">{{ $event['hash'] }}</dd></div>
    </dl>
</details>
