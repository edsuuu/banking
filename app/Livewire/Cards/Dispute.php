<?php

declare(strict_types=1);

namespace App\Livewire\Cards;

use App\Domain\Cards\DisputeReason;
use App\Domain\Cards\DisputeStatus;
use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\CardDispute;
use App\Models\CardPurchase;
use App\Services\Bank\BusinessDate;
use App\Services\Cards\CardDisputeService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Dispute extends Component
{
    use MovesMoney;

    #[Locked]
    public int $purchaseId = 0;

    #[Locked]
    public string $step = 'reason';

    public string $reason = '';

    public string $amount = '';

    public string $description = '';

    public function mount(string|int $purchase): void
    {
        $this->purchaseId = (int) $purchase;
        $this->amount = Money::digits($this->purchase()->refundableCents());
    }

    public function choose(): void
    {
        $this->validate(['reason' => ['required', Rule::enum(DisputeReason::class)]], ['reason' => 'Escolha o motivo.']);
        $this->step = 'story';
    }

    public function review(): void
    {
        if ($this->step !== 'story') {
            return;
        }

        $this->validated();
        $this->step = 'review';
    }

    public function back(): void
    {
        $this->step = $this->step === 'review' ? 'story' : 'reason';
    }

    public function open(CardDisputeService $disputes): void
    {
        if ($this->step !== 'review') {
            return;
        }

        $cents = $this->validated();
        $this->limitActions('case');
        $this->moveMoney('case', fn (): CardDispute => $disputes->open($this->purchase(), DisputeReason::from($this->reason), $cents, $this->description, Auth::user() ?? abort(404)));
    }

    /**
     * @throws ValidationException
     */
    private function validated(): int
    {
        $this->validate([
            'reason' => ['required', Rule::enum(DisputeReason::class)],
            'description' => ['nullable', 'string', 'max:'.config('cards.dispute.description_max')],
        ], ['description.max' => 'O relato vai até :max caracteres.']);
        $cents = $this->cents('amount');
        $remaining = $this->purchase()->refundableCents();

        if ($cents > $remaining) {
            throw ValidationException::withMessages(['amount' => 'O valor passa do que resta desta compra, '.Money::label($remaining).'.']);
        }

        return $cents;
    }

    private function purchase(): CardPurchase
    {
        return CardPurchase::query()->with('dispute')->whereRelation('card', 'wallet_id', $this->account()->id)->findOrFail($this->purchaseId);
    }

    public function render(CardDisputeService $disputes, BusinessDate $businessDate): View
    {
        $purchase = $this->purchase();
        $dispute = $purchase->dispute;
        $returnedCents = $purchase->returned_cents - ($dispute?->status === DisputeStatus::Open ? $dispute->amount_cents : 0);

        return view('livewire.cards.dispute', [
            'stepNumber' => match (true) {
                ! is_null($dispute) => 4,
                $this->step === 'review' => 3,
                $this->step === 'story' => 2,
                default => 1,
            },
            'purchase' => [
                'amount' => Money::label($purchase->amount_cents),
                'merchant' => $purchase->merchant_name,
                'installments' => $purchase->installments > 1 ? "em {$purchase->installments} vezes" : 'à vista',
                'date' => ($purchase->captured_on ?? $purchase->authorized_on)->format('d/m/Y'),
                'last4' => $purchase->card->last4,
                'returned' => $returnedCents > 0 ? Money::label($returnedCents) : null,
                'remaining' => Money::label($purchase->refundableCents()),
            ],
            'refusal' => is_null($dispute) ? $disputes->refusal($purchase) : null,
            'reasons' => DisputeReason::cases(),
            'chosen' => DisputeReason::tryFrom($this->reason)?->label(),
            'answerBy' => $businessDate->today()->addDays(config('cards.dispute.analysis_days'))->format('d/m/Y'),
            'case' => is_null($dispute) ? null : [
                'protocol' => $dispute->protocol,
                'status' => $dispute->status->label(),
                'explanation' => $dispute->status->explanation(),
                'isOpen' => $dispute->status === DisputeStatus::Open,
                'openedAt' => $dispute->created_at->format('d/m/Y \à\s H:i'),
                'answerBy' => $dispute->due_on->format('d/m/Y'),
                'amount' => Money::label($dispute->amount_cents),
                'reason' => $dispute->reason->label(),
                'description' => $dispute->description,
            ],
        ]);
    }
}
