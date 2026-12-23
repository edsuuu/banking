@props(['title'])

<header {{ $attributes->class('mb-8 flex flex-wrap items-end justify-between gap-x-8 gap-y-5') }}>
    <div class="min-w-0">
        <h1 tabindex="-1" class="display text-4xl sm:text-5xl">{{ $title }}</h1>
        <div class="mt-2 text-ink-soft">{{ $slot }}</div>
    </div>
    @isset($actions)
        <div class="no-print flex flex-wrap gap-2">{{ $actions }}</div>
    @endisset
</header>
