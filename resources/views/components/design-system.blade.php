<x-guest-layout title="Design system">
    <x-bank.header title="Design system">Folha de livro-caixa: os tokens, os componentes e o movimento que as telas usam.</x-bank.header>

    <section class="mb-14" aria-labelledby="colors">
        <h2 id="colors" class="mb-3 text-lg font-bold">Cores</h2>
        <ul class="grid grid-cols-2 gap-x-6 sm:grid-cols-3 lg:grid-cols-4">
            @foreach($colors as $token => $use)
                <li class="flex items-center gap-3 border-t border-rule py-3">
                    <span class="size-11 shrink-0 rounded-field border border-rule-strong" style="background: var(--color-{{ $token }}, transparent)"></span>
                    <span class="min-w-0"><span class="block text-sm font-semibold">{{ $use }}</span><code class="figure text-xs text-ink-soft">{{ $token }}</code></span>
                </li>
            @endforeach
        </ul>
    </section>

    <section class="mb-14" aria-labelledby="type">
        <h2 id="type" class="mb-3 text-lg font-bold">Letras</h2>
        <dl class="divide-y divide-rule border-y border-rule">
            <div class="grid gap-x-8 py-4 md:grid-cols-[14rem_1fr]"><dt class="text-sm text-ink-soft">Fraunces, títulos</dt><dd class="display text-5xl">Extrato de dezembro</dd></div>
            <div class="grid gap-x-8 py-4 md:grid-cols-[14rem_1fr]"><dt class="text-sm text-ink-soft">Plus Jakarta Sans, interface</dt><dd>Confira o nome de quem recebe antes de enviar.</dd></div>
            <div class="grid gap-x-8 py-4 md:grid-cols-[14rem_1fr]"><dt class="text-sm text-ink-soft">IBM Plex Mono, dinheiro, data e número de conta</dt><dd class="figure">R$ 1.234,56 · 23/12/2026 · 000012-3</dd></div>
        </dl>
    </section>

    <section class="mb-14" aria-labelledby="controls">
        <h2 id="controls" class="mb-3 text-lg font-bold">Botões e escolhas</h2>
        <div class="flex flex-wrap gap-2">
            <x-bank.button>Transferir</x-bank.button>
            <x-bank.button variant="secondary">Baixar CSV</x-bank.button>
            <x-bank.button variant="danger">Cancelar saque</x-bank.button>
            <x-bank.button variant="sim">Avançar um dia</x-bank.button>
            <x-bank.button disabled>Enviando...</x-bank.button>
        </div>
        <fieldset class="mt-5">
            <legend class="mb-1.5 text-sm font-semibold">Período</legend>
            <div class="choices">
                <label class="choice"><input type="radio" name="sample" checked>Hoje</label>
                <label class="choice"><input type="radio" name="sample">7 dias</label>
                <label class="choice"><input type="radio" name="sample">30 dias</label>
            </div>
        </fieldset>
    </section>

    <section class="mb-14" aria-labelledby="fields">
        <h2 id="fields" class="mb-3 text-lg font-bold">Campos</h2>
        <div class="grid items-start gap-5 sm:grid-cols-3">
            <x-bank.field name="sample-text" label="Conta com dígito" :livewire="false" placeholder="000012-3" />
            <x-bank.field name="sample-money" label="Valor em reais" :livewire="false" money hint="O valor sai na hora." />
            <div>
                <label for="sample-error" class="mb-1.5 block text-sm font-semibold">Com erro</label>
                <input id="sample-error" class="field-input" value="999999-9" aria-invalid="true" aria-describedby="sample-error-note">
                <p id="sample-error-note" class="mt-1.5 text-sm font-semibold text-debit">Não achamos essa conta. Confira a agência e o número.</p>
            </div>
        </div>
    </section>

    <section class="mb-14" aria-labelledby="states">
        <h2 id="states" class="mb-3 text-lg font-bold">Avisos e estados</h2>
        <div class="grid gap-3 md:grid-cols-2">
            <x-bank.notice tone="ok">Conta aberta. Agência e número já valem para receber.</x-bank.notice>
            <x-bank.notice tone="error">Saldo insuficiente. Disponível: R$ 300,00.</x-bank.notice>
            <x-bank.notice tone="warn">Não conseguimos buscar esse CEP agora. Digite o endereço.</x-bank.notice>
            <x-bank.notice>A soma é do período inteiro.</x-bank.notice>
        </div>
        <p class="mt-4 flex flex-wrap gap-2"><x-bank.badge tone="ok">Concluído</x-bank.badge><x-bank.badge tone="warn">Pendente</x-bank.badge><x-bank.badge tone="error">Falhou</x-bank.badge><x-bank.badge>Cancelado</x-bank.badge></p>
        <div class="sheet mt-4 overflow-hidden"><x-bank.empty title="Nenhum lançamento ainda">Quando entrar ou sair dinheiro, a linha aparece aqui.</x-bank.empty></div>
        <x-bank.steps class="mt-6" :steps="['Dados', 'Conferência', 'Comprovante']" :current="2" />
    </section>

    <section class="mb-14" aria-labelledby="ledger">
        <h2 id="ledger" class="mb-3 text-lg font-bold">Folha de lançamentos</h2>
        <div class="sheet overflow-hidden"><x-bank.entries :entries="$entries" /></div>
    </section>

    <section class="mb-14 grid items-start gap-10 lg:grid-cols-2" aria-labelledby="receipt">
        <div>
            <h2 id="receipt" class="mb-3 text-lg font-bold">Comprovante</h2>
            <x-bank.receipt title="Transferência" amount="R$ 120,50" identifier="LC-0000000003" code="7A1F.09C2.44BE.D310.5E8B.AA07.61F3.2C9D">
                <dl>
                    <x-bank.party label="De" name="Ana Prado" detail="Agência 0001, conta 000002-7" />
                    <x-bank.party label="Para" name="João Silva" detail="Agência 0001, conta 000001-9" />
                </dl>
            </x-bank.receipt>
        </div>
        <div x-data="{ total: 137950, text: 'R$ 1.379,50', day: 23 }">
            <h2 class="mb-3 text-lg font-bold">Movimento</h2>
            <p class="text-ink-soft">O saldo conta até o valor novo e a folhinha vira quando o dia avança. Com movimento reduzido, os dois trocam na hora.</p>
            <p class="figure mt-6 text-3xl font-semibold" x-data="ledgerBalance" data-cents="137950" x-bind:data-cents="total" x-effect="$el.textContent = text">R$ 1.379,50</p>
            <p class="figure mt-6 grid size-16 place-items-center rounded-field border border-ink bg-white text-2xl font-semibold" x-data="calendarLeaf" x-bind:data-date="day" x-text="day">23</p>
            <x-bank.button variant="sim" class="mt-6" x-on:click="[total, text] = total === 137950 ? [162950, 'R$ 1.629,50'] : [137950, 'R$ 1.379,50']; day = day === 23 ? 24 : 23">Repetir</x-bank.button>
        </div>
    </section>
</x-guest-layout>
