<?php

declare(strict_types=1);

namespace App\Domain\Consortium;

final class BidRanking
{
    /**
     * A cota do maior lance. No empate vale quem veio antes na ordem do sorteio; quem não está na ordem não concorre.
     *
     * @param  array<int, int>  $centsByQuota
     * @param  list<int>  $order
     */
    public static function best(array $centsByQuota, array $order): ?int
    {
        $best = null;

        foreach ($order as $number) {
            if (isset($centsByQuota[$number]) && (is_null($best) || $centsByQuota[$number] > $centsByQuota[$best])) {
                $best = $number;
            }
        }

        return $best;
    }
}
