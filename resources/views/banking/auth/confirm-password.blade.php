<x-app-layout title="Confirmar identidade">
    <div class="max-w-md">
        <h1 tabindex="-1" class="display text-4xl">Confirmar identidade</h1>
        @if(auth()->user()->two_factor_confirmed_at)
            <p class="mt-2 text-ink-soft">Antes de continuar, digite o código do seu aplicativo autenticador.</p>
            <form method="POST" action="{{ route('password.confirm.2fa') }}" class="mt-8 space-y-5">
                @csrf
                <x-bank.field name="code" label="Código de 6 números" :livewire="false" required autofocus inputmode="numeric" autocomplete="one-time-code" placeholder="000000" maxlength="6" class="field-figure" x-data x-on:input="$el.value = $el.value.replace(/\D/g, ''); $el.value.length === 6 && $el.form.submit()" />
                <x-bank.button type="submit" class="w-full">Confirmar Acesso</x-bank.button>
            </form>
        @else
            <p class="mt-2 text-ink-soft">Antes de continuar, digite sua senha de novo.</p>
            <form method="POST" action="{{ route('password.confirm') }}" class="mt-8 space-y-5">
                @csrf
                <x-bank.field name="password" label="Senha" :livewire="false" type="password" required autofocus autocomplete="current-password" />
                <x-bank.button type="submit" class="w-full">Confirmar Acesso</x-bank.button>
            </form>
            <x-bank.google-button>Confirmar com Google</x-bank.google-button>
        @endif
    </div>
</x-app-layout>
