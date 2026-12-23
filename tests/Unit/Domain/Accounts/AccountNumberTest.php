<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Accounts;

use App\Domain\Accounts\AccountNumber;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AccountNumberTest extends TestCase
{
    // Dígitos conferidos à mão: pesos 2 a 9 da direita para a esquerda, 11 menos o resto por 11, e 10 ou 11 viram 0.
    #[DataProvider('numbers')]
    public function test_builds_the_number_with_its_check_digit(int $sequence, string $number): void
    {
        $this->assertSame($number, AccountNumber::fromSequence($sequence)->format());
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function numbers(): array
    {
        return [
            'primeira conta' => [1, '000001-9'],
            'segunda conta' => [2, '000002-7'],
            'resto 1 vira zero' => [6, '000006-0'],
            'resto 0 vira zero' => [14, '000014-0'],
            'seis dígitos' => [123456, '123456-0'],
            'passa de seis dígitos' => [1234567, '1234567-9'],
        ];
    }

    #[DataProvider('typedNumbers')]
    public function test_reads_what_the_person_types(string $typed): void
    {
        $this->assertSame('000002-7', AccountNumber::fromInput($typed)->format());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function typedNumbers(): array
    {
        return ['completo' => ['000002-7'], 'sem zeros' => ['2-7'], 'sem traço' => ['0000027'], 'com espaço' => [' 2 - 7 ']];
    }

    #[DataProvider('wrongNumbers')]
    public function test_refuses_a_wrong_number(string $typed): void
    {
        $this->expectException(InvalidArgumentException::class);

        AccountNumber::fromInput($typed);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function wrongNumbers(): array
    {
        return [
            'dígito errado' => ['000002-8'],
            'vazio' => [''],
            'só o dígito' => ['7'],
            'conta zero' => ['000000-0'],
            'texto' => ['conta 2-7'],
            'longo demais' => [str_repeat('9', 40)],
        ];
    }

    public function test_no_two_sequences_share_a_number(): void
    {
        $numbers = array_map(fn (int $sequence): string => AccountNumber::fromSequence($sequence)->format(), range(1, 5000));

        $this->assertCount(5000, array_unique($numbers));
    }
}
