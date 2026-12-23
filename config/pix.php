<?php

declare(strict_types=1);

$projectRule = ['source' => 'Definido pelo projeto', 'checked_at' => '2026-12-23'];
$limitsRule = [
    'source' => 'IN BCB 512/2024',
    'url' => 'https://www.bcb.gov.br/api/conteudo/app/normativos/exibenormativo?p1=Instru%C3%A7%C3%A3o%20Normativa%20BCB&p2=512',
    'checked_at' => '2026-12-23',
];
$keysRule = [
    'source' => 'Manual do DICT v8.5, seção 1',
    'url' => 'https://www.bcb.gov.br/content/estabilidadefinanceira/pix/Regulamento_Pix/X_ManualOperacionaldoDICT.pdf',
    'checked_at' => '2026-12-23',
];

return [
    'institution' => ['name' => 'Banking (banco de estudo)', 'ispb' => '99999999'],
    'external_institution' => ['name' => 'Banco Vizinho (fictício)', 'ispb' => '99999998'],

    'limits' => [
        'day' => 500000,
        'night' => 100000,
        'business' => 500000,
        'night_starts_at' => 20,
        'night_ends_at' => 6,
        'raise_hours' => 24,
    ],

    'keys' => [
        'person' => 5,
        'company' => 20,
    ],

    'refund_days' => 90,

    'received_at_night_lock' => 'Não aplicado nesta versão',

    'parameters' => [
        'title' => 'Pix',
        'items' => [
            'limits.night' => ['label' => 'Limite noturno inicial, para Pix e transferência entre pessoas', 'unit' => 'cents', ...$limitsRule],
            'limits.night_starts_at' => ['label' => 'Início do período noturno', 'unit' => 'horas', ...$limitsRule],
            'limits.night_ends_at' => ['label' => 'Fim do período noturno', 'unit' => 'horas', ...$limitsRule],
            'limits.day' => ['label' => 'Limite diurno inicial para pessoas (valor de exemplo)', 'unit' => 'cents', ...$projectRule],
            'limits.business' => ['label' => 'Limite inicial por dia para empresas (valor de exemplo)', 'unit' => 'cents', ...$projectRule],
            'limits.raise_hours' => ['label' => 'Espera para um aumento de limite valer (a norma prevê de 24 a 48)', 'unit' => 'horas', ...$limitsRule],
            'keys.person' => ['label' => 'Chaves por conta de CPF', 'unit' => 'chaves', ...$keysRule],
            'keys.company' => ['label' => 'Chaves por conta de CNPJ', 'unit' => 'chaves', ...$keysRule],
            'refund_days' => [
                'label' => 'Prazo para devolver um Pix, contando o último dia',
                'unit' => 'dias',
                'source' => 'Resolução BCB 1/2020, Regulamento, art. 40',
                'url' => 'https://www.bcb.gov.br/api/conteudo/app/normativos/exibenormativo?p1=Resolu%C3%A7%C3%A3o%20BCB&p2=1',
                'checked_at' => '2026-12-23',
            ],
            'institution.ispb' => ['label' => 'ISPB fictício deste banco', 'unit' => '', ...$projectRule],
            'external_institution.ispb' => ['label' => 'ISPB fictício do banco de fora', 'unit' => '', ...$projectRule],
            'received_at_night_lock' => [
                'label' => 'Trava do dinheiro recebido à noite, em fim de semana ou feriado, a partir de 01/03/2027',
                'unit' => '',
                'source' => 'Resolução BCB 639/2026',
                'url' => 'https://www.bcb.gov.br/api/conteudo/app/normativos/exibenormativo?p1=Resolu%C3%A7%C3%A3o%20BCB&p2=639',
                'checked_at' => '2026-12-23',
            ],
        ],
    ],
];
