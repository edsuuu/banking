<?php

declare(strict_types=1);

namespace Tests\Unit\Pix;

use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PixKeyTest extends TestCase
{
    #[DataProvider('typedKeys')]
    public function test_it_understands_what_people_type(string $typed, PixKeyType $type, string $stored, string $shown): void
    {
        $key = PixKey::fromInput($typed);

        $this->assertSame([$type, $stored, $shown], [$key->type, $key->value, $key->format()]);
    }

    /**
     * @return array<string, array{string, PixKeyType, string, string}>
     */
    public static function typedKeys(): array
    {
        return [
            'CPF com pontos' => ['529.982.247-25', PixKeyType::Cpf, '52998224725', '529.982.247-25'],
            'CPF só números' => [' 52998224725 ', PixKeyType::Cpf, '52998224725', '529.982.247-25'],
            'CNPJ' => ['12.345.678/0001-95', PixKeyType::Cnpj, '12345678000195', '12.345.678/0001-95'],
            'CNPJ com letras minúsculas' => ['12.abc.345/01de-35', PixKeyType::Cnpj, '12ABC34501DE35', '12.ABC.345/01DE-35'],
            'e-mail com maiúsculas' => ['Marina@Example.com', PixKeyType::Email, 'marina@example.com', 'marina@example.com'],
            'celular com DDD' => ['(11) 97777-0001', PixKeyType::Phone, '+5511977770001', '(11) 97777-0001'],
            'celular só números' => ['11977770001', PixKeyType::Phone, '+5511977770001', '(11) 97777-0001'],
            'celular com +55' => ['+55 11 97777-0001', PixKeyType::Phone, '+5511977770001', '(11) 97777-0001'],
            'telefone de fora' => ['+351912345678', PixKeyType::Phone, '+351912345678', '+351912345678'],
            'aleatória' => ['123E4567-E12B-12D1-A456-426655440000', PixKeyType::Random, '123e4567-e12b-12d1-a456-426655440000', '123e4567-e12b-12d1-a456-426655440000'],
        ];
    }

    #[DataProvider('refusedKeys')]
    public function test_it_refuses_what_is_no_key(string $typed): void
    {
        $this->expectException(InvalidArgumentException::class);

        PixKey::fromInput($typed);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refusedKeys(): array
    {
        return [
            'vazio' => [''],
            'nome' => ['Marina Costa'],
            'CPF com dígito errado' => ['529.982.247-26'],
            'CNPJ com dígito errado' => ['12.345.678/0001-96'],
            'e-mail longo demais' => [str_repeat('a', 66).'@example.com'],
            'e-mail com acento' => ['joão@example.com'],
            'e-mail sem domínio' => ['marina@'],
            'quebra de linha no meio' => ["marina@example.com\nana@example.com"],
        ];
    }

    // 11912345684 é CPF válido e também celular de São Paulo: mandar para um dos dois seria adivinhar.
    public function test_a_number_that_is_both_document_and_phone_asks_which_one(): void
    {
        $this->assertSame(PixKeyType::Cpf, PixKey::fromInput('119.123.456-84')->type);
        $this->assertSame(PixKeyType::Phone, PixKey::fromInput('(11) 91234-5684')->type);
        $this->assertSame(PixKeyType::Phone, PixKey::fromInput('+5511912345684')->type);

        $this->expectExceptionMessageMatches('/CPF e como celular/');
        PixKey::fromInput('11912345684');
    }

    public function test_eleven_digits_inside_a_code_are_always_a_document(): void
    {
        $this->assertSame(PixKeyType::Cpf, PixKey::fromStored('11912345684')->type);
    }
}
