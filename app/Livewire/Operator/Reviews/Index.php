<?php

declare(strict_types=1);

namespace App\Livewire\Operator\Reviews;

use App\Domain\Fraud\FraudRule;
use App\Domain\Fraud\ReviewStatus;
use App\Domain\Money;
use App\Livewire\Concerns\ActsAsOperator;
use App\Livewire\Operator\DecidesCases;
use App\Models\FraudReview;
use App\Services\Bank\RecentConfirmation;
use App\Services\Fraud\FraudReviewService;
use App\Services\Pix\PixDirectoryService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

final class Index extends Component
{
    use ActsAsOperator;
    use DecidesCases;

    public function approve(FraudReviewService $reviews): void
    {
        $this->decide(fn (RecentConfirmation $confirmation) => $reviews->approve($this->review(), $this->note, $this->operator(), $confirmation), 'Operação aprovada. O dinheiro saiu para o destino do pedido.');
    }

    public function reject(FraudReviewService $reviews): void
    {
        $this->decide(fn (RecentConfirmation $confirmation) => $reviews->reject($this->review(), $this->note, $this->operator(), $confirmation), 'Operação rejeitada. O valor voltou para o saldo da pessoa.');
    }

    private function review(): FraudReview
    {
        return FraudReview::query()->whereHas('wallet', fn (Builder $wallet): Builder => $wallet->whereNotNull('opened_at'))->findOrFail($this->openId);
    }

    private function opened(): void {}

    /**
     * @return array<string, mixed>
     */
    private function row(FraudReview $review, PixDirectoryService $directory): array
    {
        $destination = $review->destination();
        $external = is_null($destination) ? $directory->external((string) ($review->payload['external_key'] ?? '')) : null;
        $businessId = $this->operator()->business_id;

        return [
            'id' => $review->id,
            'holder' => $review->wallet->business->holderName(),
            'number' => $review->wallet->number,
            'accountUrl' => route('operator.accounts.show', $review->wallet_id),
            'operation' => $review->operation->label(),
            'amount' => Money::label($review->amount_cents),
            'score' => $review->score,
            'hits' => array_map(fn (string $rule, string $measured): array => ['label' => FraudRule::tryFrom($rule)?->label() ?? $rule, 'measured' => $measured], array_keys($review->hits), $review->hits),
            'askedAt' => $review->created_at->format('d/m/Y H:i'),
            'answerBy' => $review->expires_on?->format('d/m/Y'),
            'destination' => $destination?->business->holderName() ?? $external->name ?? 'Destino que não existe mais',
            'destinationDetail' => is_null($destination) ? $external?->institution : "Agência {$destination->branch}, conta {$destination->number}",
            'isPending' => $review->status === ReviewStatus::Pending,
            'isOwn' => in_array($businessId, [$review->wallet->business_id, $destination?->business_id], true),
        ];
    }

    public function render(PixDirectoryService $directory): View
    {
        // O caso aberto continua na lista quando outro operador decide antes: é nele que a recusa aparece.
        $reviews = FraudReview::query()->with('wallet.business')
            ->where('status', ReviewStatus::Pending)
            ->when($this->openId, fn (Builder $query, int $openId): Builder => $query->orWhere('id', $openId))
            ->oldest('expires_on')
            ->oldest('id')
            ->paginate(self::PER_PAGE);

        return view('livewire.operator.reviews.index', [
            'reviews' => $reviews,
            'rows' => array_map(fn (FraudReview $review): array => $this->row($review, $directory), $reviews->items()),
        ]);
    }
}
