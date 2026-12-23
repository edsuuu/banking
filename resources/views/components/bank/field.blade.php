@props(['name', 'label'])

<div {{ $attributes->only('class') }}>
    <label for="{{ $name }}" class="block text-sm font-bold text-slate-700 mb-2">{{ $label }}</label>
    <input
        id="{{ $name }}"
        type="text"
        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
        {{ $attributes->except('class')->merge(['wire:model' => $name]) }}
        @class(['form-input-custom px-5', 'error' => $errors->has($name)])
    />
    @error($name) <p id="{{ $name }}-error" class="mt-1 text-xs font-bold text-red-600">{{ $message }}</p> @enderror
</div>
