@props(['cents', 'text'])

<div class="figure-fit">
    <p
        {{ $attributes->class('figure font-semibold') }}
        style="--characters: {{ mb_strlen($text) }}"
        x-data="ledgerBalance"
        data-cents="{{ $cents }}"
    >{{ $text }}</p>
</div>
