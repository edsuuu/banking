<?php

declare(strict_types=1);

namespace App\Domain\Pix;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Random\Randomizer;

/**
 * Identificador do SPI: letra, ISPB de quem gera, minuto em UTC e 11 caracteres sorteados. Diferencia maiúsculas.
 */
final class EndToEndId
{
    private const string ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    public static function payment(string $ispb, DateTimeInterface $moment): string
    {
        return self::generate('E', $ispb, $moment);
    }

    public static function refund(string $ispb, DateTimeInterface $moment): string
    {
        return self::generate('D', $ispb, $moment);
    }

    private static function generate(string $letter, string $ispb, DateTimeInterface $moment): string
    {
        $minute = DateTimeImmutable::createFromInterface($moment)->setTimezone(new DateTimeZone('UTC'))->format('YmdHi');

        return $letter.$ispb.$minute.(new Randomizer)->getBytesFromString(self::ALPHABET, 11);
    }
}
