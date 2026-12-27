<?php

declare(strict_types=1);

$projectRule = ['source' => 'Definido pelo projeto', 'checked_at' => '2026-12-26'];

return [
    'screening' => (bool) env('BANKING_FRAUD_SCREENING', true),

    // Soma dos pontos: abaixo de hold_at segue, de hold_at até antes de deny_at fica em conferência, daí para cima é recusada.
    'hold_at' => 60,
    'deny_at' => 100,
    'hold_days' => 1,

    'points' => [
        'unusual_amount' => 40,
        'velocity' => 50,
        'velocity_burst' => 100,
        'new_destination' => 20,
        'night' => 20,
        'recent_credential_change' => 50,
        'flagged_destination' => 100,
    ],

    'unusual_amount' => [
        'times' => 3,
        'days' => 30,
        'minimum_cents' => 150000,
        'without_history_cents' => 200000,
    ],

    'velocity' => [
        'minutes' => 10,
        'outflows' => 5,
        'burst_outflows' => 10,
    ],

    'credential_change_hours' => 24,

    'parameters' => [
        'title' => 'Antifraude em transferência, Pix e cartão',
        'items' => [
            'hold_at' => ['label' => 'Soma a partir da qual a operação fica em conferência (no cartão, é recusada)', 'unit' => 'pontos', ...$projectRule],
            'deny_at' => ['label' => 'Soma a partir da qual a operação é recusada', 'unit' => 'pontos', ...$projectRule],
            'hold_days' => ['label' => 'Prazo do banco para responder uma operação em conferência', 'unit' => 'dia contábil', ...$projectRule],
            'points.unusual_amount' => ['label' => 'Valor fora do hábito', 'unit' => 'pontos', ...$projectRule],
            'unusual_amount.times' => ['label' => 'Fora do hábito: passa de tantas vezes a média das saídas', 'unit' => 'vezes', ...$projectRule],
            'unusual_amount.days' => ['label' => 'Fora do hábito: dias que entram na média', 'unit' => 'dias', ...$projectRule],
            'unusual_amount.minimum_cents' => ['label' => 'Fora do hábito: e também passa de', 'unit' => 'cents', ...$projectRule],
            'unusual_amount.without_history_cents' => ['label' => 'Fora do hábito, em conta sem saída no período: passa de', 'unit' => 'cents', ...$projectRule],
            'points.velocity' => ['label' => 'Muitas saídas seguidas', 'unit' => 'pontos', ...$projectRule],
            'velocity.outflows' => ['label' => 'Muitas saídas seguidas: a partir de, contando a atual', 'unit' => 'saídas', ...$projectRule],
            'points.velocity_burst' => ['label' => 'Rajada de saídas', 'unit' => 'pontos', ...$projectRule],
            'velocity.burst_outflows' => ['label' => 'Rajada: a partir de, contando a atual', 'unit' => 'saídas', ...$projectRule],
            'velocity.minutes' => ['label' => 'Tempo em que as saídas seguidas são contadas', 'unit' => 'minutos', ...$projectRule],
            'points.new_destination' => ['label' => 'Primeiro envio para a conta ou chave', 'unit' => 'pontos', ...$projectRule],
            'points.night' => ['label' => 'Feita no período noturno do Pix', 'unit' => 'pontos', ...$projectRule],
            'points.recent_credential_change' => ['label' => 'Senha ou verificação em duas etapas mudou há pouco', 'unit' => 'pontos', ...$projectRule],
            'credential_change_hours' => ['label' => 'Quanto tempo uma mudança de senha ou de duas etapas pesa', 'unit' => 'horas', ...$projectRule],
            'points.flagged_destination' => ['label' => 'Destino que já teve um Pix contestado aceito', 'unit' => 'pontos', ...$projectRule],
        ],
    ],
];
