<?php

declare(strict_types=1);

namespace App\Domain\Fraud;

enum FraudDecision
{
    case Release;
    case Hold;
    case Deny;
}
