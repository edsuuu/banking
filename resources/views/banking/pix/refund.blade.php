<x-app-layout title="Devolver Pix">
    @include('banking.pix.nav')
    <livewire:pix.refund :payment="request()->route('payment')" />
</x-app-layout>
