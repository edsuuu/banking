<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use App\Domain\Money;
use InvalidArgumentException;

final class Posting
{
    /** @var array<string, array{amount_cents: int, memo: string}> */
    private array $legs = [];

    /**
     * @throws InvalidArgumentException
     */
    public function debit(string $accountCode, int $cents, string $memo): self
    {
        return $this->withLeg($accountCode, $cents, -$cents, $memo);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function credit(string $accountCode, int $cents, string $memo): self
    {
        return $this->withLeg($accountCode, $cents, $cents, $memo);
    }

    /**
     * Crédito é positivo e débito é negativo.
     *
     * @return array<string, array{amount_cents: int, memo: string}>
     */
    public function legs(): array
    {
        return $this->legs;
    }

    /**
     * @throws InvalidArgumentException
     */
    public function assertBalanced(): void
    {
        if (count($this->legs) < 2 || array_sum(array_column($this->legs, 'amount_cents')) !== 0) {
            throw new InvalidArgumentException('O lançamento não fecha em zero.');
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    private function withLeg(string $accountCode, int $cents, int $signedCents, string $memo): self
    {
        if ($cents <= 0 || $cents > Money::MAX_CENTS) {
            throw new InvalidArgumentException("Valor inválido para a conta {$accountCode}: {$cents} centavos.");
        }

        if (isset($this->legs[$accountCode])) {
            throw new InvalidArgumentException("A conta {$accountCode} aparece duas vezes no lançamento.");
        }

        $posting = clone $this;
        $posting->legs[$accountCode] = ['amount_cents' => $signedCents, 'memo' => $memo];

        return $posting;
    }
}
