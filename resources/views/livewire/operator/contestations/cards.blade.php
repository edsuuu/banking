<div class="max-w-6xl">
    <x-bank.header title="Contestações">Compra no cartão contestada. O cliente tem o crédito provisório na fatura, mas o limite só volta se ele ganhar. Sem decisão no prazo, ele ganha e o banco paga</x-bank.header>

    @if($done)
        <x-bank.notice tone="ok" class="mb-6">{{ $done }}</x-bank.notice>
    @endif

    <section class="sheet overflow-hidden" aria-label="Compras contestadas" data-sheet>
        @if($rows === [])
            <x-bank.empty title="Nenhuma compra contestada">Quando alguém contestar uma compra pela tela do cartão, o caso aparece aqui.</x-bank.empty>
        @else
            <ul class="divide-y divide-rule">
                @foreach($rows as $row)
                    <li wire:key="dispute-{{ $row['id'] }}" class="px-4 py-4">
                        <div class="grid gap-x-6 gap-y-2 md:grid-cols-[9rem_minmax(0,1fr)_minmax(0,1fr)_auto] md:items-start">
                            <p class="figure text-lg font-semibold whitespace-nowrap">{{ $row['amount'] }}</p>
                            <p class="min-w-0 text-sm"><span class="block text-base font-semibold [overflow-wrap:anywhere]">{{ $row['holder'] }}</span><span class="text-ink-soft">contra <span class="[overflow-wrap:anywhere]">{{ $row['merchant'] }}</span></span></p>
                            <p class="text-sm">{{ $row['reason'] }}</p>
                            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 md:flex-col md:items-end">
                                <p class="text-sm">Responder até <b class="figure whitespace-nowrap">{{ $row['answerBy'] }}</b></p>
                                <x-bank.button variant="secondary" wire:click="open({{ $row['id'] }})" target="open({{ $row['id'] }})" aria-expanded="{{ $openId === $row['id'] ? 'true' : 'false' }}">{{ $openId === $row['id'] ? 'Fechar' : 'Analisar' }}<span class="sr-only"> contestação de {{ $row['holder'] }}</span></x-bank.button>
                            </div>
                        </div>
                        @if($openId === $row['id'])
                            <div class="mt-4 grid gap-x-8 gap-y-5 border-t border-rule pt-4 lg:grid-cols-2">
                                <dl class="space-y-3 text-sm">
                                    <div><dt class="text-ink-soft">Protocolo</dt><dd class="figure font-semibold">{{ $row['protocol'] }}</dd></div>
                                    <div><dt class="text-ink-soft">Compra</dt><dd class="font-semibold [overflow-wrap:anywhere]">{{ $row['merchant'] }}</dd><dd class="figure">{{ $row['purchase'] }}</dd></div>
                                    <div><dt class="text-ink-soft">Cliente</dt><dd><a wire:navigate href="{{ $row['holderUrl'] }}" class="inline-flex min-h-11 items-center font-semibold text-action underline underline-offset-4 [overflow-wrap:anywhere]">{{ $row['holder'] }}</a></dd></div>
                                    <div><dt class="text-ink-soft">Contestada em</dt><dd class="figure font-semibold">{{ $row['openedAt'] }}</dd></div>
                                    <div><dt class="text-ink-soft">Relato</dt><dd class="whitespace-pre-line [overflow-wrap:anywhere]">{{ $row['description'] ?? 'Sem relato.' }}</dd></div>
                                </dl>
                                <x-operator.decision :row="$row" approve="accept" approve-label="Decidir a favor do cliente" reject-label="Decidir contra o cliente" />
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if($disputes->hasPages())
                <div class="border-t border-rule p-3">{{ $disputes->links('components.bank.pagination') }}</div>
            @endif
        @endif
    </section>
</div>
