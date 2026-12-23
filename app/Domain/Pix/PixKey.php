<?php

declare(strict_types=1);

namespace App\Domain\Pix;

use App\Domain\Accounts\HolderFormat;
use InvalidArgumentException;
use LaravelLegends\PtBrValidator\Rules\Cnpj;
use LaravelLegends\PtBrValidator\Rules\Cpf;

final readonly class PixKey
{
    private const int MAX_LENGTH = 77;

    private const string BRAZILIAN_PHONE = '/^(1[1-9]|2[12478]|3[1-578]|4[1-9]|5[1345]|6[1-9]|7[134579]|8[1-9]|9[1-9])(9\d{8}|[2-5]\d{7})$/D';

    private function __construct(public PixKeyType $type, public string $value) {}

    /**
     * Lê a chave na forma do diretório, que é também a do copia e cola: só ali 11 números são sempre um CPF.
     *
     * @throws InvalidArgumentException
     */
    public static function fromStored(string $value): self
    {
        $type = match (true) {
            preg_match('/^\+[1-9]\d{1,14}$/D', $value) === 1 => PixKeyType::Phone,
            preg_match('/^\d{11}$/D', $value) === 1 => PixKeyType::Cpf,
            preg_match('/^[A-Z0-9]{12}\d{2}$/D', $value) === 1 => PixKeyType::Cnpj,
            preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $value) === 1 => PixKeyType::Random,
            mb_strlen($value) <= self::MAX_LENGTH && preg_match('/^[^\s@A-Z]+@[^\s@A-Z]+\.[^\s@A-Z]+$/Du', $value) === 1 => PixKeyType::Email,
            default => throw new InvalidArgumentException('Isso não parece uma chave Pix. Use CPF, CNPJ, e-mail, celular com DDD ou chave aleatória.'),
        };

        return new self($type, $value);
    }

    /**
     * Lê o que a pessoa digita. Um número que serve como CPF e como celular é recusado: escolher por ela mandaria
     * o dinheiro para quem ela não pensou.
     *
     * @throws InvalidArgumentException
     */
    public static function fromInput(string $input): self
    {
        $text = mb_trim($input);

        if (str_contains($text, '@') || preg_match('/^[0-9a-f-]{36}$/Di', $text) === 1) {
            return self::fromStored(mb_strtolower($text));
        }

        $compact = (string) preg_replace('/[\s().\/-]/u', '', mb_strtoupper($text));

        if (str_starts_with($compact, '+')) {
            return self::fromStored($compact);
        }

        $isPhone = preg_match(self::BRAZILIAN_PHONE, $compact) === 1 && preg_match('/[.\/]/', $text) !== 1;
        $isCpf = strlen($compact) === 11 && ctype_digit($compact) && (new Cpf)->passes('key', $compact);

        if ($isPhone && $isCpf && $compact === $text) {
            throw new InvalidArgumentException('Esse número serve como CPF e como celular. Escreva o CPF com pontos ou o celular com o DDD entre parênteses.');
        }

        if ($isPhone && (! $isCpf || str_contains($text, '('))) {
            return self::fromStored("+55{$compact}");
        }

        $key = self::fromStored($compact);

        if (! $isCpf && ! (new Cnpj)->passes('key', $compact)) {
            throw new InvalidArgumentException("Esse {$key->type->label()} não existe. Confira os números.");
        }

        return $key;
    }

    public function format(): string
    {
        return match ($this->type) {
            PixKeyType::Cpf, PixKeyType::Cnpj => HolderFormat::document($this->value),
            PixKeyType::Phone => str_starts_with($this->value, '+55') ? HolderFormat::phone(substr($this->value, 3)) : $this->value,
            default => $this->value,
        };
    }
}
