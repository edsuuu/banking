<div class="mx-auto max-w-xl">
    <h1 class="sr-only">Comprovante</h1>
    <x-bank.receipt :title="$title" :amount="$amount" :identifier="$transaction->identifier()" :code="$transaction->authenticationCode()">
        <p class="font-semibold [overflow-wrap:anywhere]">{{ $memo }}</p>
        <p class="text-sm text-ink-soft">{{ $isCredit ? 'Entrou na sua conta' : 'Saiu da sua conta' }}</p>
        <dl class="mt-5">
            @foreach($from as $party)
                <x-bank.party label="De" :name="$party['name']" :detail="$party['detail']" :amount="$party['amount']" />
            @endforeach
            @foreach($to as $party)
                <x-bank.party label="Para" :name="$party['name']" :detail="$party['detail']" :amount="$party['amount']" />
            @endforeach
            <div class="grid grid-cols-2 gap-4 border-t border-rule pt-3">
                <div><dt class="text-sm text-ink-soft">Data contábil</dt><dd class="figure font-semibold">{{ $businessDate }}</dd></div>
                <div><dt class="text-sm text-ink-soft">Registrado em</dt><dd class="figure font-semibold">{{ $registeredAt }}</dd></div>
            </div>
            @if($reversedIdentifier)
                <div class="mt-3 border-t border-rule pt-3"><dt class="text-sm text-ink-soft">Desfaz o lançamento</dt><dd class="figure font-semibold">{{ $reversedIdentifier }}</dd></div>
            @endif
        </dl>
        @includeIf("banking.receipts.{$transaction->kind}")
    </x-bank.receipt>
    <div class="no-print mt-8 flex flex-wrap gap-2">
        <x-bank.button x-data x-on:click="window.print()">Imprimir</x-bank.button>
        <a wire:navigate href="{{ route('statement.index') }}" class="button button-secondary">Ver extrato</a>
    </div>
</div>
