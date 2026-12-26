<x-app-layout title="Conta">
    <div @class(['grid max-w-7xl gap-10', 'xl:grid-cols-[minmax(0,1fr)_19rem] xl:gap-12' => config('banking.simulator')])>
        <livewire:account.index />
        @if(config('banking.simulator'))
            <livewire:simulator.index />
        @endif
    </div>
</x-app-layout>
