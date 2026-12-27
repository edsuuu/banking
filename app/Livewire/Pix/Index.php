<?php

declare(strict_types=1);

namespace App\Livewire\Pix;

use App\Domain\Money;
use App\Domain\Pix\BrCode;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixLimitPeriod;
use App\Domain\Pix\PixOrigin;
use App\Livewire\Concerns\AwaitsReview;
use App\Livewire\Concerns\MovesMoney;
use App\Models\PixPayment;
use App\Models\Wallet;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixLimitService;
use App\Services\Pix\PixPaymentService;
use App\Services\Pix\PixRefundService;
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

    private const int LONGEST_CODE = 1000;

    public string $code = '';

    public string $amount = '';

    public string $description = '';

    #[Locked]
    public string $step = 'form';

    #[Locked]
    public string $key = '';

    #[Locked]
    public ?int $registrationId = null;

    #[Locked]
    public bool $isCode = false;

    #[Locked]
    public ?int $codeCents = null;

    #[Locked]
    public ?string $codeText = null;

    #[Locked]
    public ?string $txid = null;

    #[Locked]
    public string $receiverName = '';

    #[Locked]
    public string $receiverDocument = '';

    #[Locked]
    public string $receiverInstitution = '';

    #[Locked]
    public int $reviewedCents = 0;

    #[Locked]
    public ?int $transactionId = null;

    public function find(PixDirectoryService $directory): void
    {
        $wallet = $this->account();
        $this->limitActions('code');
        $this->reset('isCode', 'codeCents', 'codeText', 'txid');
        $key = $this->readDestination();
        $receiver = $directory->find($key);

        if (is_null($receiver)) {
            throw ValidationException::withMessages(['code' => 'Não achamos essa chave. Confira com quem vai receber.']);
        }

        if ($receiver->walletId === $wallet->id) {
            throw ValidationException::withMessages(['code' => 'Essa chave é sua. Informe a chave de outra pessoa.']);
        }

        $this->key = $key->value;
        $this->registrationId = $receiver->registrationId;
        $this->receiverName = $receiver->name;
        $this->receiverDocument = $receiver->document;
        $this->receiverInstitution = $receiver->institution;
        $this->step = 'amount';

        if (! is_null($this->codeCents)) {
            $this->reviewedCents = $this->codeCents;
            $this->step = 'review';
        }
    }

    public function review(WalletService $walletService, PixLimitService $limits, PixDirectoryService $directory): void
    {
        if ($this->step !== 'amount') {
            return;
        }

        $wallet = $this->account();
        $this->limitActions('amount');
        $this->validate(['description' => ['string', 'max:140']]);
        $cents = $this->cents('amount');
        $available = $walletService->getAvailableBalance($wallet);

        if ($cents > $available) {
            throw ValidationException::withMessages(['amount' => 'Saldo insuficiente. Disponível: '.Money::label($available).'.']);
        }

        $receiver = $directory->find(PixKey::fromStored($this->key));

        if (! is_null($receiver)) {
            $this->moveMoney('amount', fn () => $limits->assertFits($wallet, $limits->periodFor($receiver), $cents));
        }

        $this->reviewedCents = $cents;
        $this->step = 'review';
    }

    public function back(): void
    {
        if (in_array($this->step, ['amount', 'review'], true)) {
            $this->step = $this->step === 'review' && is_null($this->codeCents) ? 'amount' : 'form';
        }
    }

    public function confirm(PixPaymentService $payments): void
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

        $this->validate(['description' => ['string', 'max:140']]);

        $payment = $this->sendMoney('amount', fn (): PixPayment => $payments->send(
            $wallet,
            PixKey::fromStored($this->key),
            $this->registrationId,
            $this->reviewedCents,
            $this->isCode ? PixOrigin::Code : PixOrigin::Key,
            $this->operationKey,
            $confirmation,
            $this->sentDescription(),
            $this->txid,
        ));

        $this->transactionId = $payment?->ledger_transaction_id;
        $this->step = is_null($payment) ? 'held' : 'done';
    }

    public function startOver(): void
    {
        $this->resetExcept('operationKey');
        $this->renewKey();
    }

    // No Pix por código quem descreve é quem gerou o código: o pagador não tem campo para isso.
    private function sentDescription(): ?string
    {
        $description = mb_trim($this->description);

        return $this->isCode || $description === '' ? null : $description;
    }

    /**
     * @throws ValidationException
     */
    private function readDestination(): PixKey
    {
        $typed = mb_trim($this->code);

        if ($typed === '') {
            throw ValidationException::withMessages(['code' => 'Informe a chave ou cole o código.']);
        }

        if (strlen($typed) > self::LONGEST_CODE) {
            throw ValidationException::withMessages(['code' => 'Isso é longo demais para uma chave ou um código Pix.']);
        }

        try {
            if (! str_starts_with($typed, '0002')) {
                return PixKey::fromInput($typed);
            }

            $code = BrCode::read($typed);
        } catch (InvalidArgumentException $exception) {
            Log::channel('banking')->info('[INFO] chave ou código Pix recusado', ['user_id' => Auth::id(), 'message' => $exception->getMessage()]);

            throw ValidationException::withMessages(['code' => $exception->getMessage()]);
        }

        $this->isCode = true;
        $this->codeCents = $code->cents;
        $this->codeText = $code->description;
        $this->txid = $code->txid;

        return $code->key;
    }

    /**
     * @return list<array{title: string, name: string, amount: string, date: string, isCredit: bool, refunded: string|null, transactionId: int, refundId: int|null}>
     */
    private function recent(Wallet $wallet, PixPaymentService $payments, PixRefundService $refunds): array
    {
        $lines = [];

        foreach ($payments->recent($wallet) as $payment) {
            $isCredit = $payment->receiver_wallet_id === $wallet->id;

            $lines[] = [
                'title' => $isCredit ? 'Pix recebido de' : 'Pix enviado para',
                'name' => $isCredit ? $payment->payer_name : $payment->receiver_name,
                'amount' => ($isCredit ? '+ ' : '− ').Money::digits($payment->amount_cents),
                'date' => $payment->created_at->format('d/m/Y H:i'),
                'isCredit' => $isCredit,
                'refunded' => $payment->refunded_cents > 0 ? Money::label($payment->refunded_cents) : null,
                'transactionId' => $payment->ledger_transaction_id,
                'refundId' => $isCredit && $refunds->isOpen($payment) ? $payment->id : null,
            ];
        }

        return $lines;
    }

    public function render(WalletService $walletService, PixPaymentService $payments, PixRefundService $refunds, PixLimitService $limits): View
    {
        $wallet = $this->account();
        $available = $walletService->getAvailableBalance($wallet);

        return view('livewire.pix.index', [
            'stepNumber' => match ($this->step) {
                'amount' => 2,
                'review' => 3,
                'done', 'held' => 4,
                default => 1,
            },
            'available' => Money::label($available),
            'availableAfter' => Money::label($available - $this->reviewedCents),
            'reviewedAmount' => Money::label($this->reviewedCents),
            'shownKey' => $this->isCode || $this->key === '' ? null : PixKey::fromStored($this->key)->format(),
            'sentDescription' => $this->sentDescription(),
            'peopleRemaining' => Money::label($limits->remaining($wallet, $limits->isNight() ? PixLimitPeriod::Night : PixLimitPeriod::Day)),
            'peopleUntil' => $limits->periodEnd(),
            'companyRemaining' => Money::label($limits->remaining($wallet, PixLimitPeriod::Business)),
            'recent' => $this->recent($wallet, $payments, $refunds),
        ]);
    }
}
