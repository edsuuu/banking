@props(['label', 'tabs'])

<nav aria-label="{{ $label }}" class="no-print mb-7 flex gap-5 border-b border-rule text-[0.9375rem] sm:gap-8">
    @foreach($tabs as $route => $tab)
        <a
            wire:navigate
            href="{{ route($route) }}"
            @if(request()->routeIs($route)) aria-current="page" @endif
            @class([
                '-mb-px inline-flex min-h-11 items-center border-b-3 font-semibold',
                'border-ink text-ink' => request()->routeIs($route),
                'border-transparent text-ink-soft hover:border-rule-strong hover:text-ink' => ! request()->routeIs($route),
            ])
        >{{ $tab }}</a>
    @endforeach
</nav>
