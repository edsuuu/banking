<div class="max-w-6xl">
    <x-bank.header title="Contas">Procure a pessoa para ver a conta, bloquear ou desbloquear</x-bank.header>

    <form wire:submit class="mb-6 grid items-end gap-4 sm:grid-cols-[minmax(0,28rem)_auto]" role="search" aria-label="Procurar conta">
        <x-bank.field name="search" label="Nome, e-mail, documento ou número da conta" type="search" modifiers=".live.debounce.400ms" maxlength="100" autocomplete="off" />
        <label class="choice justify-self-start sm:mb-0.5"><input type="checkbox" wire:model.live="onlyBlocked">Só contas bloqueadas</label>
    </form>

    <p wire:loading.delay role="status" class="mb-3 text-sm font-semibold text-ink-soft">Procurando contas...</p>
    <section class="sheet overflow-hidden" aria-label="Contas encontradas" data-sheet wire:loading.delay.class="opacity-50">
        @if($rows === [])
            <x-bank.empty title="Nenhuma conta encontrada">Confira o que foi digitado. O documento precisa estar completo, e o número da conta leva o dígito.</x-bank.empty>
        @else
            <ul class="divide-y divide-rule">
                @foreach($rows as $row)
                    <li wire:key="{{ $row['url'] }}">
                        <a wire:navigate href="{{ $row['url'] }}" class="grid gap-x-6 gap-y-1 px-4 py-4 hover:bg-action/5 md:grid-cols-[minmax(0,1fr)_11rem_7rem_7rem] md:items-baseline">
                            <span class="font-semibold [overflow-wrap:anywhere]">{{ $row['holder'] }}</span>
                            <span class="figure text-sm text-ink-soft"><span class="sr-only">Documento </span>{{ $row['document'] }}</span>
                            <span class="figure text-sm"><span class="sr-only">Conta </span>{{ $row['number'] }}</span>
                            <span>@if($row['isBlocked'])<x-bank.badge tone="error">Bloqueada</x-bank.badge>@else<span class="text-sm text-ink-soft">Sem bloqueio</span>@endif</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if($wallets->hasPages())
                <div class="border-t border-rule p-3">{{ $wallets->links('components.bank.pagination') }}</div>
            @endif
        @endif
    </section>
</div>
