<x-app-layout title="Receber Pix">
    @include('banking.pix.nav')
    <div @class(['grid max-w-7xl gap-10', 'xl:grid-cols-[minmax(0,1fr)_19rem] xl:gap-12' => config('banking.simulator')])>
        <livewire:pix.receive />
        @if(config('banking.simulator'))
            <livewire:pix.receive-from-outside />
        @endif
    </div>
</x-app-layout>
