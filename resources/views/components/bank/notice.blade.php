@props(['tone' => 'info'])

<div
    {{ $attributes->merge(['role' => $tone === 'error' ? 'alert' : 'status'])->class([
        'flex items-start gap-3 rounded-field border-l-4 bg-paper-raised px-4 py-3 text-sm font-medium',
        'border-ok text-ok' => $tone === 'ok',
        'border-warn text-warn' => $tone === 'warn',
        'border-debit text-debit' => $tone === 'error',
        'border-ink-mute text-ink-soft' => $tone === 'info',
    ]) }}
>
    <x-bank.icon :name="['ok' => 'check_circle', 'warn' => 'warning', 'error' => 'error', 'info' => 'info'][$tone]" class="text-xl leading-5" />
    <div class="min-w-0">{{ $slot }}</div>
</div>
