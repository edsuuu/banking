<?php

declare(strict_types=1);

namespace App\Services\Wallet\Operations;

use App\Domain\Ledger\Posting;
use App\Exceptions\Wallet\WalletException;
use App\Models\LedgerTransaction;
use App\Services\Ledger\LedgerService;

final readonly class RefundService
{
    private const array REFUNDABLE_KINDS = ['deposit', 'transfer'];

    public function __construct(private LedgerService $ledger) {}

    /**
     * Desfaz um lançamento com outro, de pernas trocadas. Só vale para o que não tem registro próprio:
     * saque e retenção guardam estado e são desfeitos pelo serviço deles.
     *
     * @throws WalletException
     */
    public function refund(LedgerTransaction $original, string $reason): LedgerTransaction
    {
        if (! in_array($original->kind, self::REFUNDABLE_KINDS, true)) {
            throw new WalletException('Esse lançamento não aceita estorno.');
        }

        $posting = new Posting;

        foreach ($original->entries()->with('account')->get() as $entry) {
            $posting = $entry->amount_cents > 0
                ? $posting->debit($entry->account->code, $entry->amount_cents, $reason)
                : $posting->credit($entry->account->code, abs($entry->amount_cents), $reason);
        }

        return $this->ledger->post("refund:{$original->id}", 'refund', $posting, [], $original->id);
    }
}
