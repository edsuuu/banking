<div class="max-w-6xl">
    <x-bank.header title="Saques">
        Disponível: <b class="figure whitespace-nowrap text-ink" data-testid="available">{{ $available }}</b> · Retido: <b class="figure whitespace-nowrap text-ink">{{ $held }}</b>
        <x-slot:actions>
            <x-bank.button wire:click="openForm" target="openForm" loading="Abrindo...">Novo Saque</x-bank.button>
        </x-slot:actions>
    </x-bank.header>

    <section aria-labelledby="bank-account-title" class="mb-10">
        <h2 id="bank-account-title" class="mb-3 text-lg font-bold">Conta que recebe</h2>
        <div class="sheet flex flex-wrap items-center justify-between gap-4 px-4 py-4">
            @if($activeBankAccount)
                <div class="min-w-0">
                    <p class="font-semibold [overflow-wrap:anywhere]">{{ $activeBankAccount->bank_name }}</p>
                    <p class="figure text-sm text-ink-soft">{{ $activeBankAccount->formatted_account }}</p>
                    @if($activeBankAccount->formatted_pix_key)<p class="figure text-sm text-ink-soft [overflow-wrap:anywhere]">Pix: {{ $activeBankAccount->formatted_pix_key }}</p>@endif
                </div>
                <x-bank.button variant="secondary" wire:click="openBankAccountForm" target="openBankAccountForm" loading="Abrindo...">Alterar Conta</x-bank.button>
            @else
                <p class="text-ink-soft">Nenhuma conta cadastrada. O saque precisa de uma conta em outro banco.</p>
                <x-bank.button variant="secondary" wire:click="openBankAccountForm" target="openBankAccountForm" loading="Abrindo...">Cadastrar Conta</x-bank.button>
            @endif
        </div>
    </section>

    <section aria-labelledby="history-title">
        <h2 id="history-title" class="mb-3 text-lg font-bold">Histórico</h2>
        @error('withdrawal') <x-bank.notice tone="error" class="mb-3">{{ $message }}</x-bank.notice> @enderror
        <div class="sheet" data-sheet>
            @if($withdrawals->isEmpty())
                <x-bank.empty title="Nenhum saque ainda">O valor pedido fica retido até o saque sair ou voltar para o saldo.</x-bank.empty>
            @else
                <ul class="divide-y divide-rule">
                    @foreach($withdrawals as $withdrawal)
                        <li wire:key="withdrawal-{{ $withdrawal->id }}" class="px-4 py-4">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1">
                                <p class="font-semibold">{{ $withdrawal->withdrawalMethod?->label ?? mb_strtoupper($withdrawal->method) }}</p>
                                <p class="figure font-semibold">{{ $withdrawal->formattedAmount() }}</p>
                                <p class="figure w-full text-sm text-ink-soft sm:w-auto sm:grow">{{ $withdrawal->processed_at ? 'Terminou' : 'Pedido' }} em {{ ($withdrawal->processed_at ?? $withdrawal->created_at)->format('d/m/Y H:i') }}</p>
                                <x-bank.badge :tone="['completed' => 'ok', 'pending' => 'warn', 'failed' => 'error'][$withdrawal->status] ?? 'info'">{{ $withdrawal->transactionStatus?->label ?? $withdrawal->status }}</x-bank.badge>
                            </div>
                            @if($withdrawal->isPending())
                                <div class="mt-3 flex flex-wrap items-center gap-2">
                                    <x-bank.button variant="danger" wire:click="cancel({{ $withdrawal->id }})" target="cancel({{ $withdrawal->id }})" loading="Cancelando...">Cancelar saque</x-bank.button>
                                    @if($hasSimulator)
                                        <div role="group" aria-label="Simulador" class="flex flex-wrap items-center gap-2 rounded-field border border-ink bg-sim/20 py-1 pl-3 pr-1 text-sm font-semibold">
                                            Simulador
                                            <x-bank.button variant="sim" wire:click="settle({{ $withdrawal->id }})" target="settle({{ $withdrawal->id }})" loading="Liquidando...">Liquidar</x-bank.button>
                                            <x-bank.button variant="sim" wire:click="reject({{ $withdrawal->id }})" target="reject({{ $withdrawal->id }})" loading="Recusando...">Recusar</x-bank.button>
                                        </div>
                                    @endif
                                </div>
                            @elseif($withdrawal->failure_reason)
                                <p class="mt-1 text-sm text-ink-soft">{{ $withdrawal->failure_reason }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if($withdrawals->hasPages())
                    <div class="border-t border-rule p-3">{{ $withdrawals->links('components.bank.pagination') }}</div>
                @endif
            @endif
        </div>
    </section>
</div>
