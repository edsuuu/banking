<x-app-layout title="Ata da assembleia">
    <livewire:consortium.assembly-show :group="request()->route('group')" :number="request()->route('number')" />
</x-app-layout>
