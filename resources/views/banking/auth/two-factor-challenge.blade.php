<x-guest-layout title="Verificação em duas etapas">
    <div class="mx-auto max-w-md" x-data="{ recovery: false }">
        <h1 tabindex="-1" class="display text-4xl">Verificação</h1>
        <p class="mt-2 text-ink-soft" x-show="!recovery">Digite o código do seu aplicativo autenticador.</p>
        <p class="mt-2 text-ink-soft" x-show="recovery" x-cloak>Digite um dos códigos de recuperação que você guardou.</p>
        <form method="POST" action="{{ route('two-factor.login') }}" class="mt-8 space-y-5">
            @csrf
            <div x-show="!recovery">
                <x-bank.field name="code" label="Código de 6 números" :livewire="false" autofocus inputmode="numeric" autocomplete="one-time-code" placeholder="000000" maxlength="6" class="field-figure" x-ref="code" x-on:input="$el.value = $el.value.replace(/\D/g, ''); $el.value.length === 6 && $el.form.submit()" />
            </div>
            <div x-show="recovery" x-cloak>
                <x-bank.field name="recovery_code" label="Código de recuperação" :livewire="false" autocomplete="one-time-code" class="field-figure" x-ref="recovery" />
            </div>
            <x-bank.button type="submit" class="w-full">Verificar Código</x-bank.button>
            <button type="button" class="min-h-11 cursor-pointer font-semibold text-action underline underline-offset-4" x-on:click="recovery = !recovery; $nextTick(() => (recovery ? $refs.recovery : $refs.code).focus())" x-text="recovery ? 'Usar o código do aplicativo' : 'Usar um código de recuperação'">Usar um código de recuperação</button>
        </form>
    </div>
</x-guest-layout>
