<?php

declare(strict_types=1);

namespace Tests\Unit\Pix;

use App\Domain\Pix\BrCode;
use App\Domain\Pix\PixKey;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BrCodeTest extends TestCase
{
    private const string RANDOM_KEY = '123e4567-e12b-12d1-a456-426655440000';

    /** Manual de Padrões para Iniciação do Pix, exemplo de QR estático. */
    private const string INITIATION_MANUAL = '00020126580014br.gov.bcb.pix0136123e4567-e12b-12d1-a456-4266554400005204000053039865802BR5913Fulano de Tal6008BRASILIA62070503***63041D3D';

    /** Manual do BR Code v2.0.1, seção 2.2, com outros dois arranjos no mesmo código. */
    private const string BR_CODE_MANUAL = '00020104141234567890123426580014BR.GOV.BCB.PIX0136123e4567-e12b-12d1-a456-42665544000027300012BR.COM.OUTRO011001234567895204000053039865406123.455802BR5917NOME DO RECEBEDOR6008BRASILIA61087007490062190515RP12345678-201980390012BR.COM.OUTRO01190123.ABCD.3456.WXYZ6304AD38';

    public function test_it_writes_the_example_of_the_manual_character_by_character(): void
    {
        $this->assertSame(self::INITIATION_MANUAL, (new BrCode(PixKey::fromStored(self::RANDOM_KEY), 'Fulano de Tal', 'BRASILIA'))->payload());
    }

    public function test_it_reads_both_examples_of_the_manuals(): void
    {
        $static = BrCode::read(self::INITIATION_MANUAL);
        $shared = BrCode::read(self::BR_CODE_MANUAL);

        $this->assertSame([self::RANDOM_KEY, null, null], [$static->key->value, $static->cents, $static->txid]);
        $this->assertSame([self::RANDOM_KEY, 12345], [$shared->key->value, $shared->cents]);
    }

    public function test_what_is_written_is_read_back(): void
    {
        foreach ([1, 1000, 123456, 999_999_999_999] as $cents) {
            $code = BrCode::read((new BrCode(PixKey::fromStored('marina@example.com'), 'Marina Costa', 'São Paulo', $cents, 'PEDIDO42', 'Caneca azul'))->payload());

            $this->assertSame(['marina@example.com', $cents, 'PEDIDO42', 'Caneca azul'], [$code->key->value, $code->cents, $code->txid, $code->description]);
        }
    }

    public function test_long_names_lose_accents_and_fit_the_field(): void
    {
        $payload = (new BrCode(PixKey::fromStored('+5511977770001'), 'Conceição Araújo de Albuquerque', 'São José do Vale do Rio Preto'))->payload();

        $this->assertStringContainsString('5925Conceicao Araujo de Albuq', $payload);
        $this->assertStringContainsString('6015Sao Jose do Val', $payload);
        $this->assertSame('+5511977770001', BrCode::read($payload)->key->value);
    }

    #[DataProvider('brokenCodes')]
    public function test_a_code_that_is_not_ours_to_pay_is_refused(string $payload, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/{$message}/u");

        BrCode::read($payload);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function brokenCodes(): array
    {
        $swap = fn (string $from, string $to): string => self::signed(str_replace($from, $to, substr(self::INITIATION_MANUAL, 0, -4)));

        return [
            'CRC trocado' => [substr(self::INITIATION_MANUAL, 0, -4).'1D3E', 'não confere'],
            'uma letra trocada' => [str_replace('Fulano', 'Fulana', self::INITIATION_MANUAL), 'não confere'],
            'cortado no meio' => [substr(self::INITIATION_MANUAL, 0, 60), 'não confere'],
            'vazio' => ['', 'não confere'],
            'texto qualquer' => ['000201 oi', 'não confere'],
            'tamanho que passa do fim' => [self::signed('00020126990014br.gov.bcb.pix6304'), 'incompleto'],
            'sem Pix' => [$swap('br.gov.bcb.pix', 'br.com.outro.x'), 'não é de Pix'],
            'outra moeda' => [$swap('5303986', '5303840'), 'não é em reais'],
            'dinâmico' => [self::signed('00020126410014br.gov.bcb.pix2519pix.example.com/v2/5204000053039865802BR5903Ana6003Rio62070503***6304'), 'não é aceito nesta simulação'],
            'composto' => [self::signed(substr(self::INITIATION_MANUAL, 0, -8).'80410014br.gov.bcb.pix2519pix.example.com/v2/6304'), 'não é aceito nesta simulação'],
            'saque' => [$swap('26580014br.gov.bcb.pix0136'.self::RANDOM_KEY, '26700014br.gov.bcb.pix0136'.self::RANDOM_KEY.'030812345678'), 'não é aceito nesta simulação'],
            'identificador de código dinâmico' => [$swap('62070503***', '62300526ABCDEFGHIJKLMNOPQRSTUVWXYZ'), 'não é aceito nesta simulação'],
            'chave que não existe em nenhum formato' => [$swap('0136'.self::RANDOM_KEY, '0136'.str_repeat('x', 36)), 'chave'],
            'valor com vírgula' => [$swap('5802BR', '540410,05802BR'), 'valor'],
            'campo repetido' => [$swap('5802BR', '5802BR5802BR'), 'repetido'],
        ];
    }

    public function test_a_code_with_zero_lets_the_person_type_the_amount(): void
    {
        $this->assertNull(BrCode::read(self::signed(str_replace('5802BR', '540105802BR', substr(self::INITIATION_MANUAL, 0, -4))))->cents);
    }

    public function test_an_identifier_outside_the_pix_format_cannot_be_written(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BrCode(PixKey::fromStored(self::RANDOM_KEY), 'Ana', 'Rio', null, 'PEDIDO-42');
    }

    public function test_a_text_that_does_not_fit_next_to_the_key_cannot_be_written(): void
    {
        $this->assertStringContainsString('2699', (new BrCode(PixKey::fromStored(self::RANDOM_KEY), 'Ana', 'Rio', description: str_repeat('a', 37)))->payload());

        $this->expectException(InvalidArgumentException::class);
        (new BrCode(PixKey::fromStored(self::RANDOM_KEY), 'Ana', 'Rio', description: str_repeat('a', 38)))->payload();
    }

    /** Conta o CRC por fora da classe testada, bit a bit, como no manual. */
    private static function signed(string $payload): string
    {
        $crc = 0xFFFF;

        foreach (str_split($payload) as $character) {
            for ($bit = 7; $bit >= 0; $bit--) {
                $carry = (($crc >> 15) & 1) ^ ((ord($character) >> $bit) & 1);
                $crc = (($crc << 1) & 0xFFFF) ^ ($carry === 1 ? 0x1021 : 0);
            }
        }

        return $payload.strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
