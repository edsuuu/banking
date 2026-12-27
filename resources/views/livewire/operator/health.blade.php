<div class="max-w-6xl">
    <x-bank.header title="Saúde">Como o banco está agora. Hoje, no banco, é <span class="figure whitespace-nowrap">{{ $today }}</span></x-bank.header>

    <div class="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
        <section aria-labelledby="audit-title" class="sheet px-4 py-4" data-testid="health-audit">
            <h2 id="audit-title" class="text-sm font-semibold text-ink-soft">Conferência do livro-caixa e da trilha</h2>
            @if(is_null($audit))
                <p class="mt-1 text-2xl font-semibold">Nunca conferido</p>
            @elseif($audit['total'] === 0)
                <p class="mt-1 text-2xl font-semibold text-ok">Tudo fecha</p>
                <p class="text-sm text-ink-soft">Conferido em <span class="figure">{{ $audit['at'] }}</span></p>
            @else
                <p class="mt-1 text-2xl font-semibold text-debit">Não fecha: <span class="figure">{{ $audit['total'] }}</span> {{ $audit['total'] === 1 ? 'violação' : 'violações' }}</p>
                <p class="text-sm text-ink-soft">Conferido em <span class="figure">{{ $audit['at'] }}</span></p>
                <ul class="mt-2 list-disc pl-5 text-sm">
                    @foreach(array_slice($audit['violations'], 0, 5) as $violation)
                        <li class="[overflow-wrap:anywhere]">{{ $violation }}</li>
                    @endforeach
                </ul>
            @endif
            @error('audit') <x-bank.notice tone="error" class="mt-3">{{ $message }}</x-bank.notice> @enderror
            <x-bank.button variant="secondary" wire:click="check" class="mt-4 w-full" target="check" loading="Conferindo...">Conferir agora</x-bank.button>
        </section>

        <section aria-labelledby="routine-title" class="sheet px-4 py-4" data-testid="health-routine">
            <h2 id="routine-title" class="text-sm font-semibold text-ink-soft">Rotina do dia</h2>
            <p @class(['mt-1 text-2xl font-semibold', 'text-ok' => ! $routine['isLate'], 'text-debit' => $routine['isLate']])>{{ $routine['text'] }}</p>
            <p class="text-sm text-ink-soft">Último dia fechado: <span class="figure">{{ $routine['lastDay'] }}</span></p>
        </section>

        <section aria-labelledby="jobs-title" class="sheet px-4 py-4" data-testid="health-jobs">
            <h2 id="jobs-title" class="text-sm font-semibold text-ink-soft">Tarefas em segundo plano</h2>
            <dl class="mt-1 space-y-2">
                <div class="flex items-baseline justify-between gap-4"><dt class="text-sm">Na fila<span class="block text-ink-soft">{{ $jobs['age'] }}</span></dt><dd class="figure text-2xl font-semibold">{{ $jobs['waiting'] }}</dd></div>
                <div class="flex items-baseline justify-between gap-4"><dt class="text-sm">Que falharam</dt><dd @class(['figure text-2xl font-semibold', 'text-debit' => $jobs['failed'] > 0])>{{ $jobs['failed'] }}</dd></div>
            </dl>
        </section>

        <section aria-labelledby="queues-title" class="sheet px-4 py-4" data-testid="health-queues">
            <h2 id="queues-title" class="text-sm font-semibold text-ink-soft">Esperando decisão</h2>
            <dl class="mt-1 space-y-2">
                @foreach($queues as $queue)
                    <div class="flex items-baseline justify-between gap-4"><dt class="text-sm">{{ $queue['label'] }}<span class="block text-ink-soft">{{ $queue['age'] }}</span></dt><dd class="figure text-2xl font-semibold">{{ $queue['total'] }}</dd></div>
                @endforeach
            </dl>
        </section>

        <section aria-labelledby="held-title" class="sheet px-4 py-4" data-testid="health-held">
            <h2 id="held-title" class="text-sm font-semibold text-ink-soft">Valor retido das pessoas</h2>
            <p class="figure mt-1 text-2xl font-semibold [overflow-wrap:anywhere]">{{ $heldTotal }}</p>
            <dl class="mt-2 space-y-1 text-sm">
                @foreach($held as $label => $value)
                    <div class="flex items-baseline justify-between gap-4"><dt class="text-ink-soft">{{ $label }}</dt><dd class="figure font-semibold whitespace-nowrap">{{ $value }}</dd></div>
                @endforeach
            </dl>
        </section>

        <section aria-labelledby="errors-title" class="sheet px-4 py-4" data-testid="health-errors">
            <h2 id="errors-title" class="text-sm font-semibold text-ink-soft">Erros registrados hoje</h2>
            <p @class(['figure mt-1 text-2xl font-semibold', 'text-debit' => $errorsTotal > 0])>{{ $errorsTotal }}</p>
            <dl class="mt-2 space-y-1 text-sm">
                @foreach($channels as $label => $total)
                    <div class="flex items-baseline justify-between gap-4"><dt class="text-ink-soft">{{ $label }}</dt><dd class="figure font-semibold">{{ $total }}</dd></div>
                @endforeach
            </dl>
        </section>
    </div>

    <div class="mt-8 grid items-start gap-8 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section aria-labelledby="movements-title" data-testid="health-movements">
            <h2 id="movements-title" class="mb-3 text-lg font-bold">Lançamentos</h2>
            <div class="sheet overflow-hidden">
                @if($movements === [])
                    <x-bank.empty title="Nenhum lançamento nos últimos 7 dias">Quando entrar ou sair dinheiro de uma conta, o tipo aparece aqui.</x-bank.empty>
                @else
                    <table class="w-full text-sm">
                        <caption class="sr-only">Lançamentos por tipo, hoje e nos últimos 7 dias</caption>
                        <thead>
                            <tr class="border-b-3 border-double border-ink text-left text-xs text-ink-soft"><th scope="col" class="px-4 py-2">Tipo</th><th scope="col" class="px-3 py-2 text-right">Hoje</th><th scope="col" class="px-4 py-2 text-right whitespace-nowrap">7 dias</th></tr>
                        </thead>
                        <tbody class="divide-y divide-rule">
                            @foreach($movements as $movement)
                                <tr><th scope="row" class="px-4 py-2 text-left font-normal">{{ $movement['label'] }}</th><td class="figure px-3 py-2 text-right">{{ $movement['today'] }}</td><td class="figure px-4 py-2 text-right">{{ $movement['week'] }}</td></tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="border-t border-ink font-semibold"><th scope="row" class="px-4 py-2 text-left">Total</th><td class="figure px-3 py-2 text-right">{{ $movementsToday['total'] }}</td><td class="figure px-4 py-2 text-right">{{ $movementsWeek['total'] }}</td></tr>
                        </tfoot>
                    </table>
                    <p class="border-t border-rule px-4 py-3 text-sm text-ink-soft">Valor movido: <span class="figure whitespace-nowrap">{{ $movementsToday['moved'] }}</span> hoje e <span class="figure whitespace-nowrap">{{ $movementsWeek['moved'] }}</span> em 7 dias.</p>
                @endif
            </div>
        </section>

        <section aria-labelledby="refusals-title" data-testid="health-refusals">
            <h2 id="refusals-title" class="mb-3 text-lg font-bold">Recusas</h2>
            <dl class="sheet divide-y divide-rule">
                @foreach($refusals as $refusal)
                    <div class="px-4 py-3"><dt class="text-sm font-semibold text-ink-soft">{{ $refusal['label'] }}</dt><dd><span class="figure text-2xl font-semibold">{{ $refusal['today'] }}</span> <span class="text-sm text-ink-soft">hoje, <span class="figure">{{ $refusal['week'] }}</span> em 7 dias</span></dd></div>
                @endforeach
            </dl>
        </section>
    </div>
</div>
