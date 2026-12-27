<?php

declare(strict_types=1);

namespace App\Domain\Cards;

enum InvoiceItemKind: string
{
    case Installment = 'installment';
    case Refund = 'refund';
    case RefundCredit = 'refund_credit';
    case Payment = 'payment';
    case CreditReceived = 'credit_received';
    case CreditCarried = 'credit_carried';
    case DisputeCredit = 'dispute_credit';
    case DisputeUndone = 'dispute_undone';
}
