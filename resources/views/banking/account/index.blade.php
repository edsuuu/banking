<x-app-layout>
    <flux:main>
        <livewire:account.index />
        @if(config('banking.simulator'))
            <livewire:simulator.index />
        @endif
        <x-bank.study-notice />
    </flux:main>
</x-app-layout>
