<?php

declare(strict_types=1);

namespace App\Services\Bank;

/**
 * Prova de que a pessoa confirmou a identidade há pouco. Todo serviço que tira dinheiro de uma conta pede
 * este objeto, e só existe um jeito de criar: passando pela conferência do prazo.
 */
final readonly class RecentConfirmation
{
    private function __construct(public int $confirmedAt) {}

    public static function from(?int $confirmedAt): ?self
    {
        if (is_null($confirmedAt) || now()->getTimestamp() - $confirmedAt > config('banking.security.confirmation_minutes') * 60) {
            return null;
        }

        return new self($confirmedAt);
    }
}
