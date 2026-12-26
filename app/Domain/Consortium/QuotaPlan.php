<?php

declare(strict_types=1);

namespace App\Domain\Consortium;

use App\Domain\Ledger\Posting;
use App\Domain\Loans\Rate;
use InvalidArgumentException;

final class QuotaPlan
{
    /**
     * Cada parte é dividida sozinha pelas parcelas, e o centavo que sobra vai para a última. Assim toda cota que
     * paga tudo põe no fundo comum exatamente uma carta, tenha entrado no começo ou com o grupo andando.
     *
     * @return non-empty-list<array{fund_cents: int, reserve_cents: int, fee_cents: int}>
     *
     * @throws InvalidArgumentException
     */
    public static function installments(int $creditCents, int $adminFeePpm, int $reservePpm, int $count): array
    {
        if ($creditCents < $count || $count < 1 || $adminFeePpm < 0 || $reservePpm < 0) {
            throw new InvalidArgumentException('O plano da cota precisa de crédito, de ao menos uma parcela e de taxas que não sejam negativas.');
        }

        $totals = ['fund_cents' => $creditCents, 'reserve_cents' => Rate::of($creditCents, $reservePpm), 'fee_cents' => Rate::of($creditCents, $adminFeePpm)];
        $regular = array_map(fn (int $cents): int => intdiv($cents, $count), $totals);
        $last = array_map(fn (int $cents): int => $cents - intdiv($cents, $count) * ($count - 1), $totals);

        return [...array_fill(0, $count - 1, $regular), $last];
    }

    /**
     * O dinheiro da parcela sai da conta ou do lance retido e se reparte sempre do mesmo jeito.
     *
     * @param  array{fund_cents: int, reserve_cents: int, fee_cents: int}  $parts
     *
     * @throws InvalidArgumentException
     */
    public static function payment(string $payerCode, int $groupId, array $parts, string $memo): Posting
    {
        $posting = (new Posting)->debit($payerCode, array_sum($parts), $memo);
        $accounts = ["consortium_fund:{$groupId}" => $parts['fund_cents'], "consortium_reserve:{$groupId}" => $parts['reserve_cents'], 'admin_fee_income' => $parts['fee_cents']];

        foreach (array_filter($accounts) as $code => $cents) {
            $posting = $posting->credit($code, $cents, $memo);
        }

        return $posting;
    }
}
