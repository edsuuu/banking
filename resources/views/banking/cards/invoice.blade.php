<x-app-layout title="Fatura do cartão">
    <livewire:cards.invoice :invoice="request()->route('invoice')" />
</x-app-layout>
