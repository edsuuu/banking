<?php

declare(strict_types=1);

namespace App\Livewire\Consortium;

use App\Domain\Loans\Rate;
use App\Domain\Money;

trait PresentsConsortium
{
    private function shareOf(int $cents, int $creditCents): string
    {
        return Rate::percent(Rate::divide($cents * Rate::ONE, $creditCents));
    }

    /**
     * As três partes da parcela, em reais e em % do crédito.
     *
     * @param  array{fund_cents: int, reserve_cents: int, fee_cents: int}  $parts
     * @return array<string, array{amount: string, share: string}>
     */
    private function parts(array $parts, int $creditCents): array
    {
        return array_map(
            fn (int $cents): array => ['amount' => Money::label($cents), 'share' => $this->shareOf($cents, $creditCents)],
            ['Fundo comum' => $parts['fund_cents'], 'Fundo de reserva' => $parts['reserve_cents'], 'Taxa de administração' => $parts['fee_cents']],
        );
    }
}
