<?php

declare(strict_types=1);

namespace App\Livewire\Transfer;

use App\Domain\Accounts\AccountNumber;
use App\Domain\Money;
use App\Livewire\Concerns\AwaitsReview;
use App\Livewire\Concerns\MovesMoney;
use App\Models\Wallet;
use App\Services\Wallet\WalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Index extends Component
{
    use AwaitsReview;
    use MovesMoney;

    public string $branch = AccountNumber::BRANCH;

    public string $number = '';

    public string $amount = '';

    #[Locked]
    public string $step = 'form';

    #[Locked]
    public ?int $destinationId = null;

    #[Locked]
    public int $reviewedCents = 0;

    #[Locked]
    public ?int $transactionId = null;

    public function review(WalletService $walletService): void
    {
        $wallet = $this->account();
        $this->limitActions('number');

        $destination = $this->destination();

        if ($destination->is($wallet)) {
            throw ValidationException::withMessages(['number' => 'Essa é a sua própria conta. Informe a conta de outra pessoa.']);
        }

        $cents = $this->cents('amount');
        $available = $walletService->getAvailableBalance($wallet);

        if ($cents > $available) {
            throw ValidationException::withMessages(['amount' => 'Saldo insuficiente. Disponível: '.(new Money($available))->format().'.']);
        }

        $this->destinationId = $destination->id;
        $this->reviewedCents = $cents;
        $this->step = 'review';
    }

    public function back(): void
    {
        if ($this->step === 'review') {
            $this->step = 'form';
        }
    }

    public function confirm(WalletService $walletService): void
    {
        if ($this->step !== 'review') {
            return;
        }

        $wallet = $this->account();
        $this->limitActions('amount');
        $confirmation = $this->confirmation();

        if (is_null($confirmation)) {
            return;
        }

        $destination = Wallet::query()->findOrFail($this->destinationId);

        $transaction = $this->sendMoney('amount', fn () => $walletService->transfer($wallet, $destination, $this->reviewedCents, $this->operationKey, $confirmation));

        $this->transactionId = $transaction?->id;
        $this->step = is_null($transaction) ? 'held' : 'done';
    }

    public function startOver(): void
    {
        $this->reset('number', 'amount', 'step', 'destinationId', 'reviewedCents', 'transactionId', 'answerBy');
        $this->renewKey();
    }

    /**
     * @throws ValidationException
     */
    private function destination(): Wallet
    {
        try {
            $number = AccountNumber::fromInput($this->number)->format();
        } catch (InvalidArgumentException $exception) {
            Log::channel('banking')->info('[INFO] número de conta recusado', ['user_id' => Auth::id(), 'message' => $exception->getMessage()]);

            throw ValidationException::withMessages(['number' => $exception->getMessage()]);
        }

        return Wallet::query()->where('branch', mb_trim($this->branch))->where('number', $number)->whereNotNull('opened_at')->first()
            ?? throw ValidationException::withMessages(['number' => 'Não achamos essa conta. Confira a agência e o número.']);
    }

    public function render(WalletService $walletService): View
    {
        $wallet = $this->account();
        $available = $walletService->getAvailableBalance($wallet);
        $destination = is_null($this->destinationId) ? null : Wallet::query()->find($this->destinationId);

        return view('livewire.transfer.index', [
            'stepNumber' => match ($this->step) {
                'review' => 2,
                'done', 'held' => 3,
                default => 1,
            },
            'holderName' => $wallet->business->holderName(),
            'holderAccount' => "Agência {$wallet->branch}, conta {$wallet->number}",
            'availableCents' => $available,
            'available' => Money::label($available),
            'availableAfter' => Money::label($available - $this->reviewedCents),
            'destinationName' => $destination?->business->holderName(),
            'destinationAccount' => is_null($destination) ? null : "Agência {$destination->branch}, conta {$destination->number}",
            'reviewedAmount' => Money::label($this->reviewedCents),
            'postedAmount' => Money::digits($this->reviewedCents),
        ]);
    }
}
