<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    @vite('resources/css/app.css')
</head>
<body class="grid min-h-dvh place-items-center px-4 py-10">
<main class="w-full max-w-lg">
    <x-app-logo />
    <p class="figure mt-10 text-sm text-ink-soft">Erro @yield('code')</p>
    <h1 class="display mt-2 border-b-4 border-double border-ink pb-6 text-4xl">@yield('message')</h1>
    <p class="mt-6 text-ink-soft">Volte ao início e siga de lá. O extrato mostra tudo o que já foi lançado.</p>
    <a href="{{ url('/') }}" class="button button-primary mt-6">Voltar ao início</a>
</main>
</body>
</html>
