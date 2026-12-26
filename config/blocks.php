<?php

declare(strict_types=1);

return [
    // O motivo que a pessoa bloqueada lê. A nota do operador é outra coisa e não sai da operação.
    'reasons' => [
        'security_check' => 'conferência de segurança',
        'document_check' => 'conferência de documentos',
        'court_order' => 'ordem judicial',
        'holder_request' => 'pedido de quem é dono da conta',
    ],

    // Só um caso aberto usa: não aparece para o operador escolher.
    'case_reasons' => [
        'contested_pix' => 'contestação de um Pix que você recebeu',
    ],

    /*
     * O que cada bloqueio faz com um débito na conta do cliente, pelo tipo do lançamento. Tipo que não está em lista
     * nenhuma é saída voluntária e é recusado: lançamento novo nasce barrado, não liberado.
     */

    // Dívida: passa com bloqueio só de saída, para a pessoa não atrasar por causa dele.
    'debt_kinds' => ['loan_installment', 'agreement_down_payment', 'agreement_installment', 'consortium_installment', 'card_invoice_payment'],

    // Passa com qualquer bloqueio: devolver um Pix, e separar dinheiro dentro da própria conta.
    'always_kinds' => ['pix_refund', 'hold'],

    // Só credita, mas cria dívida: é recusado como se fosse saída.
    'credit_kinds_refused' => ['loan_disbursement'],
];
