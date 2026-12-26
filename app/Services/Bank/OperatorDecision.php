<?php

declare(strict_types=1);

namespace App\Services\Bank;

use App\Exceptions\Blocks\BlockException;
use App\Models\User;
use App\Models\Wallet;

/**
 * O que vale para toda decisão de quem trabalha no banco.
 */
final class OperatorDecision
{
    public const int NOTE_MIN = 10;

    public const int NOTE_MAX = 500;

    public const array NOTE_RULES = ['required', 'string', 'min:'.self::NOTE_MIN, 'max:'.self::NOTE_MAX];

    /**
     * @throws BlockException
     */
    public function assertNotParty(User $operator, ?Wallet ...$parties): void
    {
        foreach ($parties as $party) {
            if (! is_null($party) && $party->business_id === $operator->business_id) {
                throw new BlockException('Você não decide nada sobre a sua própria conta. Peça a outro operador.');
            }
        }
    }

    /**
     * @throws BlockException
     */
    public function note(string $note): string
    {
        $note = mb_trim($note);

        if (mb_strlen($note) < self::NOTE_MIN || mb_strlen($note) > self::NOTE_MAX) {
            throw new BlockException('Escreva o motivo da decisão, com '.self::NOTE_MIN.' a '.self::NOTE_MAX.' caracteres.');
        }

        return $note;
    }
}
