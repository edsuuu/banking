<?php

declare(strict_types=1);

namespace App\Domain\Pix;

use InvalidArgumentException;
use Normalizer;

/**
 * Copia e cola do QR estático: campos "ID, tamanho, valor" em sequência, fechados por um CRC16.
 */
final readonly class BrCode
{
    private const string GUI = 'br.gov.bcb.pix';

    private const string TXID = '/^[A-Za-z0-9]{1,25}$/D';

    private const string NO_TXID = '***';

    private const string NOT_ACCEPTED = 'Este código não é aceito nesta simulação.';

    /**
     * @throws InvalidArgumentException
     */
    public function __construct(
        public PixKey $key,
        public string $name,
        public string $city,
        public ?int $cents = null,
        public ?string $txid = null,
        public ?string $description = null,
    ) {
        if (! is_null($txid) && preg_match(self::TXID, $txid) !== 1) {
            throw new InvalidArgumentException('O identificador aceita só letras sem acento e números, até 25.');
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    public function payload(): string
    {
        $account = self::field('00', self::GUI).self::field('01', $this->key->value);

        if (! is_null($this->description)) {
            $account .= self::field('02', self::plain($this->description));
        }

        $payload = self::field('00', '01')
            .self::field('26', $account)
            .self::field('52', '0000')
            .self::field('53', '986')
            .(is_null($this->cents) ? '' : self::field('54', self::amount($this->cents)))
            .self::field('58', 'BR')
            .self::field('59', self::plain($this->name, 25))
            .self::field('60', self::plain($this->city, 15))
            .self::field('62', self::field('05', $this->txid ?? self::NO_TXID))
            .'6304';

        return $payload.self::crc($payload);
    }

    /**
     * O nome do código não vale nada: quem recebe é o dono da chave no diretório.
     *
     * @throws InvalidArgumentException
     */
    public static function read(string $payload): self
    {
        $payload = mb_trim($payload);
        $unsigned = substr($payload, 0, -4);

        if (! str_ends_with($unsigned, '6304') || self::crc($unsigned) !== strtoupper(substr($payload, -4))) {
            throw new InvalidArgumentException('O código não confere. Copie de novo, inteiro, do começo ao fim.');
        }

        $fields = self::fields($payload);
        $account = self::pixAccount($fields);

        if (($fields['00'] ?? '') !== '01' || ($fields['53'] ?? '') !== '986') {
            throw new InvalidArgumentException('Este código não é em reais.');
        }

        $txid = self::fields($fields['62'] ?? '')['05'] ?? self::NO_TXID;

        if (mb_strlen($txid) > 25) {
            throw new InvalidArgumentException(self::NOT_ACCEPTED);
        }

        return new self(
            PixKey::fromStored($account['01'] ?? ''),
            $fields['59'] ?? '',
            $fields['60'] ?? '',
            self::cents($fields['54'] ?? '0'),
            preg_match(self::TXID, $txid) === 1 ? $txid : null,
            $account['02'] ?? null,
        );
    }

    /**
     * O arranjo Pix pode estar em qualquer campo de 26 a 51. Endereço no lugar da chave é código dinâmico, no campo 80
     * é composto, e o subcampo 03 é saque: nenhum deles é aberto aqui.
     *
     * @param  array<int|string, string>  $fields
     * @return array<int|string, string>
     *
     * @throws InvalidArgumentException
     */
    private static function pixAccount(array $fields): array
    {
        $found = null;

        foreach ($fields as $id => $value) {
            $number = (int) $id;

            if (($number < 26 || $number > 51) && $number < 80) {
                continue;
            }

            $account = self::fields($value);

            if (strtolower($account['00'] ?? '') !== self::GUI) {
                continue;
            }

            if (isset($account['25']) || isset($account['03']) || $number >= 80) {
                throw new InvalidArgumentException(self::NOT_ACCEPTED);
            }

            $found ??= $account;
        }

        return $found ?? throw new InvalidArgumentException('Este código não é de Pix.');
    }

    /**
     * @return array<int|string, string>
     *
     * @throws InvalidArgumentException
     */
    private static function fields(string $text): array
    {
        $fields = [];

        while ($text !== '') {
            $size = preg_match('/^\d{4}/', $text) === 1 ? (int) substr($text, 2, 2) : 0;
            $id = substr($text, 0, 2);
            $value = mb_substr($text, 4, $size);

            if ($size === 0 || mb_strlen($value) !== $size) {
                throw new InvalidArgumentException('O código está incompleto. Copie de novo, inteiro.');
            }

            if (isset($fields[$id])) {
                throw new InvalidArgumentException('O código tem um campo repetido e não pode ser pago.');
            }

            $fields[$id] = $value;
            $text = mb_substr($text, 4 + $size);
        }

        return $fields;
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function field(string $id, string $value): string
    {
        if ($value === '' || strlen($value) > 99) {
            throw new InvalidArgumentException('O texto não cabe no código. Escreva menos.');
        }

        return $id.str_pad((string) strlen($value), 2, '0', STR_PAD_LEFT).$value;
    }

    /**
     * @throws InvalidArgumentException
     */
    private static function cents(string $amount): ?int
    {
        if (strlen($amount) > 13 || preg_match('/^(\d{1,13})(?:\.(\d{1,2}))?$/D', $amount, $parts) !== 1) {
            throw new InvalidArgumentException('O valor do código não é válido.');
        }

        $cents = (int) ($parts[1].str_pad($parts[2] ?? '', 2, '0'));

        return $cents === 0 ? null : $cents;
    }

    private static function amount(int $cents): string
    {
        $digits = str_pad((string) $cents, 3, '0', STR_PAD_LEFT);

        return substr($digits, 0, -2).'.'.substr($digits, -2);
    }

    private static function plain(string $text, int $length = 99): string
    {
        $ascii = (string) preg_replace('/[^\x20-\x7E]/', '', (string) preg_replace('/\p{M}/u', '', (string) Normalizer::normalize($text, Normalizer::FORM_D)));

        return mb_trim(substr($ascii, 0, $length));
    }

    private static function crc(string $payload): string
    {
        $crc = 0xFFFF;

        foreach (unpack('C*', $payload) ?: [] as $byte) {
            $crc ^= $byte << 8;

            for ($bit = 0; $bit < 8; $bit++) {
                $crc = (($crc & 0x8000) === 0 ? $crc << 1 : ($crc << 1) ^ 0x1021) & 0xFFFF;
            }
        }

        return strtoupper(str_pad(dechex($crc), 4, '0', STR_PAD_LEFT));
    }
}
