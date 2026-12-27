<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Cards;

use App\Domain\Access\UserRole;
use App\Domain\Cards\DeclineReason;
use App\Domain\Cards\DisputeReason;
use App\Exceptions\Cards\CardException;
use App\Models\Card;
use App\Models\CardDispute;
use App\Models\CardInvoice;
use App\Models\CardPurchase;
use App\Models\User;
use App\Services\Bank\RecentConfirmation;
use App\Services\Cards\CardDisputeService;
use App\Services\Cards\CardInvoiceService;
use App\Services\Cards\CardPurchaseService;
use App\Services\Cards\CardRefundService;
use RuntimeException;
use Tests\Corrida\Scenario;

/**
 * Cada processo faz a operação da posição dele, todos no mesmo cartão.
 */
final readonly class UseCard implements Scenario
{
    public function __construct(
        private CardPurchaseService $purchases,
        private CardRefundService $refunds,
        private CardInvoiceService $invoices,
        private CardDisputeService $disputes,
    ) {}

    /**
     * @param  array{operations: list<string>, target_id: int, cents?: int, keys?: list<string>}  $arguments
     * @return array{outcome: string, id?: int}
     */
    public function run(int $index, array $arguments): array
    {
        $operation = $arguments['operations'][$index % count($arguments['operations'])];

        try {
            return $this->perform($operation, $arguments['target_id'], $arguments['cents'] ?? 0, $arguments['keys'][$index] ?? '');
        } catch (CardException) {
            return ['outcome' => "{$operation} recusado"];
        }
    }

    /**
     * @return array{outcome: string, id?: int}
     */
    private function perform(string $operation, int $targetId, int $cents, string $key): array
    {
        return match ($operation) {
            'comprar' => $this->buy($targetId, $cents, $key),
            'comprar e contestar' => $this->buyAndContest($targetId, $cents, $key),
            'confirmar' => ['outcome' => 'confirmar', 'id' => $this->purchases->capture(CardPurchase::query()->findOrFail($targetId))->id],
            'cancelar' => ['outcome' => 'cancelar', 'id' => $this->purchases->cancel(CardPurchase::query()->findOrFail($targetId))->id],
            'cliente cancela' => ['outcome' => 'cliente cancela', 'id' => $this->purchases->cancel(CardPurchase::query()->findOrFail($targetId), $this->holder())->id],
            'estornar' => ['outcome' => 'estornar', 'id' => $this->refunds->refund(CardPurchase::query()->findOrFail($targetId), $cents, $key)->id],
            'pagar' => ['outcome' => 'pagar', 'id' => $this->invoices->pay(CardInvoice::query()->findOrFail($targetId), $this->confirmation())->id],
            'receber' => ['outcome' => 'receber', 'id' => $this->invoices->receiveCredit(Card::query()->findOrFail($targetId), $key)->id],
            'contestar' => ['outcome' => 'contestar', 'id' => $this->disputes->open(CardPurchase::query()->findOrFail($targetId), DisputeReason::NotReceived, $cents, '', $this->holder())->id],
            'a favor', 'contra', 'vencer' => $this->decide($operation, CardDispute::query()->findOrFail($targetId)),
            default => throw new RuntimeException("Operação desconhecida: {$operation}."),
        };
    }

    /**
     * @return array{outcome: string}
     */
    private function decide(string $operation, CardDispute $dispute): array
    {
        $operator = User::query()->where('role', UserRole::Operator)->firstOrFail();

        match ($operation) {
            'a favor' => $this->disputes->accept($dispute, 'Loja não provou a entrega', $operator, $this->confirmation()),
            'contra' => $this->disputes->reject($dispute, 'Loja provou a entrega', $operator, $this->confirmation()),
            default => $this->disputes->expire($dispute),
        };

        return ['outcome' => $operation];
    }

    private function holder(): User
    {
        return User::query()->oldest('id')->firstOrFail();
    }

    private function confirmation(): RecentConfirmation
    {
        return RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('Confirmação vencida.');
    }

    /**
     * @return array{outcome: string, id: int}
     */
    private function buy(int $cardId, int $cents, string $key): array
    {
        $purchase = $this->purchases->authorize(Card::query()->findOrFail($cardId), 'Mercado da Vila', $cents, 1, $key);

        return ['outcome' => $purchase->decline_reason === DeclineReason::Limit ? 'sem limite' : $purchase->status->value, 'id' => $purchase->id];
    }

    /**
     * @return array{outcome: string, id: int}
     */
    private function buyAndContest(int $cardId, int $cents, string $key): array
    {
        $bought = $this->buy($cardId, $cents, $key);

        if ($bought['outcome'] === 'sem limite') {
            return $bought;
        }

        $purchase = $this->purchases->capture(CardPurchase::query()->findOrFail($bought['id']));

        return ['outcome' => 'contestada', 'id' => $this->disputes->open($purchase, DisputeReason::NotReceived, $cents, '', $this->holder())->id];
    }
}
