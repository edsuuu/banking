<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Domain\Blocks\BlockStatus;
use App\Domain\Blocks\BlockType;
use App\Domain\Fraud\ReviewStatus;
use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\AccountBlock;
use App\Models\FraudReview;
use App\Models\PixMedCase;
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
     * Só o que a pessoa pode ler: a nota interna e o nome do operador não saem daqui. Com mais de um bloqueio, o que
     * parou e o que continua são os do mais forte, para um aviso não desmentir o outro.
     *
     * @return array{items: list<array{id: int, type: string, since: string, reason: string, amount: string|null, held: string, pending: string|null, contest: array{payer: string, amount: string, paidOn: string, answerBy: string, receiptUrl: string}|null}>, stops: string, keeps: string}|null
     */
    private function blockNotice(Wallet $wallet): ?array
    {
        $blocks = AccountBlock::query()->where('wallet_id', $wallet->id)->where('status', BlockStatus::Active)->oldest('id')->get();
        $effects = $blocks->map(fn (AccountBlock $block): BlockType => $block->effect());
        // Os casos do enum vão do mais forte para o mais fraco.
        $strongest = array_find(BlockType::cases(), fn (BlockType $type): bool => $effects->contains($type));

        if (is_null($strongest)) {
            return null;
        }

        $contests = PixMedCase::query()->with('payment')->whereIn('account_block_id', $blocks->modelKeys())->get()->keyBy('account_block_id');

        return [
            'items' => array_values($blocks->map(fn (AccountBlock $block): array => [
                'id' => $block->id,
                'type' => $block->type->label(),
                'since' => $block->created_at->format('d/m/Y'),
                'reason' => $block->publicReason(),
                'amount' => is_null($block->amount_cents) ? null : Money::label($block->amount_cents),
                'held' => Money::label($block->heldCents()),
                'pending' => $block->pending_cents > 0 ? Money::label($block->pending_cents) : null,
                'contest' => $this->contest($contests->get($block->id)),
            ])->all()),
            'stops' => $strongest->stops(),
            'keeps' => $strongest->keeps(),
        ];
    }

    /**
     * Quem recebeu sabe qual Pix e até quando, e nada do caso: nem o protocolo, nem o relato, nem quem analisa.
     *
     * @return array{payer: string, amount: string, paidOn: string, answerBy: string, receiptUrl: string}|null
     */
    private function contest(?PixMedCase $case): ?array
    {
        return is_null($case) ? null : [
            'payer' => $case->payment->payer_name,
            'amount' => Money::label($case->payment->amount_cents),
            'paidOn' => $case->payment->created_at->format('d/m/Y'),
            'answerBy' => $case->analysis_due_on->format('d/m/Y'),
            'receiptUrl' => route('receipt.show', $case->payment->ledger_transaction_id),
        ];
    }

    /**
     * Sem regra nem pontos: quem estivesse testando a triagem aprenderia com eles.
     *
     * @return list<array{id: int, operation: string, amount: string, answerBy: string|null}>
     */
    private function underReview(Wallet $wallet): array
    {
        return array_values(FraudReview::query()->where('wallet_id', $wallet->id)->where('status', ReviewStatus::Pending)->oldest('id')->get()
            ->map(fn (FraudReview $review): array => [
                'id' => $review->id,
                'operation' => $review->operation->label(),
                'amount' => Money::label($review->amount_cents),
                'answerBy' => $review->expires_on?->format('d/m/Y'),
            ])->all());
    }

    /**
     * @return array<string, string>
     */
    private function heldParts(Wallet $wallet, WalletService $walletService): array
    {
        $cents = array_filter($walletService->getHeldByReason($wallet));
        $labels = ['withdrawals' => 'saques', 'bids' => 'lances', 'blocks' => 'bloqueios', 'reviews' => 'em conferência', 'others' => 'outros'];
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
            'blockNotice' => $this->blockNotice($wallet),
            'reviews' => $this->underReview($wallet),
            'pending' => Money::label($walletService->getPendingBalance($wallet)),
            'entries' => $walletService->getTransactionHistory($wallet, perPage: 6)->items(),
        ]);
    }
}
