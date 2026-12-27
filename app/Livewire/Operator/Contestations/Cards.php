<?php

declare(strict_types=1);

namespace App\Livewire\Operator\Contestations;

use App\Domain\Cards\DisputeStatus;
use App\Domain\Money;
use App\Livewire\Concerns\ActsAsOperator;
use App\Livewire\Operator\DecidesCases;
use App\Models\CardDispute;
use App\Services\Bank\RecentConfirmation;
use App\Services\Cards\CardDisputeService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

final class Cards extends Component
{
    use ActsAsOperator;
    use DecidesCases;

    public function accept(CardDisputeService $disputes): void
    {
        $this->decide(fn (RecentConfirmation $confirmation) => $disputes->accept($this->disputed(), $this->note, $this->operator(), $confirmation), 'Decidida a favor do cliente. O crédito dele virou definitivo e o limite foi liberado.');
    }

    public function reject(CardDisputeService $disputes): void
    {
        $this->decide(fn (RecentConfirmation $confirmation) => $disputes->reject($this->disputed(), $this->note, $this->operator(), $confirmation), 'Decidida contra o cliente. O valor voltou para a fatura aberta dele.');
    }

    private function disputed(): CardDispute
    {
        return CardDispute::query()->whereHas('purchase.card.wallet', fn (Builder $wallet): Builder => $wallet->whereNotNull('opened_at'))->findOrFail($this->openId);
    }

    private function opened(): void {}

    /**
     * @return array<string, mixed>
     */
    private function row(CardDispute $dispute): array
    {
        $purchase = $dispute->purchase;
        $wallet = $purchase->card->wallet;

        return [
            'id' => $dispute->id,
            'protocol' => $dispute->protocol,
            'holder' => $wallet->business->holderName(),
            'holderUrl' => route('operator.accounts.show', $wallet->id),
            'merchant' => $purchase->merchant_name,
            'purchase' => Money::label($purchase->amount_cents).', confirmada em '.$purchase->captured_on?->format('d/m/Y'),
            'amount' => Money::label($dispute->amount_cents),
            'reason' => $dispute->reason->label(),
            'description' => $dispute->description,
            'openedAt' => $dispute->created_at->format('d/m/Y H:i'),
            'answerBy' => $dispute->due_on->format('d/m/Y'),
            'isPending' => $dispute->status === DisputeStatus::Open,
            'isOwn' => $this->operator()->business_id === $wallet->business_id,
        ];
    }

    public function render(): View
    {
        // O caso aberto continua na lista quando outro operador decide antes: é nele que a recusa aparece.
        $disputes = CardDispute::query()->with('purchase.card.wallet.business')
            ->where('status', DisputeStatus::Open)
            ->when($this->openId, fn (Builder $query, int $openId): Builder => $query->orWhere('id', $openId))
            ->oldest('due_on')
            ->oldest('id')
            ->paginate(self::PER_PAGE);

        return view('livewire.operator.contestations.cards', ['disputes' => $disputes, 'rows' => array_map($this->row(...), $disputes->items())]);
    }
}
