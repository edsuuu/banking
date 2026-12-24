<div class="max-w-6xl">
    <x-bank.header title="Consórcio">Um grupo junta dinheiro todo mês, e em cada assembleia alguém recebe a carta de crédito</x-bank.header>

    @if(count($quotas) > 0)
        <section aria-labelledby="quotas-title" class="mb-10">
            <h2 id="quotas-title" class="mb-3 text-lg font-bold">Suas cotas</h2>
            <ul class="sheet divide-y divide-rule">
                @foreach($quotas as $quota)
                    <li wire:key="quota-{{ $quota['id'] }}">
                        <a wire:navigate href="{{ $quota['url'] }}" class="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-6 gap-y-1 px-4 py-4 hover:bg-action/5">
                            <span class="font-semibold">{{ $quota['name'] }}</span>
                            <span class="figure text-right font-semibold">{{ $quota['credit'] }}</span>
                            <span class="text-sm text-ink-soft">{{ $quota['progress'] }} parcelas pagas @if($quota['nextAssembly']) · assembleia em {{ $quota['nextAssembly'] }} @else · grupo encerrado @endif</span>
                            <x-bank.badge :tone="$quota['tone']" class="justify-self-end">{{ $quota['status'] }}</x-bank.badge>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section aria-labelledby="groups-title">
        <h2 id="groups-title" class="mb-3 text-lg font-bold">Grupos</h2>
        @if(count($groups) === 0)
            <div class="sheet"><x-bank.empty title="Nenhum grupo aberto">Quando o banco abrir um grupo, ele aparece aqui com o crédito, o prazo, as taxas e as cotas livres.</x-bank.empty></div>
        @else
            <ul class="grid gap-4 md:grid-cols-2">
                @foreach($groups as $group)
                    <li wire:key="group-{{ $group['id'] }}" class="sheet flex flex-col p-4 sm:p-6">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="font-bold">{{ $group['name'] }}</h3>
                            <x-bank.badge>{{ $group['status'] }}</x-bank.badge>
                        </div>
                        <p class="figure mt-3 text-3xl font-semibold">{{ $group['credit'] }}</p>
                        <p class="mt-1 text-sm text-ink-soft">
                            @if($group['installment'])
                                {{ $group['installmentCount'] }} {{ $group['installmentCount'] === 1 ? 'parcela' : 'parcelas' }} de <b class="figure whitespace-nowrap text-ink">{{ $group['installment'] }}</b> para quem entra agora
                            @else
                                Todas as assembleias já aconteceram
                            @endif
                        </p>
                        <dl class="mb-5 mt-4 divide-y divide-rule border-y border-rule text-sm">
                            <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Prazo do grupo</dt><dd class="figure whitespace-nowrap font-semibold">{{ $group['months'] }} meses</dd></div>
                            <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Taxa de administração, no prazo todo</dt><dd class="figure whitespace-nowrap font-semibold">{{ $group['adminFee'] }}</dd></div>
                            <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Fundo de reserva, no prazo todo</dt><dd class="figure whitespace-nowrap font-semibold">{{ $group['reserve'] }}</dd></div>
                            <div class="flex items-baseline justify-between gap-4 py-2"><dt class="text-ink-soft">Cotas livres</dt><dd class="figure whitespace-nowrap font-semibold">{{ $group['free'] }}</dd></div>
                        </dl>
                        <a wire:navigate href="{{ $group['url'] }}" class="button button-secondary mt-auto w-full" aria-label="Ver grupo {{ $group['name'] }}">Ver grupo</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</div>
