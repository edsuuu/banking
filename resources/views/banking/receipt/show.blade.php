<x-app-layout title="Comprovante">
    <livewire:receipt.show :transaction="request()->route('transaction')" />
</x-app-layout>
