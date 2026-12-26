@props(['title'])

<div {{ $attributes->class('ruled-empty px-4 py-12 text-center') }}>
    <p class="font-semibold">{{ $title }}</p>
    <div class="mx-auto mt-1 max-w-md text-sm text-ink-soft">{{ $slot }}</div>
</div>
