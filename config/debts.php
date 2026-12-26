<?php

declare(strict_types=1);

$product = ['source' => 'Valor de exemplo do produto, definido pelo projeto', 'checked_at' => '2026-12-23'];

return [
    'cash_discount_ppm' => 800000,
    'installment_discount_ppm' => 500000,
    'minimum_down_payment_ppm' => 100000,

    /*
     * Com 1% ao mês e até 12 parcelas, os juros do acordo cabem no principal da última: quem quebra o acordo nunca
     * pagou mais do que devia. Mudar um dos dois pede refazer a conta de PaymentImputationTest.
     */
    'monthly_rate_ppm' => 10000,
    'minimum_installments' => 2,
    'maximum_installments' => 12,

    'tolerance_days' => 5,
    'offer_valid_days' => 2,

    'parameters' => [
        'title' => 'Renegociação de dívida',
        'items' => [
            'cash_discount_ppm' => ['label' => 'Desconto nos encargos, à vista', 'unit' => 'ppm', ...$product],
            'installment_discount_ppm' => ['label' => 'Desconto nos encargos, parcelado', 'unit' => 'ppm', ...$product],
            'minimum_down_payment_ppm' => ['label' => 'Menor entrada do acordo parcelado, sobre o total', 'unit' => 'ppm', ...$product],
            'monthly_rate_ppm' => ['label' => 'Juros do acordo parcelado', 'unit' => 'ppm', 'suffix' => 'ao mês', ...$product],
            'minimum_installments' => ['label' => 'Menor número de parcelas do acordo', 'unit' => 'parcelas', ...$product],
            'maximum_installments' => ['label' => 'Maior número de parcelas do acordo', 'unit' => 'parcelas', ...$product],
            'tolerance_days' => ['label' => 'Tolerância de uma parcela vencida, antes de o acordo quebrar', 'unit' => 'dias', ...$product],
            'offer_valid_days' => [
                'label' => 'Validade da proposta de acordo',
                'unit' => 'dias',
                'source' => 'Código de Defesa do Consumidor, art. 54-B, III, que fixa o mínimo de 2 dias',
                'url' => 'https://www.planalto.gov.br/ccivil_03/leis/l8078compilado.htm',
                'checked_at' => '2026-12-23',
            ],
        ],
    ],
];
