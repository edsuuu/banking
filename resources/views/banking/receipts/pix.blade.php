<dl class="mt-3 space-y-3 border-t border-rule pt-3">
    @if($pix->visibleKey())<div><dt class="text-sm text-ink-soft">Chave</dt><dd class="figure font-semibold [overflow-wrap:anywhere]">{{ $pix->visibleKey() }}</dd></div>@endif
    @if($pix->description)<div><dt class="text-sm text-ink-soft">Mensagem</dt><dd class="[overflow-wrap:anywhere]">{{ $pix->description }}</dd></div>@endif
    @if($pix->txid)<div><dt class="text-sm text-ink-soft">Identificador do código</dt><dd class="figure font-semibold [overflow-wrap:anywhere]">{{ $pix->txid }}</dd></div>@endif
    <div><dt class="text-sm text-ink-soft">Identificador fim a fim</dt><dd class="figure text-sm font-semibold [overflow-wrap:anywhere]">{{ $pix->end_to_end_id }}</dd></div>
    @foreach($pixRefunds as $refund)
        <div class="border-t border-rule pt-3">
            <dt class="text-sm text-ink-soft">Devolução de {{ $refund['date'] }}</dt>
            <dd class="flex flex-wrap items-baseline justify-between gap-x-4"><a wire:navigate href="{{ route('receipt.show', $refund['transactionId']) }}" class="figure text-sm underline underline-offset-4 [overflow-wrap:anywhere]">{{ $refund['id'] }}</a><b class="figure">{{ $refund['amount'] }}</b></dd>
        </div>
    @endforeach
</dl>
@if($pixRefundUrl)<a wire:navigate href="{{ $pixRefundUrl }}" class="no-print button button-secondary mt-5">Devolver este Pix</a>@endif
@if($pixContest)<a wire:navigate href="{{ route('pix.contest', $pix->id) }}" class="no-print button button-secondary mt-5">{{ $pixContest }}</a>@endif
