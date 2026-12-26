<?php

declare(strict_types=1);

namespace App\Domain\Accounts;

use InvalidArgumentException;

final readonly class AccountNumber
{
    public const string BRANCH = '0001';

    private const int LENGTH = 6;

    private function __construct(private string $base) {}

    /**
     * @throws InvalidArgumentException
     */
    public static function fromSequence(int $sequence): self
    {
        if ($sequence <= 0) {
            throw new InvalidArgumentException('Número de conta inválido.');
        }

        return new self(str_pad((string) $sequence, self::LENGTH, '0', STR_PAD_LEFT));
    }

    /**
     * Lê "000012-3", "12-3" ou "0000123" e confere o dígito.
     *
     * @throws InvalidArgumentException
     */
    public static function fromInput(string $input): self
    {
        if (preg_match('/^(\d{1,15})-?(\d)$/D', (string) preg_replace('/\s/u', '', $input), $parts) !== 1) {
            throw new InvalidArgumentException('Informe a conta com o dígito, como 000012-3.');
        }

        $number = self::fromSequence((int) $parts[1]);

        if ($number->digit() !== $parts[2]) {
            throw new InvalidArgumentException('O dígito não confere. Veja se o número da conta está certo.');
        }

        return $number;
    }

    public function format(): string
    {
        return "{$this->base}-{$this->digit()}";
    }

    private function digit(): string
    {
        $sum = 0;

        foreach (str_split(strrev($this->base)) as $position => $digit) {
            $sum += (int) $digit * (2 + $position % 8);
        }

        $digit = 11 - $sum % 11;

        return $digit > 9 ? '0' : (string) $digit;
    }
}
