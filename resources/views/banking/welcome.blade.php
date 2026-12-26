@inject('navigation', 'App\View\Navigation')

<x-guest-layout>
    <section class="grid items-center gap-8 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-12">
        <div>
            <h1 class="display text-5xl sm:text-6xl">Banco de estudo com livro-caixa</h1>
            <p class="mt-5 max-w-md text-lg text-ink-soft">Conta, transferência, saque e extrato funcionando com dinheiro de mentira. Cada lançamento tem débito, crédito e o saldo que ficou.</p>
            <div class="mt-7 flex flex-wrap gap-2">
                @auth
                    <a href="{{ route('account.index') }}" class="button button-primary">Minha conta</a>
                @else
                    <a href="{{ route('register') }}" class="button button-primary">Criar conta</a>
                    <a href="{{ route('login') }}" class="button button-secondary">Entrar</a>
                @endauth
            </div>
        </div>
        <picture>
            <source media="(width >= 48rem)" srcset="/images/extrato-largo.png" width="1408" height="1090">
            <img src="/images/extrato-celular.png" width="686" height="1112" alt="Tela do extrato: saldo inicial, entradas, saídas e saldo final do período, e abaixo cada lançamento com o saldo depois dele." class="h-auto w-full rounded-sheet border border-ink">
        </picture>
    </section>

    <section class="mt-20 grid gap-x-12 gap-y-8 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]" aria-labelledby="entry-title">
        <div>
            <h2 id="entry-title" class="display text-3xl">O que sai de uma conta entra em outra</h2>
            <p class="mt-3 max-w-md text-ink-soft">Uma transferência grava duas linhas de uma vez. Se a soma delas não der zero, o banco recusa o lançamento inteiro.</p>
        </div>
        <dl class="sheet divide-y divide-rule">
            <div class="flex items-baseline justify-between gap-4 px-4 py-3"><dt>Conta de Ana Prado</dt><dd class="figure whitespace-nowrap font-semibold text-debit">− 120,50</dd></div>
            <div class="flex items-baseline justify-between gap-4 px-4 py-3"><dt>Conta de João Silva</dt><dd class="figure whitespace-nowrap font-semibold">+ 120,50</dd></div>
            <div class="closing-rule flex items-baseline justify-between gap-4 px-4 py-3 font-bold"><dt>Soma</dt><dd class="figure">0,00</dd></div>
        </dl>
    </section>

    <section class="mt-20" aria-labelledby="features-title">
        <h2 id="features-title" class="display text-3xl">O que já dá para usar</h2>
        <dl class="mt-5 border-t-2 border-ink">
            @foreach($navigation->bank() as $feature)
                <div class="grid gap-x-12 gap-y-0.5 border-b border-rule py-3 sm:grid-cols-[10rem_1fr]"><dt class="font-bold">{{ $feature['label'] }}</dt><dd class="text-ink-soft">{{ $feature['description'] }}</dd></div>
            @endforeach
        </dl>
    </section>
</x-guest-layout>
