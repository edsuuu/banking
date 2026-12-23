@props(['name', 'label', 'modifiers' => '', 'hint' => null, 'money' => false, 'livewire' => true])

<div {{ $attributes->only('class') }}>
    <label for="{{ $name }}" class="mb-1.5 block text-sm font-semibold">{{ $label }}</label>
    <input
        id="{{ $name }}"
        @if($livewire) wire:model{{ $modifiers }}="{{ $name }}" @else name="{{ $name }}" @endif
        @if($money) x-data x-mask:dynamic="$money($input, ',', '.')" inputmode="decimal" autocomplete="off" placeholder="0,00" @endif
        @error($name) aria-invalid="true" @enderror
        @if($hint || $errors->has($name)) aria-describedby="{{ $name }}-note" @endif
        {{ $attributes->except('class')->merge(['type' => 'text']) }}
        @class(['field-input', 'field-money' => $money])
    />
    @error($name)
        <p id="{{ $name }}-note" class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p>
    @elseif($hint)
        <p id="{{ $name }}-note" class="mt-1.5 text-sm text-ink-soft">{{ $hint }}</p>
    @enderror
</div>
