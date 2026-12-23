<form wire:submit="save('{{ $row['name'] }}')" class="sheet self-start p-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="font-semibold">{{ $title }}</h3>
        @if($isNow)<x-bank.badge tone="ok">Valendo agora</x-bank.badge>@endif
    </div>
    <p class="mt-2 text-sm text-ink-soft">Ainda pode sair <b class="figure whitespace-nowrap text-ink">{{ $row['remaining'] }}</b> de <b class="figure whitespace-nowrap text-ink">{{ $row['limit'] }}</b></p>
    <x-bank.field :name="$row['name']" label="Novo limite, em reais" money class="mt-4" />
    <x-bank.button type="submit" variant="secondary" class="mt-3 w-full" target="save('{{ $row['name'] }}')" loading="Salvando...">Mudar limite</x-bank.button>
    @if($row['pending'])
        <x-bank.notice tone="warn" class="mt-4">{{ $row['pending'] }} A norma prevê de 24 a 48 horas. Nesta simulação o aumento é sempre aceito.</x-bank.notice>
    @elseif($row['saved'])
        <x-bank.notice tone="ok" class="mt-4">{{ $row['saved'] }}</x-bank.notice>
    @endif
</form>
