@props(['name', 'label', 'hint' => null])

<div {{ $attributes->only('class') }}>
    <label for="{{ $name }}" class="mb-1.5 block text-sm font-semibold">{{ $label }}</label>
    <textarea
        id="{{ $name }}"
        wire:model="{{ $name }}"
        @error($name) aria-invalid="true" @enderror
        @if($hint || $errors->has($name)) aria-describedby="{{ $name }}-note" @endif
        {{ $attributes->except('class')->merge(['rows' => 3]) }}
        class="field-input"
    ></textarea>
    @error($name)
        <p id="{{ $name }}-note" class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p>
    @elseif($hint)
        <p id="{{ $name }}-note" class="mt-1.5 text-sm text-ink-soft">{{ $hint }}</p>
    @enderror
</div>
