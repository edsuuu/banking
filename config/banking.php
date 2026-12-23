<?php

declare(strict_types=1);

return [
    /*
     * O simulador faz o papel do mundo de fora: depósito, liquidação de saque, avanço de dias.
     * Desligado por padrão; quem estuda liga no .env.
     */
    'simulator' => (bool) env('BANKING_SIMULATOR', false),
];
