<?php

declare(strict_types=1);

namespace App\Domain\Consortium;

final class AssemblyDraw
{
    /**
     * Ordem crescente do SHA-256 de "semente:cota". Quem tiver a semente refaz o sorteio em qualquer linguagem.
     *
     * @param  list<int>  $quotaNumbers
     * @return list<int>
     */
    public static function order(string $seed, array $quotaNumbers): array
    {
        $hashes = [];

        foreach ($quotaNumbers as $number) {
            $hashes[$number] = hash('sha256', "{$seed}:{$number}");
        }

        asort($hashes, SORT_STRING);

        return array_keys($hashes);
    }
}
