@props(['amount', 'to', 'answerBy', 'spendsPixLimit' => false])

<div>
    <h2 data-step-title tabindex="-1" class="display text-3xl text-warn outline-none">Em conferência</h2>
    <p class="mt-3 text-lg"><b class="figure">{{ $amount }}</b> para <b class="[overflow-wrap:anywhere]">{{ $to }}</b></p>
    <x-bank.notice tone="warn" class="mt-5">Seguramos esta operação para conferência. Você tem resposta até <b class="figure whitespace-nowrap">{{ $answerBy }}</b>. O valor está separado na sua conta e não some.</x-bank.notice>
    <dl class="mt-5 border-t border-rule text-sm">
        <div class="border-b border-rule py-3"><dt class="font-semibold">Se for aprovada</dt><dd class="text-ink-soft">O dinheiro sai para o mesmo destino, sem você pedir de novo, e aparece no extrato.</dd></div>
        <div class="border-b border-rule py-3"><dt class="font-semibold">Se não for, ou se o prazo passar</dt><dd class="text-ink-soft">O valor volta para o seu saldo.@if($spendsPixLimit) O limite de Pix usado hoje não volta.@endif</dd></div>
    </dl>
    <div class="mt-6 flex flex-wrap gap-2">
        <a wire:navigate href="{{ route('account.index') }}" class="button button-primary">Ver na conta</a>
        {{ $slot }}
    </div>
</div>
