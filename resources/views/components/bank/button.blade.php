@props(['variant' => 'primary', 'target' => null, 'loading' => 'Aguarde...'])

<button
    {{ $attributes->class(['button', "button-{$variant}"])->merge(['type' => 'button']) }}
    {{-- Botão de enviar fica com o Livewire, que já o desliga: os dois juntos deixam o botão preso quando o servidor falha. --}}
    @if($target && $attributes->get('type') !== 'submit') wire:loading.attr="disabled" wire:target="{{ $target }}" @endif
>
    @if($target)
        <span wire:loading.remove wire:target="{{ $target }}">{{ $slot }}</span>
        <span wire:loading wire:target="{{ $target }}">{{ $loading }}</span>
    @else
        {{ $slot }}
    @endif
</button>
