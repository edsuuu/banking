<div>
    @if($paginator->hasPages())
        <nav aria-label="Folhas do extrato" class="no-print flex items-center justify-between gap-3">
            <x-bank.button variant="secondary" wire:click="previousPage('{{ $paginator->getPageName() }}')" x-on:click="$el.closest('[data-sheet]')?.scrollIntoView()" :disabled="$paginator->onFirstPage()">Mais novos</x-bank.button>
            <p class="text-center text-sm font-semibold text-ink-soft" aria-live="polite">Folha {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</p>
            <x-bank.button variant="secondary" wire:click="nextPage('{{ $paginator->getPageName() }}')" x-on:click="$el.closest('[data-sheet]')?.scrollIntoView()" :disabled="! $paginator->hasMorePages()">Mais antigos</x-bank.button>
        </nav>
    @endif
</div>
