<div class="max-w-6xl">
    <x-bank.header title="Painel da operação">O que está esperando alguém do banco</x-bank.header>

    <x-bank.notice :tone="$isHealthy ? 'ok' : 'error'" class="mb-8">
        {{ $isHealthy ? 'Livro-caixa somando zero' : 'O banco precisa de atenção' }}, {{ $routine }}, {{ $auditEvents }} {{ $auditEvents === 1 ? 'evento' : 'eventos' }} na trilha. <a wire:navigate href="{{ route('operator.health') }}" class="font-bold underline underline-offset-3">Ver a saúde</a>
    </x-bank.notice>

    <section aria-labelledby="queues-title">
        <h2 id="queues-title" class="mb-3 text-lg font-bold">Esperando decisão</h2>
        <ul class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            @foreach($queues as $queue)
                <li class="sheet flex flex-col gap-1 px-4 py-4">
                    <p class="text-sm font-semibold text-ink-soft">{{ $queue['label'] }}</p>
                    <p class="figure text-2xl font-semibold">{{ $queue['value'] }}</p>
                    <p class="text-sm text-ink-soft">{{ $queue['detail'] }}</p>
                    @if($queue['url'])<a wire:navigate href="{{ $queue['url'] }}" class="inline-flex min-h-11 items-center self-start font-semibold text-action underline underline-offset-4">Abrir a fila<span class="sr-only"> de {{ mb_strtolower($queue['label']) }}</span></a>@endif
                </li>
            @endforeach
        </ul>
    </section>

    <section class="mt-10" aria-labelledby="counters-title">
        <h2 id="counters-title" class="mb-3 text-lg font-bold">Bloqueios de conta</h2>
        <dl class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            @foreach($counters as $counter)
                <div class="sheet flex flex-col gap-1 px-4 py-4">
                    <dt class="text-sm font-semibold text-ink-soft">{{ $counter['label'] }}</dt>
                    <dd class="figure text-2xl font-semibold [overflow-wrap:anywhere]">{{ $counter['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    </section>

    <section class="mt-10" aria-labelledby="oldest-title">
        <h2 id="oldest-title" class="mb-3 text-lg font-bold">Bloqueios mais antigos</h2>
        <div class="sheet overflow-hidden">
            @if($oldest === [])
                <x-bank.empty title="Nenhuma conta bloqueada">Quando um operador bloquear uma conta, ela aparece aqui até ser liberada.</x-bank.empty>
            @else
                <ul class="divide-y divide-rule">
                    @foreach($oldest as $block)
                        <li>
                            <a wire:navigate href="{{ $block['url'] }}" class="grid gap-x-6 gap-y-1 px-4 py-4 hover:bg-action/5 md:grid-cols-[minmax(0,1fr)_14rem_auto] md:items-baseline">
                                <span class="min-w-0"><span class="font-semibold [overflow-wrap:anywhere]">{{ $block['holder'] }}</span> <span class="figure ml-2 whitespace-nowrap text-sm text-ink-soft">{{ $block['number'] }}</span></span>
                                <span class="text-sm">{{ $block['type'] }}<span class="block text-ink-soft">{{ $block['reason'] }}</span></span>
                                <span class="figure text-sm text-ink-soft">desde {{ $block['since'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
</div>
