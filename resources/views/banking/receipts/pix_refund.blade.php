<dl class="mt-3 space-y-3 border-t border-rule pt-3">
    @if($pixRefund->description)<div><dt class="text-sm text-ink-soft">Motivo</dt><dd class="[overflow-wrap:anywhere]">{{ $pixRefund->description }}</dd></div>@endif
    <div><dt class="text-sm text-ink-soft">Identificador da devolução</dt><dd class="figure text-sm font-semibold [overflow-wrap:anywhere]">{{ $pixRefund->return_id }}</dd></div>
    <div class="border-t border-rule pt-3">
        <dt class="text-sm text-ink-soft">Pix original, de {{ $pix->created_at->format('d/m/Y \à\s H:i:s') }}</dt>
        <dd class="flex flex-wrap items-baseline justify-between gap-x-4"><a wire:navigate href="{{ route('receipt.show', $pix->ledger_transaction_id) }}" class="figure text-sm underline underline-offset-4 [overflow-wrap:anywhere]">{{ $pix->end_to_end_id }}</a><b class="figure">{{ $pixAmount }}</b></dd>
    </div>
</dl>
