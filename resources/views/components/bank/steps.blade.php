@props(['steps', 'current'])

<ol {{ $attributes->class('flex border-b-2 border-ink') }} aria-label="Etapas">
    @foreach($steps as $step)
        <li
            @if($loop->iteration === $current) aria-current="step" @endif
            @class([
                'flex flex-1 items-baseline gap-2 px-3 py-2.5 text-sm font-semibold',
                'rounded-t-field bg-ink text-paper' => $loop->iteration === $current,
                'text-ink-soft' => $loop->iteration !== $current,
            ])
        >
            <span class="figure">{{ $loop->iteration }}</span>
            <span @class(['max-sm:sr-only' => count($steps) > 3 && $loop->iteration !== $current, 'max-sm:whitespace-nowrap' => count($steps) > 3 && $loop->iteration === $current])>{{ $step }}@if($loop->iteration < $current)<span class="sr-only"> (feito)</span>@endif</span>
        </li>
    @endforeach
</ol>
