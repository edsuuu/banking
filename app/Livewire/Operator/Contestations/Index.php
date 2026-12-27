<?php

declare(strict_types=1);

namespace App\Livewire\Operator\Contestations;

use App\Domain\Money;
use App\Domain\Pix\MedStatus;
use App\Livewire\Concerns\ActsAsOperator;
use App\Livewire\Operator\DecidesCases;
use App\Models\PixMedCase;
use App\Services\Bank\RecentConfirmation;
use App\Services\Blocks\AccountBlockService;
use App\Services\Pix\PixMedService;
use App\Services\Wallet\WalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;

final class Index extends Component
{
    use ActsAsOperator;
    use DecidesCases;

    public function accept(PixMedService $contests): void
    {
        $this->decide(fn (RecentConfirmation $confirmation) => $contests->accept($this->contested(), $this->note, $this->operator(), $confirmation), 'Contestação aceita. O que estava separado voltou para quem pagou.');
    }

    public function reject(PixMedService $contests): void
    {
        $this->decide(fn (RecentConfirmation $confirmation) => $contests->reject($this->contested(), $this->note, $this->operator(), $confirmation), 'Contestação não aceita. O valor separado foi liberado para quem recebeu.');
    }

    private function contested(): PixMedCase
    {
        return PixMedCase::query()->whereHas('receiver', fn (Builder $wallet): Builder => $wallet->whereNotNull('opened_at'))->findOrFail($this->openId);
    }

    /**
     * Separa o que entrou desde a última captura, para o operador decidir vendo o que dá para devolver agora.
     */
    private function opened(): void
    {
        if (! is_null($this->openId)) {
            app(AccountBlockService::class)->captureMissing($this->contested()->receiver);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(PixMedCase $case, PixMedService $contests, WalletService $wallets): array
    {
        $isDeciding = $case->id === $this->openId && $case->status === MedStatus::Analysing;
        $isOwn = in_array($this->operator()->business_id, [$case->payer->business_id, $case->receiver->business_id], true);
        $heldElsewhereCents = $isDeciding ? $wallets->getHeldBalance($case->receiver) - (int) $case->block?->heldCents() : 0;

        return [
            'id' => $case->id,
            'protocol' => $case->protocol,
            'payer' => $case->payment->payer_name,
            'payerUrl' => route('operator.accounts.show', $case->payer_wallet_id),
            'receiver' => $case->payment->receiver_name,
            'receiverUrl' => route('operator.accounts.show', $case->receiver_wallet_id),
            'paid' => Money::label($case->payment->amount_cents),
            'paidAt' => $case->payment->created_at->format('d/m/Y H:i'),
            'requested' => Money::label($case->requested_cents),
            'held' => Money::label((int) $case->block?->heldCents()),
            'heldElsewhere' => $heldElsewhereCents > 0 ? Money::label($heldElsewhereCents) : null,
            'isWaitingForReview' => $isDeciding && ! $isOwn && $contests->isWaitingForReview($case),
            'situation' => $case->situation->label(),
            'description' => $case->description,
            'openedAt' => $case->created_at->format('d/m/Y H:i'),
            'answerBy' => $case->analysis_due_on->format('d/m/Y'),
            'isPending' => $case->status === MedStatus::Analysing,
            'isOwn' => $isOwn,
        ];
    }

    public function render(PixMedService $contests, WalletService $wallets): View
    {
        // O caso aberto continua na lista quando outro operador decide antes: é nele que a recusa aparece.
        $cases = PixMedCase::query()->with(['payment', 'payer', 'receiver', 'block'])
            ->where('status', MedStatus::Analysing)
            ->when($this->openId, fn (Builder $query, int $openId): Builder => $query->orWhere('id', $openId))
            ->oldest('analysis_due_on')
            ->oldest('id')
            ->paginate(self::PER_PAGE);

        return view('livewire.operator.contestations.index', [
            'cases' => $cases,
            'rows' => array_map(fn (PixMedCase $case): array => $this->row($case, $contests, $wallets), $cases->items()),
        ]);
    }
}
