@props(['link'])

<a wire:navigate href="{{ $link['url'] }}" @if($link['isActive']) aria-current="page" @endif {{ $attributes }}>
    <x-bank.icon :name="$link['icon']" class="text-xl" />
    <span>{{ $link['label'] }}</span>
</a>
