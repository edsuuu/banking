<?php

declare(strict_types=1);

namespace App\Domain;

use InvalidArgumentException;

final readonly class Money
{
    public const int MAX_CENTS = 999_999_999_999_999;

    /**
     * O teto é o das colunas decimal(15,2) que já existiam: R$ 9.999.999.999.999,99.
     *
     * @throws InvalidArgumentException
     */
    public function __construct(public int $cents)
    {
        if (abs($cents) > self::MAX_CENTS) {
            throw new InvalidArgumentException('Valor acima do limite do sistema.');
        }
    }

    /**
     * Lê o que a pessoa digita: "1.234,56", "1234,5", "R$ 10". Sinal, ponto decimal e texto são recusados.
     *
     * @throws InvalidArgumentException
     */
    public static function fromInput(string $input): self
    {
        if (preg_match('/^(?:R\$\s*)?(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/Du', mb_trim($input), $parts) !== 1) {
            throw new InvalidArgumentException('Informe o valor no formato 1.234,56.');
        }

        $digits = ltrim(str_replace('.', '', $parts[1]), '0').str_pad($parts[2] ?? '', 2, '0');

        if (strlen($digits) > strlen((string) self::MAX_CENTS)) {
            throw new InvalidArgumentException('Valor acima do limite do sistema.');
        }

        return new self((int) $digits);
    }

    public function format(): string
    {
        return self::label($this->cents);
    }

    public function toDecimal(): string
    {
        return self::decimal($this->cents);
    }

    /**
     * Para mostrar uma soma de lançamentos, que pode passar do teto de um saldo.
     */
    public static function label(int $cents): string
    {
        return ($cents < 0 ? '-' : '').'R$ '.self::digits(abs($cents));
    }

    /**
     * Sem o "R$", para coluna de tabela, arquivo e campo de digitação: "1.234,56".
     */
    public static function digits(int $cents): string
    {
        [$integer, $fraction] = explode('.', self::decimal($cents));

        return preg_replace('/\B(?=(\d{3})+$)/', '.', $integer).",{$fraction}";
    }

    private static function decimal(int $cents): string
    {
        $digits = str_pad((string) abs($cents), 3, '0', STR_PAD_LEFT);

        return ($cents < 0 ? '-' : '').substr($digits, 0, -2).'.'.substr($digits, -2);
    }
}
