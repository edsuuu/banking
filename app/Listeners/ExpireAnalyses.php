<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Fraud\ReviewStatus;
use App\Domain\Pix\MedStatus;
use App\Events\BusinessDayOpening;
use App\Exceptions\Wallet\WalletException;
use App\Models\FraudReview;
use App\Models\PixMedCase;
use App\Services\Bank\BusinessDate;
use App\Services\Fraud\FraudReviewService;
use App\Services\Pix\PixMedService;
use Closure;
use Illuminate\Support\Facades\Log;

/**
 * O que o banco não respondeu no prazo devolve o dinheiro, antes dos débitos automáticos do dia. O dia do prazo ainda vale.
 */
final readonly class ExpireAnalyses
{
    public function __construct(private FraudReviewService $reviews, private PixMedService $contests, private BusinessDate $businessDate) {}

    public function handle(BusinessDayOpening $event): void
    {
        $today = $this->businessDate->today();

        foreach (FraudReview::query()->where('status', ReviewStatus::Pending)->where('expires_on', '<', $today)->lazyById() as $review) {
            $this->attempt(fn () => $this->reviews->expire($review), ['fraud_review_id' => $review->id]);
        }

        foreach (PixMedCase::query()->where('status', MedStatus::Analysing)->where('analysis_due_on', '<', $today)->lazyById() as $case) {
            $this->attempt(fn () => $this->contests->expire($case), ['pix_med_case_id' => $case->id]);
        }
    }

    /**
     * @param  array<string, int>  $context
     */
    private function attempt(Closure $expire, array $context): void
    {
        try {
            $expire();
        } catch (WalletException $exception) {
            Log::channel('fraud')->warning('[WARN] análise vencida não foi encerrada', [...$context, 'message' => $exception->getMessage()]);
        }
    }
}
