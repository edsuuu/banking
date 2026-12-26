<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Domain\Blocks\BlockStatus;
use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\AccountBlock;
use App\Models\Wallet;
use App\Services\Wallet\WalletService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

final class Index extends Component
{
    use MovesMoney;

    #[On('balance-changed')]
    public function refreshBalance(): void {}

    /**
     * Só o que a pessoa pode ler: a nota interna e o nome do operador não saem daqui.
     *
     * @return list<array{id: int, type: string, since: string, reason: string, stops: string, keeps: string, amount: string|null, held: string, pending: string|null}>
     */
    private function blocks(Wallet $wallet): array
    {
        return array_values(AccountBlock::query()
            ->where('wallet_id', $wallet->id)
            ->where('status', BlockStatus::Active)
            ->oldest('id')
            ->get()
            ->map(fn (AccountBlock $block): array => [
                'id' => $block->id,
                'type' => $block->type->label(),
                'since' => $block->created_at->format('d/m/Y'),
                'reason' => $block->publicReason(),
                'stops' => $block->type->stops(),
                'keeps' => $block->type->keeps(),
                'amount' => is_null($block->amount_cents) ? null : Money::label($block->amount_cents),
                'held' => Money::label($block->heldCents()),
                'pending' => $block->pending_cents > 0 ? Money::label($block->pending_cents) : null,
            ])
            ->all());
    }

    /**
     * @return array<string, string>
     */
    private function heldParts(Wallet $wallet, WalletService $walletService): array
    {
        $cents = array_filter($walletService->getHeldByReason($wallet));
        $labels = ['withdrawals' => 'saques', 'bids' => 'lances', 'blocks' => 'bloqueios', 'others' => 'outros'];
        $parts = [];

        foreach ($cents as $reason => $value) {
            $parts[$labels[$reason]] = Money::label($value);
        }

        return $parts;
    }

    public function render(WalletService $walletService): View
    {
        $wallet = $this->account();

        return view('livewire.account.index', [
            'wallet' => $wallet,
            'holderName' => $wallet->business->holderName(),
            'availableCents' => $walletService->getAvailableBalance($wallet),
            'available' => Money::label($walletService->getAvailableBalance($wallet)),
            'held' => Money::label($walletService->getHeldBalance($wallet)),
            'heldParts' => $this->heldParts($wallet, $walletService),
            'blocks' => $this->blocks($wallet),
            'pending' => Money::label($walletService->getPendingBalance($wallet)),
            'entries' => $walletService->getTransactionHistory($wallet, perPage: 6)->items(),
        ]);
    }
}
