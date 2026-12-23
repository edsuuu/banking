<section class="sheet mt-4 px-4 py-4" aria-labelledby="terms-title">
    <h2 id="terms-title" class="font-bold">{{ $title }}</h2>
    <dl class="mt-2 divide-y divide-rule text-sm">
        @if($quote['count'] === 0)
            <div class="py-3"><dt class="font-semibold">A dívida</dt><dd class="mt-0.5 text-ink-soft">Você confirma a dívida ({{ $covered }} do contrato {{ $loanIdentifier }}), e este pagamento a encerra. Não há parcela a vencer nem como o acordo quebrar.</dd></div>
        @else
            <div class="py-3"><dt class="font-semibold">A dívida</dt><dd class="mt-0.5 text-ink-soft">Você confirma a dívida. Este acordo não substitui o contrato original: ele fica suspenso e volta a valer se o acordo for quebrado.</dd></div>
            <div class="py-3"><dt class="font-semibold">Pagamento</dt><dd class="mt-0.5 text-ink-soft">No vencimento, a parcela sai do seu saldo. Sem saldo, o sistema tenta de novo a cada dia, até o fim da tolerância.</dd></div>
            <div class="py-3"><dt class="font-semibold">Tolerância</dt><dd class="mt-0.5 text-ink-soft">{{ $agreement->tolerance_days }} dias depois do vencimento, e até o próximo dia útil se o último cair em dia sem banco. Se a 1ª parcela, de <span class="figure">{{ $quote['firstDate'] }}</span>, não for paga, o acordo quebra em <span class="figure">{{ $breaksOn }}</span>.</dd></div>
            <div class="py-3"><dt class="font-semibold">Se o acordo quebrar</dt><dd class="mt-0.5 text-ink-soft">O desconto de <span class="figure whitespace-nowrap">{{ $quote['discount'] }}</span> volta para a dívida. A mora de {{ $lateInterest }} ao mês também volta, contada como se o acordo não tivesse existido.</dd></div>
            <div class="py-3"><dt class="font-semibold">O que você já tiver pago</dt><dd class="mt-0.5 text-ink-soft">Tudo abate a dívida original na data de cada pagamento, juros do acordo inclusive: da parcela mais antiga para a mais nova e, em cada uma, primeiro multa e mora, depois juros, depois amortização.</dd></div>
            <div class="py-3"><dt class="font-semibold">Quitar antes</dt><dd class="mt-0.5 text-ink-soft">Pela lei você pode quitar antes com desconto dos juros. Este sistema de estudo ainda não faz essa conta.</dd></div>
        @endif
        <div class="py-3"><dt class="font-semibold">IOF</dt><dd class="mt-0.5 text-ink-soft">Um banco de verdade cobraria IOF complementar sobre o principal renegociado. Este sistema não cobra, só avisa.</dd></div>
        <div class="py-3"><dt class="font-semibold">Credor</dt><dd class="mt-0.5 text-ink-soft">FinPay, banco fictício deste sistema de estudo. Tolerância, desconto e juros são valores de exemplo.</dd></div>
    </dl>
</section>
