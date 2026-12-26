<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Accounts\HolderFormat;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class HolderFormatTest extends TestCase
{
    #[TestWith(['529.982.247-25', '529.982.247-25'])]
    #[TestWith(['52998224725', '529.982.247-25'])]
    #[TestWith([" 529 982 247/25\n", '529.982.247-25'])]
    #[TestWith(['12345678000195', '12.345.678/0001-95'])]
    #[TestWith(['12.abc.345/01de-35', '12.ABC.345/01DE-35'])]
    #[TestWith(['5299822472', '5299822472'])]
    #[TestWith(['', ''])]
    public function test_a_document_has_one_way_to_be_written(string $input, string $expected): void
    {
        $this->assertSame($expected, HolderFormat::document($input));
        $this->assertSame($expected, HolderFormat::document($expected));
    }

    #[TestWith(['(11) 98888-7777', '(11) 98888-7777'])]
    #[TestWith(['(11)98888-7777', '(11) 98888-7777'])]
    #[TestWith(['11988887777', '(11) 98888-7777'])]
    #[TestWith(['1188887777', '(11) 8888-7777'])]
    #[TestWith(['+55 11 98888-7777', '5511988887777'])]
    #[TestWith(['', ''])]
    public function test_a_phone_has_one_way_to_be_written(string $input, string $expected): void
    {
        $this->assertSame($expected, HolderFormat::phone($input));
        $this->assertSame($expected, HolderFormat::phone($expected));
    }
}
