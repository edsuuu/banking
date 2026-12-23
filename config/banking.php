<?php

declare(strict_types=1);

return [
    /*
     * O simulador faz o papel do mundo de fora: depósito, liquidação de saque, avanço de dias.
     * Desligado por padrão; quem estuda liga no .env.
     */
    'simulator' => (bool) env('BANKING_SIMULATOR', false),

    /*
     * Valores definidos pelo projeto. Dentro de Configurações, trocar senha ou 2FA usa o prazo de confirmation_minutes.
     */
    'security' => [
        'confirmation_minutes' => 15,
        'settings_page_minutes' => 180,
        'confirmation_attempts_per_minute' => 5,
        'money_actions_per_minute' => 20,
    ],

    'zip_code_timeout_seconds' => 1.5,
];
