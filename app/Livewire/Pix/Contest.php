<?php

declare(strict_types=1);

namespace App\Livewire\Pix;

use App\Domain\Money;
use App\Domain\Pix\MedSituation;
use App\Domain\Pix\MedStatus;
use App\Livewire\Concerns\MovesMoney;
use App\Models\PixMedCase;
use App\Models\PixPayment;
use App\Models\User;
use App\Services\Pix\PixMedService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Contest extends Component
{
    use MovesMoney;

    #[Locked]
    public int $paymentId = 0;

    #[Locked]
    public string $step = 'situation';

    public string $situation = '';

    public string $description = '';

    public function mount(string|int $payment): void
    {
        $this->paymentId = (int) $payment;
    }

    public function choose(): void
    {
        $this->validate(['situation' => ['required', Rule::enum(MedSituation::class)]], ['situation' => 'Escolha o que aconteceu.']);
        $this->step = 'story';
    }

    public function review(): void
    {
        if ($this->step !== 'story') {
            return;
        }

        $this->validate($this->rules(), ['description.required' => 'Conte o que aconteceu.', 'description.max' => 'O relato vai até :max caracteres.']);
        $this->step = 'review';
    }

    public function back(): void
    {
        $this->step = $this->step === 'review' ? 'story' : 'situation';
    }

    public function open(PixMedService $contests): void
    {
        if ($this->step !== 'review') {
            return;
        }

        $this->validate($this->rules());
        $this->limitActions('case');
        $this->moveMoney('case', fn (): PixMedCase => $contests->open($this->account(), $this->payment(), MedSituation::from($this->situation), $this->description, $this->user()));
    }

    public function giveUp(PixMedService $contests): void
    {
        $this->limitActions('case');
        $case = $this->contested() ?? abort(404);

        $this->moveMoney('case', fn () => $contests->cancel($this->account(), $case, $this->user()));
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function rules(): array
    {
        return [
            'situation' => ['required', Rule::enum(MedSituation::class)],
            'description' => [$this->situation === MedSituation::Other->value ? 'required' : 'nullable', 'string', 'max:'.config('pix.contest.description_max')],
        ];
    }

    private function payment(): PixPayment
    {
        return PixPayment::query()->with('transaction')->where('payer_wallet_id', $this->account()->id)->findOrFail($this->paymentId);
    }

    private function contested(): ?PixMedCase
    {
        return PixMedCase::query()->where('payer_wallet_id', $this->account()->id)->where('pix_payment_id', $this->paymentId)->first();
    }

    private function user(): User
    {
        return Auth::user() ?? abort(404);
    }

    public function render(PixMedService $contests): View
    {
        $payment = $this->payment();
        $case = $this->contested();

        return view('livewire.pix.contest', [
            'stepNumber' => match (true) {
                ! is_null($case) => 4,
                $this->step === 'review' => 3,
                $this->step === 'story' => 2,
                default => 1,
            },
            'pix' => [
                'amount' => Money::label($payment->amount_cents),
                'receiver' => $payment->receiver_name,
                'document' => $payment->receiver_document,
                'paidOn' => $payment->created_at->format('d/m/Y \à\s H:i'),
                'endToEndId' => $payment->end_to_end_id,
                'receiptUrl' => route('receipt.show', $payment->ledger_transaction_id),
            ],
            'contestable' => Money::label($payment->refundableCents()),
            'refusal' => is_null($case) ? $contests->refusal($this->account(), $payment) : null,
            'situations' => MedSituation::cases(),
            'chosen' => MedSituation::tryFrom($this->situation)?->label(),
            'case' => is_null($case) ? null : [
                'protocol' => $case->protocol,
                'status' => $case->status->label(),
                'explanation' => $case->status->explanation(),
                'isOpen' => $case->status === MedStatus::Analysing,
                'openedAt' => $case->created_at->format('d/m/Y \à\s H:i'),
                'answerBy' => $case->analysis_due_on->format('d/m/Y'),
                'requested' => Money::label($case->requested_cents),
                'refunded' => $case->refunded_cents > 0 ? Money::label($case->refunded_cents) : null,
                'situation' => $case->situation->label(),
                'description' => $case->description,
            ],
        ]);
    }
}
