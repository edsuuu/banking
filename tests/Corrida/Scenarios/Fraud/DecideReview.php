<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Fraud;

use App\Exceptions\Wallet\WalletException;
use App\Models\FraudReview;
use App\Models\User;
use App\Services\Bank\RecentConfirmation;
use App\Services\Fraud\FraudReviewService;
use Tests\Corrida\Scenario;

/**
 * Operadores aprovando e rejeitando a mesma operação, e a rotina do dia vencendo ela.
 */
final readonly class DecideReview implements Scenario
{
    public function __construct(private FraudReviewService $reviews) {}

    /**
     * @param  array{review: int, operator: int}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        $review = FraudReview::query()->findOrFail($arguments['review']);
        $operator = User::query()->findOrFail($arguments['operator']);
        $confirmation = RecentConfirmation::from(now()->getTimestamp()) ?? throw new WalletException('Confirmação vencida.');

        try {
            match ($index % 3) {
                0 => $this->reviews->approve($review, 'Titular confirmou o envio', $operator, $confirmation),
                1 => $this->reviews->reject($review, 'Titular não reconhece', $operator, $confirmation),
                default => $this->reviews->expire($review),
            };
        } catch (WalletException $exception) {
            return ['outcome' => $exception->getMessage()];
        }

        return ['outcome' => 'decidiu'];
    }
}
