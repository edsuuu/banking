<?php

declare(strict_types=1);

namespace App\Domain\Accounts;

/**
 * Forma única de gravar o documento e o celular do titular. O banco compara texto: sem ela, o mesmo CPF com e
 * sem pontuação são duas pessoas. O que não tem o tamanho certo volta sem máscara, e a validação recusa.
 */
final class HolderFormat
{
    /**
     * CPF com 11 caracteres ou CNPJ com 14, que pode ter letras.
     */
    public static function document(string $input): string
    {
        return (string) preg_replace(
            ['/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '/^(\w{2})(\w{3})(\w{3})(\w{4})(\d{2})$/'],
            ['$1.$2.$3-$4', '$1.$2.$3/$4-$5'],
            (string) preg_replace('/[^0-9A-Z]/', '', mb_strtoupper($input)),
        );
    }

    /**
     * CNPJ é público. O CPF aparece só com o meio.
     */
    public static function maskedDocument(string $document): string
    {
        return (string) preg_replace('/^\d{3}\.(\d{3}\.\d{3})-\d{2}$/', '***.$1-**', $document);
    }

    public static function phone(string $input): string
    {
        return (string) preg_replace('/^(\d{2})(\d{4,5})(\d{4})$/', '($1) $2-$3', (string) preg_replace('/\D/', '', $input));
    }
}
