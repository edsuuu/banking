@props(['label', 'name', 'detail' => '', 'amount' => null])

<div {{ $attributes->class('border-t border-rule py-3') }}>
    <dt class="text-sm text-ink-soft">{{ $label }}</dt>
    <dd class="flex flex-wrap items-baseline justify-between gap-x-6">
        <span class="font-semibold [overflow-wrap:anywhere]">{{ $name }}</span>
        @if($amount)<span class="figure whitespace-nowrap font-semibold">{{ $amount }}</span>@endif
    </dd>
    @if($detail)<dd class="figure text-sm text-ink-soft">{{ $detail }}</dd>@endif
</div>
