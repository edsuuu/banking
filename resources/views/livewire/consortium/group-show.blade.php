<div @class(['grid max-w-7xl gap-10', 'xl:grid-cols-[minmax(0,1fr)_19rem] xl:gap-12' => $hasSimulator])>
    <div class="min-w-0">
        <x-bank.header :title="$group->name">
            Carta de <b class="figure whitespace-nowrap text-ink">{{ $credit }}</b> em {{ $group->months }} meses
            <x-slot:actions><a wire:navigate href="{{ route('consortium.index') }}" class="button button-secondary">Todos os grupos</a></x-slot:actions>
        </x-bank.header>

        @if($group->closed_on)
            <x-bank.notice tone="ok" class="mb-6">Encerrado em <span class="figure">{{ $group->closed_on->format('d/m/Y') }}</span>, na última assembleia. Num consórcio real o grupo encerra em até 120 dias da última assembleia.</x-bank.notice>
        @endif

        @if($mine)
            <div class="sheet mb-8 flex flex-wrap items-center justify-between gap-4 px-4 py-4">
                <p>A cota <b class="figure">{{ $mine->number }}</b> deste grupo é sua.</p>
                <a wire:navigate href="{{ route('consortium.quota', $mine->id) }}" class="button button-primary max-sm:w-full">Abrir minha cota</a>
            </div>
        @elseif($offer)
            <section class="sheet mb-8 p-4 sm:p-6" aria-labelledby="join-title">
                <h2 id="join-title" class="text-lg font-bold">Entrar no grupo</h2>
                <div class="mt-3 grid gap-x-10 gap-y-6 md:grid-cols-2">
                    <div>
                        <p class="text-sm text-ink-soft">{{ $offer['count'] }} {{ $offer['count'] === 1 ? 'parcela' : 'parcelas' }}, a primeira em <span class="figure">{{ $offer['firstDue'] }}</span></p>
                        @include('livewire.consortium.parts', ['parts' => $offer['parts'], 'total' => $offer['installment'], 'share' => $offer['share']])
                    </div>
                    <div class="flex flex-col gap-4">
                        <p class="text-sm">Somando tudo, você paga <b class="figure whitespace-nowrap">{{ $offer['total'] }}</b>.@if($offer['last']) A última parcela, de <b class="figure whitespace-nowrap">{{ $offer['last'] }}</b>, leva os centavos que sobram da divisão.@endif</p>
                        <p class="text-sm text-ink-soft">Nada é cobrado agora. Você ocupa a cota livre de menor número, e cada parcela sai do saldo no dia do vencimento. Este simulador não avalia se o grupo se sustenta; num consórcio real a administradora precisa provar isso antes da primeira assembleia.</p>
                        @error('join') <x-bank.notice tone="error">{{ $message }}</x-bank.notice> @enderror
                        @if($refusal)
                            @unless($errors->has('join')) <x-bank.notice tone="warn">{{ $refusal }}</x-bank.notice> @endunless
                        @else
                            <x-bank.button wire:click="join" class="mt-auto w-full" target="join" loading="Entrando...">Entrar no grupo</x-bank.button>
                        @endif
                    </div>
                </div>
            </section>
        @endif

        <section class="sheet px-4 py-4" aria-labelledby="money-title">
            <h2 id="money-title" class="font-bold">O dinheiro do grupo</h2>
            <dl class="statement-sum">
                <div><dt>Assembleias feitas</dt><dd class="figure">{{ $group->held_assemblies }} de {{ $group->months }}</dd></div>
                @if($nextAssembly)<div><dt>Próxima assembleia</dt><dd class="figure">{{ $nextAssembly }}</dd></div>@endif
                <div><dt>Fundo de reserva</dt><dd class="figure">{{ $reserve }}</dd></div>
                <div class="statement-total"><dt>Fundo comum</dt><dd class="figure">{{ $fund }}</dd></div>
            </dl>
            @if($advance)
                <p class="border-t border-rule pt-3 text-sm">O banco adiantou <b class="figure whitespace-nowrap">{{ $advance }}</b>, porque cota contemplada parou de pagar. Nesta simulação o banco adianta a diferença. Num consórcio real a garantia é executada e o grupo depende da cobrança.</p>
            @endif
        </section>

        <section class="mt-10" aria-labelledby="board-title">
            <h2 id="board-title" class="text-lg font-bold">Cotas</h2>
            <p class="mt-1 flex flex-wrap gap-x-5 gap-y-1 text-sm text-ink-soft">
                <span class="flex items-center gap-1.5"><span aria-hidden="true" class="size-3 bg-ink"></span>{{ $counts['contemplated'] ?? 0 }} {{ ($counts['contemplated'] ?? 0) === 1 ? 'contemplada' : 'contempladas' }}</span>
                @if($counts['excluded'] ?? 0)
                    <span class="flex items-center gap-1.5"><span aria-hidden="true" class="size-3 border border-debit"></span>{{ $counts['excluded'] }} {{ $counts['excluded'] === 1 ? 'excluída' : 'excluídas' }}</span>
                @endif
                <span class="flex items-center gap-1.5"><span aria-hidden="true" class="size-3 border border-ink bg-paper-raised"></span>{{ $counts['waiting'] ?? 0 }} à espera</span>
                <span class="flex items-center gap-1.5"><span aria-hidden="true" class="size-3 border border-dashed border-rule-strong"></span>{{ $counts['free'] ?? 0 }} {{ ($counts['free'] ?? 0) === 1 ? 'livre' : 'livres' }}</span>
            </p>
            <ol class="mt-3 grid grid-cols-[repeat(auto-fill,minmax(2.5rem,1fr))] gap-1.5">
                @foreach($board as $quota)
                    <li wire:key="board-{{ $quota['number'] }}" @class([
                        'figure flex h-10 items-center justify-center rounded-field border text-sm font-semibold',
                        'border-ink bg-ink text-paper' => $quota['state'] === 'contemplated',
                        'border-ink bg-paper-raised' => $quota['state'] === 'waiting',
                        'border-debit text-debit' => $quota['state'] === 'excluded',
                        'border-dashed border-rule-strong text-ink-mute' => $quota['state'] === 'free',
                        'outline-3 outline-offset-1 outline-action' => $quota['isMine'],
                    ])>{{ $quota['number'] }}<span class="sr-only">, {{ $quota['label'] }}@if($quota['isMine']), sua cota @endif</span></li>
                @endforeach
            </ol>
        </section>

        <section class="mt-10" aria-labelledby="assemblies-title">
            <h2 id="assemblies-title" class="mb-3 text-lg font-bold">Assembleias</h2>
            <div class="sheet">
                @if(count($assemblies) === 0)
                    <x-bank.empty title="Nenhuma assembleia ainda">A primeira é em <span class="figure">{{ $nextAssembly }}</span>. A ata de cada uma fica aqui, com a semente do sorteio.</x-bank.empty>
                @else
                    <table role="table" class="ledger">
                        <caption class="sr-only">Assembleias já feitas, da mais nova para a mais antiga</caption>
                        <thead role="rowgroup">
                            <tr role="row">
                                <th role="columnheader" scope="col" class="ledger-day">Data</th>
                                <th role="columnheader" scope="col" class="ledger-memo">Assembleia</th>
                                <th role="columnheader" scope="col" class="ledger-money">Fundo antes</th>
                                <th role="columnheader" scope="col" class="ledger-money">Fundo depois</th>
                            </tr>
                        </thead>
                        <tbody role="rowgroup">
                            @foreach($assemblies as $assembly)
                                <tr role="row" wire:key="assembly-{{ $assembly['number'] }}">
                                    <th role="rowheader" scope="row" class="ledger-day figure">{{ $assembly['heldOn'] }}</th>
                                    <td role="cell" class="ledger-memo"><a wire:navigate href="{{ $assembly['url'] }}" class="font-semibold">Assembleia {{ $assembly['number'] }}</a> <span class="text-ink-soft">{{ $assembly['winners'] ? "contemplou {$assembly['winners']}" : 'sem contemplação' }}</span></td>
                                    <td role="cell" class="ledger-money ledger-balance"><span class="ledger-tag">fundo antes </span>{{ $assembly['before'] }}</td>
                                    <td role="cell" class="ledger-money"><span class="ledger-tag">depois </span>{{ $assembly['after'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </section>

        <section class="mt-10 max-w-3xl" aria-labelledby="rules-title">
            <h2 id="rules-title" class="text-lg font-bold">Como a assembleia decide</h2>
            <ol class="mt-3 list-decimal space-y-2 pl-5">
                <li>Concorre a cota em dia que ainda não foi contemplada. Um sorteio põe todas em ordem, e a primeira leva a carta se o fundo comum cobrir.</li>
                <li>Depois vale o maior lance, se ele e o fundo comum juntos cobrirem outra carta. No empate, ganha quem saiu antes no sorteio.</li>
                <li>Enquanto o fundo comum cobrir mais uma carta, a próxima da ordem sorteada também é contemplada.</li>
                <li>Na última assembleia não há lance. Toda cota em dia que faltar recebe a carta, a cota em atraso recebe de volta o que pôs no fundo comum, e a sobra da reserva é dividida.</li>
            </ol>
            <p class="mt-4 text-sm text-ink-soft">A taxa de administração é de {{ $adminFee }} do crédito e o fundo de reserva, de {{ $reserveRate }}, somando o prazo todo. Nesta simulação o crédito e a parcela não são reajustados. Num consórcio real eles mudam pelo índice ou pelo preço do bem previsto em contrato. O dinheiro do grupo não rende nesta simulação; num consórcio real ele fica aplicado.</p>
        </section>
    </div>

    @if($hasSimulator) <livewire:consortium.hold-assembly :group="$group->id" :key="'hold-'.$group->nextAssembly()" /> @endif
</div>
