<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Ledger;

use App\Domain\Ledger\Posting;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Services\Ledger\LedgerService;
use Tests\Corrida\Scenario;

final readonly class TransferOnce implements Scenario
{
    public function __construct(private LedgerService $ledger) {}

    /**
     * Cada processo usa a chave e o valor da sua posição nas listas, em rodízio.
     *
     * @param  array{keys: list<string>, cents: list<int>, from: string, to: string}  $arguments
     * @return array{outcome: string, transaction?: int}
     */
    public function run(int $index, array $arguments): array
    {
        $cents = $arguments['cents'][$index % count($arguments['cents'])];

        try {
            $transaction = $this->ledger->post($arguments['keys'][$index % count($arguments['keys'])], 'transfer_out', (new Posting)
                ->debit($arguments['from'], $cents, 'Transferência enviada')
                ->credit($arguments['to'], $cents, 'Transferência recebida'));
        } catch (InsufficientBalanceException) {
            return ['outcome' => 'sem saldo'];
        } catch (IdempotencyConflictException) {
            return ['outcome' => 'chave de outro pedido'];
        }

        return [
            'outcome' => $transaction->wasRecentlyCreated ? 'feita' : 'repetida',
            'transaction' => $transaction->id,
        ];
    }
}
