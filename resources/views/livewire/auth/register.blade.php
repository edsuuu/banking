<div class="mx-auto max-w-2xl">
    <h1 tabindex="-1" class="display text-4xl">{{ $isSocial ? 'Terminar o cadastro' : 'Criar conta' }}</h1>
    <p class="mt-2 text-ink-soft">{{ $isSocial ? 'Faltam o documento e o telefone.' : 'Depois do cadastro você informa o endereço e recebe agência e número. Use dados inventados.' }}</p>

    <form wire:submit="register" class="mt-8 space-y-5">
        <div class="grid items-start gap-5 sm:grid-cols-2">
            <x-bank.field name="name" label="Nome completo" autocomplete="name" placeholder="Ex: João Silva" />
            <x-bank.field name="email" label="E-mail" type="email" autocomplete="email" placeholder="nome@example.com" :readonly="$isSocial" />
            <x-bank.field name="document" label="CPF ou CNPJ" inputmode="numeric" placeholder="000.000.000-00" x-mask:dynamic="$input.length > 14 ? '99.999.999/9999-99' : '999.999.999-99'" class="field-figure" />
            <x-bank.field name="phone" label="Celular" inputmode="tel" autocomplete="tel-national" placeholder="(00) 00000-0000" x-mask="(99) 99999-9999" class="field-figure" />
            @if(!$isSocial)
                <x-bank.field name="password" label="Senha de Acesso" type="password" autocomplete="new-password" placeholder="Mínimo 8 caracteres" />
                <x-bank.field name="password_confirmation" label="Repita a senha" type="password" autocomplete="new-password" placeholder="Confirme sua senha" />
            @endif
        </div>
        <div>
            <label class="flex min-h-11 cursor-pointer items-start gap-3">
                <input id="terms" wire:model="terms" type="checkbox" class="mt-0.5 size-5 shrink-0 accent-action" @error('terms') aria-invalid="true" aria-describedby="terms-note" @enderror>
                <span>Entendo que este é um sistema de estudo, sem dinheiro de verdade.</span>
            </label>
            @error('terms') <p id="terms-note" class="mt-1.5 text-sm font-semibold text-debit">{{ $message }}</p> @enderror
        </div>
        <x-bank.button type="submit" class="max-sm:w-full" target="register" loading="Criando...">{{ $isSocial ? 'Finalizar Cadastro' : 'Criar Minha Conta' }}</x-bank.button>
    </form>

    @if(!$isSocial)
        <x-bank.google-button>Registrar com Google</x-bank.google-button>
        <p class="mt-8 text-ink-soft">Já tem cadastro? <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center font-semibold text-action underline underline-offset-4">Entrar</a></p>
    @endif
</div>
