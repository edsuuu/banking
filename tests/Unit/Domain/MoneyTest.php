<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    #[DataProvider('readableAmounts')]
    public function test_reads_brazilian_input(string $input, int $cents): void
    {
        $this->assertSame($cents, Money::fromInput($input)->cents);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function readableAmounts(): array
    {
        return [
            'com milhar' => ['1.234,56', 123456],
            'sem milhar' => ['1234,56', 123456],
            'com símbolo' => ['R$ 1.234,56', 123456],
            'com espaço que não quebra' => ["R$\u{A0}10,00", 1000],
            'sem centavos' => ['1.234', 123400],
            'um dígito de centavo' => ['10,5', 1050],
            'um centavo' => ['0,01', 1],
            'zero' => ['0,00', 0],
            'zeros à esquerda' => ['0010,00', 1000],
            'soma que o float erra' => ['1.001,10', 100110],
            'teto' => ['9.999.999.999.999,99', Money::MAX_CENTS],
        ];
    }

    #[DataProvider('unreadableAmounts')]
    public function test_refuses_what_is_not_an_amount(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromInput($input);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unreadableAmounts(): array
    {
        return [
            'vazio' => [''],
            'só símbolo' => ['R$'],
            'símbolo no meio' => ['10R$,00'],
            'texto' => ['dez'],
            'negativo' => ['-10,00'],
            'ponto decimal' => ['1234.56'],
            'milhar torto' => ['12.34,56'],
            'três casas' => ['1,234'],
            'duas vírgulas' => ['1,2,3'],
            'notação científica' => ['1e5'],
            'acima do teto' => ['10.000.000.000.000,00'],
            'dígitos demais' => [str_repeat('9', 40)],
        ];
    }

    #[DataProvider('writtenAmounts')]
    public function test_writes_for_people_and_for_decimal_columns(int $cents, string $formatted, string $decimal): void
    {
        $money = new Money($cents);

        $this->assertSame($formatted, $money->format());
        $this->assertSame($decimal, $money->toDecimal());
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function writtenAmounts(): array
    {
        return [
            'zero' => [0, 'R$ 0,00', '0.00'],
            'um centavo' => [1, 'R$ 0,01', '0.01'],
            'mil' => [123456, 'R$ 1.234,56', '1234.56'],
            'milhão' => [100000000, 'R$ 1.000.000,00', '1000000.00'],
            'negativo' => [-123456, '-R$ 1.234,56', '-1234.56'],
            'teto' => [Money::MAX_CENTS, 'R$ 9.999.999.999.999,99', '9999999999999.99'],
        ];
    }

    public function test_refuses_more_than_the_limit(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Money(Money::MAX_CENTS + 1);
    }

    public function test_reading_what_was_written_gives_the_same_amount(): void
    {
        foreach ([1, 99, 100, 101, 123456789, Money::MAX_CENTS] as $cents) {
            $this->assertSame($cents, Money::fromInput((new Money($cents))->format())->cents);
        }
    }
}
