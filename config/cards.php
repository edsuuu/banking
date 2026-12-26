<?php

declare(strict_types=1);

$product = ['source' => 'Valor de exemplo do produto, definido pelo projeto', 'checked_at' => '2026-12-26'];

return [
    'limit_cents' => 500000,
    'maximum_installments' => 12,
    // Até 28, para existir em todo mês.
    'closing_day' => 10,
    'due_days' => 7,
    'authorization_days' => 7,

    'parameters' => [
        'title' => 'Cartão',
        'items' => [
            'limit_cents' => ['label' => 'Limite de um cartão novo', 'unit' => 'cents', ...$product],
            'maximum_installments' => ['label' => 'Maior número de parcelas de uma compra', 'unit' => 'parcelas', ...$product],
            'closing_day' => ['label' => 'Dia do mês em que a fatura fecha', 'unit' => '', ...$product],
            'due_days' => ['label' => 'Do fechamento ao vencimento da fatura', 'unit' => 'dias', ...$product],
            'authorization_days' => ['label' => 'Prazo para a loja confirmar uma compra autorizada', 'unit' => 'dias', ...$product],
        ],
    ],
];
