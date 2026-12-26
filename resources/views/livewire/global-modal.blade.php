<div>
    @if($isOpen)
        <div class="relative z-999" aria-labelledby="modal-title" role="dialog" aria-modal="true"
             x-data="{ show: @entangle('isOpen') }"
             x-show="show"
             x-transition:enter="ease-out duration-300"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-200"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0">

            <div class="fixed inset-0 bg-ink/60"
                 aria-hidden="true"
                 wire:click="closeModal"></div>

            <div class="fixed inset-0 z-10 overflow-y-auto">
                <div class="flex min-h-full items-end justify-center p-3 text-center sm:items-center" wire:click.self="closeModal">
                    <div
                         x-show="show"
                         x-trap.noscroll="show"
                         x-transition:enter="ease-out duration-300"
                         x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                         x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                         x-transition:leave="ease-in duration-200"
                         x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                         x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                         wire:keydown.escape.window="closeModal">


                        <div>
                            @if($component)
                                @livewire($component, $params, key($component))
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
