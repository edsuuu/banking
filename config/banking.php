<?php

declare(strict_types=1);

return [
    /*
     * O simulador faz o papel do mundo de fora: depósito, liquidação de saque, avanço de dias.
     * Desligado por padrão; quem estuda liga no .env.
     */
    'simulator' => (bool) env('BANKING_SIMULATOR', false),
    'simulator_max_days' => 60,

    /*
     * Valores definidos pelo projeto. Dentro de Configurações, trocar senha ou 2FA usa o prazo de confirmation_minutes.
     */
    'security' => [
        'confirmation_minutes' => 15,
        'settings_page_minutes' => 180,
        'confirmation_attempts_per_minute' => 5,
        'money_actions_per_minute' => 20,
    ],

    'withdrawal' => [
        'minimum_cents' => 5000,
    ],

    'zip_code_timeout_seconds' => 1.5,

    /*
     * O que a tela Parâmetros mostra. A chave aponta o valor que o código usa, neste mesmo arquivo, para não
     * haver dois lugares com o número. Unidade "cents" vira reais, "ppm" vira porcentagem e o resto é texto.
     */
    'parameters' => [
        'title' => 'Conta, saque e segurança',
        'items' => [
            'security.confirmation_minutes' => [
                'label' => 'Confirmação de identidade para tirar dinheiro ou trocar senha e 2FA',
                'unit' => 'minutos',
                'source' => 'Definido pelo projeto',
                'checked_at' => '2026-12-23',
            ],
            'security.settings_page_minutes' => [
                'label' => 'Confirmação para abrir Configurações',
                'unit' => 'minutos',
                'source' => 'Definido pelo projeto',
                'checked_at' => '2026-12-23',
            ],
            'security.confirmation_attempts_per_minute' => [
                'label' => 'Tentativas de confirmar por senha ou 2FA, somadas',
                'unit' => 'por minuto',
                'source' => 'Definido pelo projeto',
                'checked_at' => '2026-12-23',
            ],
            'security.money_actions_per_minute' => [
                'label' => 'Transferências, Pix, buscas de chave e saques por pessoa',
                'unit' => 'por minuto',
                'source' => 'Definido pelo projeto',
                'checked_at' => '2026-12-23',
            ],
            'withdrawal.minimum_cents' => [
                'label' => 'Menor valor de um saque',
                'unit' => 'cents',
                'source' => 'Definido pelo projeto',
                'checked_at' => '2026-12-23',
            ],
            'zip_code_timeout_seconds' => [
                'label' => 'Espera por cada um dos dois serviços de CEP',
                'unit' => 'segundos',
                'source' => 'Definido pelo projeto',
                'checked_at' => '2026-12-23',
            ],
            'simulator_max_days' => [
                'label' => 'Avanço máximo de uma vez no simulador',
                'unit' => 'dias',
                'source' => 'Definido pelo projeto',
                'checked_at' => '2026-12-23',
            ],
        ],
    ],
];
