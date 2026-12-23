@props(['entries'])

<ul class="divide-y divide-slate-200">
    @forelse($entries as $entry)
        <li wire:key="entry-{{ $entry->id }}" class="flex items-baseline justify-between gap-4 py-3">
            <div class="min-w-0">
                <p class="text-sm font-semibold text-slate-800 break-words">{{ $entry->memo }}</p>
                <p class="text-xs text-slate-500">{{ $entry->transaction->business_date->format('d/m/Y') }}</p>
            </div>
            <div class="shrink-0 text-right tabular-nums">
                <p @class(['text-sm font-bold', 'text-green-700' => $entry->amount_cents > 0, 'text-red-700' => $entry->amount_cents < 0])>{{ $entry->formattedAmount() }}</p>
                <p class="text-xs text-slate-500"><span class="sr-only">Saldo depois:</span> {{ $entry->formattedBalance() }}</p>
            </div>
        </li>
    @empty
        <li class="py-6 text-center text-sm text-slate-500">Nenhum lançamento ainda.</li>
    @endforelse
</ul>
