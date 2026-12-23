<?php

declare(strict_types=1);

$product = ['source' => 'Valor de exemplo do produto, definido pelo projeto', 'checked_at' => '2026-12-23'];
$iof = [
    'url' => 'https://www.planalto.gov.br/ccivil_03/_ato2007-2010/2007/decreto/d6306compilado.htm',
    'checked_at' => '2026-12-23',
];

return [
    'monthly_rate_ppm' => 29000,
    'limit_cents' => 2000000,
    'minimum_cents' => 50000,
    'minimum_installments' => 2,
    'maximum_installments' => 24,

    'iof' => [
        'daily_ppm' => 82,
        'additional_ppm' => 3800,
        'maximum_days' => 365,
        'refinancing' => 'Não cobrado nesta versão, só avisado',
    ],

    'late_fee_ppm' => 20000,
    'late_interest_monthly_ppm' => 10000,

    /*
     * Feriados nacionais de data fixa, em mês e dia. Os que dependem da Páscoa saem do BankCalendar.
     */
    'holidays' => ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '11-20', '12-25'],

    'parameters' => [
        'title' => 'Empréstimo',
        'items' => [
            'monthly_rate_ppm' => ['label' => 'Juros do empréstimo', 'unit' => 'ppm', 'suffix' => 'ao mês', ...$product],
            'limit_cents' => ['label' => 'Limite pré-aprovado por pessoa', 'unit' => 'cents', ...$product],
            'minimum_cents' => ['label' => 'Menor valor de um empréstimo', 'unit' => 'cents', ...$product],
            'minimum_installments' => ['label' => 'Menor número de parcelas', 'unit' => 'parcelas', ...$product],
            'maximum_installments' => ['label' => 'Maior número de parcelas', 'unit' => 'parcelas', ...$product],
            'iof.daily_ppm' => [
                'label' => 'IOF diário para pessoa física, sobre a amortização de cada parcela',
                'unit' => 'ppm',
                'suffix' => 'ao dia',
                'source' => 'Decreto 6.306/2007, art. 7º, I, b, 2, na redação do Decreto 8.392/2015',
                ...$iof,
            ],
            'iof.maximum_days' => [
                'label' => 'Máximo de dias do IOF diário, por parcela',
                'unit' => 'dias',
                'source' => 'Decreto 6.306/2007, art. 7º, § 1º',
                ...$iof,
            ],
            'iof.additional_ppm' => [
                'label' => 'IOF adicional, uma vez sobre o valor emprestado',
                'unit' => 'ppm',
                'source' => 'Decreto 6.306/2007, art. 7º, § 15, na redação do Decreto 12.499/2025',
                ...$iof,
            ],
            'iof.refinancing' => [
                'label' => 'IOF complementar de parcela atrasada ou renegociada',
                'unit' => '',
                'source' => 'Decreto 6.306/2007, art. 7º, com a cobrança deixada fora pelo projeto',
                ...$iof,
            ],
            'late_fee_ppm' => [
                'label' => 'Multa por atraso, uma vez por parcela',
                'unit' => 'ppm',
                'source' => 'Código de Defesa do Consumidor, art. 52, § 1º, que fixa o teto',
                'url' => 'https://www.planalto.gov.br/ccivil_03/leis/l8078compilado.htm',
                'checked_at' => '2026-12-23',
            ],
            'late_interest_monthly_ppm' => [
                'label' => 'Juros de mora, contados por dia',
                'unit' => 'ppm',
                'suffix' => 'ao mês',
                'source' => 'Taxa combinada no contrato, até 1% ao mês (STJ, Súmula 379; Resolução CMN 4.882/2020, art. 2º, III)',
                'checked_at' => '2026-12-23',
            ],
        ],
    ],
];
