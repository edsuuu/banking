<?php

declare(strict_types=1);

$product = ['source' => 'Valor de exemplo do produto. A norma não fixa este número', 'checked_at' => '2026-12-23'];
$resolution = [
    'url' => 'https://www.bcb.gov.br/estabilidadefinanceira/exibenormativo?tipo=Resolu%C3%A7%C3%A3o%20BCB&numero=285',
    'checked_at' => '2026-12-23',
];

/*
 * Regras da Lei 11.795/2008 e da Resolução BCB 285/2023, na redação da 362/2023, para grupos constituídos a partir
 * de 01/07/2024. As taxas ficam gravadas em cada grupo: mudar aqui só vale para grupo novo.
 */
return [
    'admin_fee_ppm' => 150000,
    'reserve_ppm' => 30000,
    'first_assembly_maximum_days' => 90,
    'quotas_per_account' => 1,

    'parameters' => [
        'title' => 'Consórcio',
        'items' => [
            'admin_fee_ppm' => ['label' => 'Taxa de administração, sobre o crédito, no prazo todo', 'unit' => 'ppm', ...$product],
            'reserve_ppm' => ['label' => 'Fundo de reserva, sobre o crédito, no prazo todo', 'unit' => 'ppm', ...$product],
            'first_assembly_maximum_days' => [
                'label' => 'Prazo entre abrir o grupo e a primeira assembleia',
                'unit' => 'dias, no máximo',
                'source' => 'Resolução BCB 285/2023, arts. 3º e 20',
                ...$resolution,
            ],
            'quotas_per_account' => [
                'label' => 'Cotas por conta em cada grupo',
                'unit' => 'cota',
                'source' => 'Definido pelo projeto. O teto da Resolução BCB 285/2023, art. 9º, é 10% das cotas ativas, somado o cônjuge, vínculo que o sistema não verifica',
                ...$resolution,
            ],
        ],
    ],
];
