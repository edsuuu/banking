@props(['title', 'amount', 'identifier', 'code'])

<div class="receipt-shadow">
    <article {{ $attributes->class('receipt') }}>
        <header>
            <x-app-logo />
            <p class="mt-6 text-sm text-ink-soft">Comprovante</p>
            <h2 class="display text-3xl">{{ $title }}</h2>
        </header>
        <div class="figure-fit mt-6" style="--figure-size: 2.75rem">
            <p class="figure font-semibold" style="--characters: {{ mb_strlen($amount) }}">{{ $amount }}</p>
        </div>
        <div class="mt-6">{{ $slot }}</div>
        <footer class="receipt-cut mt-8 space-y-3 pt-6 text-sm">
            <div>
                <p class="text-ink-soft">Identificador</p>
                <p class="figure font-semibold">{{ $identifier }}</p>
            </div>
            <div>
                <p class="text-ink-soft">Código de autenticação</p>
                <p class="figure font-semibold">@foreach(explode('.', $code) as $group){{ $group }}{{ $loop->last ? '' : '.' }}<wbr>@endforeach</p>
            </div>
            <p class="text-ink-soft">Banco de estudo. Este comprovante não prova pagamento nenhum fora daqui.</p>
        </footer>
    </article>
</div>
