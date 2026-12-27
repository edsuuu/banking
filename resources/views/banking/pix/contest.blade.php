<x-app-layout title="Contestar Pix">
    @include('banking.pix.nav')
    <livewire:pix.contest :payment="request()->route('payment')" />
</x-app-layout>
