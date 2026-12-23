@props(['title'])

<div {{ $attributes->class('w-[calc(100vw-1.5rem)] rounded-sheet border border-rule bg-paper-raised text-left shadow-xl') }}>
    <header class="flex items-start justify-between gap-4 px-5 pt-5 sm:px-7 sm:pt-6">
        <h2 id="modal-title" class="display text-3xl">{{ $title }}</h2>
        <button type="button" wire:click="close" aria-label="Fechar" class="-mr-2 grid size-11 shrink-0 cursor-pointer place-items-center rounded-field text-ink-soft hover:text-ink"><x-bank.icon name="close" /></button>
    </header>
    <div class="px-5 pb-5 pt-5 sm:px-7 sm:pb-7">{{ $slot }}</div>
</div>
