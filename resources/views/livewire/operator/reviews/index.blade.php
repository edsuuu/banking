<div class="max-w-6xl">
    <x-bank.header title="Análises">Operações seguradas pela triagem. Sem resposta no prazo, o dinheiro volta para a pessoa</x-bank.header>

    @if($done)
        <x-bank.notice tone="ok" class="mb-6">{{ $done }}</x-bank.notice>
    @endif

    <section class="sheet overflow-hidden" aria-label="Operações em conferência" data-sheet>
        @if($rows === [])
            <x-bank.empty title="Nenhuma operação em conferência">Quando a triagem segurar uma transferência ou um Pix, a operação aparece aqui.</x-bank.empty>
        @else
            <ul class="divide-y divide-rule">
                @foreach($rows as $row)
                    <li wire:key="review-{{ $row['id'] }}" class="px-4 py-4">
                        <div class="grid gap-x-6 gap-y-2 md:grid-cols-[9rem_minmax(0,1fr)_minmax(0,1.2fr)_auto] md:items-start">
                            <p><span class="figure block text-lg font-semibold whitespace-nowrap">{{ $row['amount'] }}</span><span class="text-sm text-ink-soft">{{ $row['operation'] }}</span></p>
                            <p class="min-w-0 text-sm"><span class="block text-base font-semibold [overflow-wrap:anywhere]">{{ $row['holder'] }}</span><span class="text-ink-soft">para <span class="[overflow-wrap:anywhere]">{{ $row['destination'] }}</span></span></p>
                            <p class="text-sm">@if($row['isOwn'])<span class="text-ink-soft">Sua conta é parte</span>@else @foreach($row['hits'] as $hit)<span class="block">{{ $hit['label'] }}</span>@endforeach<span class="figure block text-ink-soft">{{ $row['score'] }} pontos</span>@endif</p>
                            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 md:flex-col md:items-end">
                                <p class="text-sm">Responder até <b class="figure whitespace-nowrap">{{ $row['answerBy'] }}</b></p>
                                <x-bank.button variant="secondary" wire:click="open({{ $row['id'] }})" target="open({{ $row['id'] }})" aria-expanded="{{ $openId === $row['id'] ? 'true' : 'false' }}">{{ $openId === $row['id'] ? 'Fechar' : 'Analisar' }}<span class="sr-only"> {{ $row['operation'] }} de {{ $row['holder'] }}</span></x-bank.button>
                            </div>
                        </div>
                        @if($openId === $row['id'])
                            <div class="mt-4 grid gap-x-8 gap-y-5 border-t border-rule pt-4 lg:grid-cols-2">
                                @unless($row['isOwn'])
                                    <dl class="space-y-3 text-sm">
                                        <div><dt class="text-ink-soft">Quem pediu</dt><dd><a wire:navigate href="{{ $row['accountUrl'] }}" class="inline-flex min-h-11 items-center font-semibold text-action underline underline-offset-4 [overflow-wrap:anywhere]">{{ $row['holder'] }}, conta {{ $row['number'] }}</a></dd></div>
                                        <div><dt class="text-ink-soft">Destino</dt><dd class="font-semibold [overflow-wrap:anywhere]">{{ $row['destination'] }}</dd>@if($row['destinationDetail'])<dd class="figure text-ink-soft">{{ $row['destinationDetail'] }}</dd>@endif</div>
                                        <div><dt class="text-ink-soft">Pedido em</dt><dd class="figure font-semibold">{{ $row['askedAt'] }}</dd></div>
                                        @foreach($row['hits'] as $hit)
                                            <div><dt class="text-ink-soft">{{ $hit['label'] }}</dt><dd class="font-semibold">{{ $hit['measured'] }}</dd></div>
                                        @endforeach
                                    </dl>
                                @endunless
                                <x-operator.decision :row="$row" approve="approve" approve-label="Aprovar e enviar" reject-label="Rejeitar e devolver" />
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if($reviews->hasPages())
                <div class="border-t border-rule p-3">{{ $reviews->links('components.bank.pagination') }}</div>
            @endif
        @endif
    </section>
</div>
