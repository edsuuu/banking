<dl class="my-3 divide-y divide-rule text-sm">
    @foreach($parts as $label => $part)
        <div class="flex flex-wrap items-baseline justify-between gap-x-4 py-1.5">
            <dt class="text-ink-soft">{{ $label }}</dt>
            <dd class="figure whitespace-nowrap font-semibold"><span class="mr-2 font-normal text-ink-soft">{{ $part['share'] }}</span>{{ $part['amount'] }}</dd>
        </div>
    @endforeach
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 pt-2">
        <dt class="font-semibold">Parcela</dt>
        <dd class="figure whitespace-nowrap text-lg font-semibold"><span class="mr-2 text-sm font-normal text-ink-soft">{{ $share }}</span>{{ $total }}</dd>
    </div>
</dl>
<p class="text-xs text-ink-soft">As porcentagens são sobre o crédito.</p>
