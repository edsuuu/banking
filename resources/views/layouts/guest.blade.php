<!DOCTYPE html>
<html lang="pt-BR">
<head><x-head :title="$title" /></head>
<body class="flex min-h-dvh flex-col">
<a href="#conteudo" class="skip-link">Pular para o conteúdo</a>
<header class="border-b border-rule">
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 md:px-8">
        <a href="{{ route('welcome') }}" aria-label="FinPay, página inicial"><x-app-logo /></a>
        <nav aria-label="Acesso" class="flex gap-2">
            @if($isLoggedIn)
                <a href="{{ route('account.index') }}" class="button button-primary">Minha conta</a>
            @else
                <a href="{{ route('login') }}" class="button button-secondary">Entrar</a>
                <a href="{{ route('register') }}" class="button button-primary max-sm:hidden">Criar conta</a>
            @endif
        </nav>
    </div>
</header>
<main id="conteudo" tabindex="-1" class="mx-auto w-full max-w-6xl grow px-4 py-10 outline-none md:px-8">{{ $slot }}</main>
<footer class="border-t border-rule">
    <div class="mx-auto max-w-6xl px-4 py-5 md:px-8"><x-bank.study-notice /></div>
</footer>
<x-request-alert />
@livewireScripts
</body>
</html>
