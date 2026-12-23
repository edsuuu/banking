@props(['tone' => 'info'])

<span {{ $attributes->class([
    'inline-flex items-center gap-1.5 whitespace-nowrap rounded-field border px-2 py-0.5 text-xs font-bold',
    'border-ok text-ok' => $tone === 'ok',
    'border-warn text-warn' => $tone === 'warn',
    'border-debit text-debit' => $tone === 'error',
    'border-ink-mute text-ink-soft' => $tone === 'info',
]) }}>{{ $slot }}</span>
