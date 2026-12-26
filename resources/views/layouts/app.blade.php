<!DOCTYPE html>
<html lang="pt-BR">
<head><x-head :title="$title" /></head>
<body>
<a href="#conteudo" class="skip-link">Pular para o conteúdo</a>
<div class="book">
    <header class="book-top no-print flex items-center px-4 pt-4 md:px-8 lg:hidden">
        <a wire:navigate href="{{ route('account.index') }}" aria-label="FinPay, ir para a conta"><x-app-logo /></a>
    </header>

    <div id="menu" popover class="book-cover gap-6 px-4 py-6">
        <a wire:navigate href="{{ route('account.index') }}" aria-label="FinPay, ir para a conta" class="hidden px-2 lg:block"><x-app-logo class="text-paper" /></a>
        <nav aria-label="Principal" class="grow">
            @if($bankLinks !== [])
            <ul class="space-y-0.5">
                @foreach($bankLinks as $link)
                    <li><x-nav-link :link="$link" class="book-link" /></li>
                @endforeach
            </ul>
            <details @if($isInShop) open @endif class="mt-4 border-t border-white/20 pt-4">
                <summary class="book-link cursor-pointer justify-between">
                    <span class="flex items-center gap-3"><x-bank.icon name="storefront" class="text-xl" />Loja</span>
                    <x-bank.icon name="expand_more" class="summary-arrow text-xl" />
                </summary>
                <ul class="mt-0.5 space-y-0.5 pl-3">
                    @foreach($shopLinks as $link)
                        <li><x-nav-link :link="$link" class="book-link" /></li>
                    @endforeach
                </ul>
            </details>
            @endif
            @if($operationLinks !== [])
                <p id="operation-title" @class(['px-4 pb-1 text-sm font-semibold', 'mt-4 border-t border-white/20 pt-4' => $bankLinks !== []])>Operação</p>
                <ul aria-labelledby="operation-title" class="space-y-0.5">
                    @foreach($operationLinks as $link)
                        <li><x-nav-link :link="$link" class="book-link" /></li>
                    @endforeach
                </ul>
            @endif
        </nav>
        <div class="border-t border-white/20 pt-4">
            <p class="truncate px-4 text-sm font-semibold" title="{{ $userName }}">{{ $userName }}</p>
            <a wire:navigate href="{{ route('settings.index') }}" @if(request()->routeIs('settings.*')) aria-current="page" @endif class="book-link mt-2"><x-bank.icon name="settings" class="text-xl" />Configurações</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="book-link w-full cursor-pointer"><x-bank.icon name="logout" class="text-xl" />Sair</button>
            </form>
        </div>
    </div>

    <main id="conteudo" tabindex="-1" class="book-page outline-none">
        {{ $slot }}
        <x-bank.study-notice class="mt-12 border-t border-rule pt-4" />
    </main>
</div>

<nav aria-label="Atalhos" class="book-bar lg:hidden">
    @foreach($barLinks as $link)
        <x-nav-link :link="$link" />
    @endforeach
    <button type="button" popovertarget="menu" @if($isInMenu) aria-current="page" @endif>
        <x-bank.icon name="menu" class="text-xl" />
        <span>Mais</span>
    </button>
</nav>

<x-request-alert />
<livewire:global-modal />
@livewireScripts
</body>
</html>
