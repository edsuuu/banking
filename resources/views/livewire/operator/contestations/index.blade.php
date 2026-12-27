<div class="max-w-6xl">
    <x-bank.header title="Contestações">Pix contestado por golpe. Aceitar devolve só o que está separado na conta de quem recebeu</x-bank.header>

    @if($done)
        <x-bank.notice tone="ok" class="mb-6">{{ $done }}</x-bank.notice>
    @endif

    <section class="sheet overflow-hidden" aria-label="Pix contestados" data-sheet>
        @if($rows === [])
            <x-bank.empty title="Nenhum Pix contestado">Quando alguém contestar um Pix pelo comprovante, o caso aparece aqui.</x-bank.empty>
        @else
            <ul class="divide-y divide-rule">
                @foreach($rows as $row)
                    <li wire:key="case-{{ $row['id'] }}" class="px-4 py-4">
                        <div class="grid gap-x-6 gap-y-2 md:grid-cols-[9rem_minmax(0,1fr)_10rem_auto] md:items-start">
                            <p><span class="figure block text-lg font-semibold whitespace-nowrap">{{ $row['requested'] }}</span>@unless($row['isOwn'])<span class="text-sm text-ink-soft">{{ $row['situation'] }}</span>@endunless</p>
                            <p class="min-w-0 text-sm"><span class="block text-base font-semibold [overflow-wrap:anywhere]">{{ $row['payer'] }}</span><span class="text-ink-soft">contra <span class="[overflow-wrap:anywhere]">{{ $row['receiver'] }}</span></span></p>
                            <p class="text-sm">@if($row['isOwn'])<span class="text-ink-soft">Sua conta é parte</span>@else<span class="text-ink-soft md:block">Já separado </span><b class="figure whitespace-nowrap">{{ $row['held'] }}</b>@endif</p>
                            <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 md:flex-col md:items-end">
                                <p class="text-sm">Responder até <b class="figure whitespace-nowrap">{{ $row['answerBy'] }}</b></p>
                                <x-bank.button variant="secondary" wire:click="open({{ $row['id'] }})" target="open({{ $row['id'] }})" aria-expanded="{{ $openId === $row['id'] ? 'true' : 'false' }}">{{ $openId === $row['id'] ? 'Fechar' : 'Analisar' }}<span class="sr-only"> contestação de {{ $row['payer'] }}</span></x-bank.button>
                            </div>
                        </div>
                        @if($openId === $row['id'])
                            <div class="mt-4 grid gap-x-8 gap-y-5 border-t border-rule pt-4 lg:grid-cols-2">
                                @unless($row['isOwn'])
                                    <dl class="space-y-3 text-sm">
                                        <div><dt class="text-ink-soft">Protocolo</dt><dd class="figure font-semibold">{{ $row['protocol'] }}</dd></div>
                                        <div><dt class="text-ink-soft">Pix original</dt><dd class="figure font-semibold">{{ $row['paid'] }}, em {{ $row['paidAt'] }}</dd></div>
                                        <div><dt class="text-ink-soft">Quem pagou</dt><dd><a wire:navigate href="{{ $row['payerUrl'] }}" class="inline-flex min-h-11 items-center font-semibold text-action underline underline-offset-4 [overflow-wrap:anywhere]">{{ $row['payer'] }}</a></dd></div>
                                        <div><dt class="text-ink-soft">Quem recebeu</dt><dd><a wire:navigate href="{{ $row['receiverUrl'] }}" class="inline-flex min-h-11 items-center font-semibold text-action underline underline-offset-4 [overflow-wrap:anywhere]">{{ $row['receiver'] }}</a></dd></div>
                                        @if($row['heldElsewhere'])
                                            <div><dt class="text-ink-soft">Retido fora deste caso, na conta de quem recebeu</dt><dd class="figure font-semibold">{{ $row['heldElsewhere'] }}</dd></div>
                                        @endif
                                        <div><dt class="text-ink-soft">Contestado em</dt><dd class="figure font-semibold">{{ $row['openedAt'] }}</dd></div>
                                        <div><dt class="text-ink-soft">Relato</dt><dd class="whitespace-pre-line [overflow-wrap:anywhere]">{{ $row['description'] ?? 'Sem relato.' }}</dd></div>
                                    </dl>
                                @endunless
                                <div class="space-y-4">
                                    @if($row['isWaitingForReview'])
                                        <x-bank.notice tone="warn">Quem recebeu tem uma operação em conferência. Decida essa operação em <a wire:navigate href="{{ route('operator.reviews.index') }}" class="font-bold underline underline-offset-3">Análises</a> antes de aceitar. Se ela for rejeitada, o valor vem para este caso.</x-bank.notice>
                                    @endif
                                    <x-operator.decision :row="$row" approve="accept" :approve-label="'Aceitar e devolver '.$row['held']" reject-label="Não aceitar" />
                                </div>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if($cases->hasPages())
                <div class="border-t border-rule p-3">{{ $cases->links('components.bank.pagination') }}</div>
            @endif
        @endif
    </section>
</div>
