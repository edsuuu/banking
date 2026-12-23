<div class="mx-auto max-w-md">
    <h1 tabindex="-1" class="display text-4xl">Entrar</h1>
    <form wire:submit="authenticate" class="mt-8 space-y-5">
        <x-bank.field name="email" label="E-mail" type="email" autocomplete="username" placeholder="nome@example.com" autofocus />
        <x-bank.field name="password" label="Senha" type="password" autocomplete="current-password" />
        <label class="flex min-h-11 cursor-pointer items-center gap-3"><input id="remember" wire:model="remember" type="checkbox" class="size-5 accent-action">Continuar conectado neste navegador</label>
        <x-bank.button type="submit" class="w-full" target="authenticate" loading="Entrando...">Entrar</x-bank.button>
    </form>
    <x-bank.google-button>Continuar com Google</x-bank.google-button>
    <p class="mt-8 text-ink-soft">Ainda não tem cadastro? <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center font-semibold text-action underline underline-offset-4">Criar conta</a></p>
</div>
