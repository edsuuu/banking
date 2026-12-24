<?php

declare(strict_types=1);

namespace App\Livewire\Consortium;

use App\Domain\Consortium\BidStatus;
use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\ConsortiumBid;
use App\Models\ConsortiumInstallment;
use App\Models\ConsortiumQuota;
use App\Services\Bank\BusinessDate;
use App\Services\Consortium\BidService;
use App\Services\Consortium\ConsortiumService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class QuotaShow extends Component
{
    use MovesMoney;
    use PresentsConsortium;

    #[Locked]
    public int $quotaId = 0;

    public string $installments = '1';

    #[Locked]
    public string $message = '';

    #[Locked]
    public ?int $receiptId = null;

    public function mount(string|int $quota): void
    {
        $this->quotaId = (int) $quota;
    }

    /**
     * @throws ValidationException
     */
    public function pay(int $number, ConsortiumService $consortium): void
    {
        $installment = $this->quota()->installments()->where('number', $number)->firstOrFail();
        $this->limitActions("payment.{$number}");

        $transaction = $this->moveMoney("payment.{$number}", fn () => $consortium->pay($installment));

        $this->announce("Parcela {$number} paga.", $transaction->id);
    }

    /**
     * @throws ValidationException
     */
    public function bid(BidService $bids): void
    {
        $quota = $this->quota();
        $this->limitActions('installments');
        $maximum = $this->maximumBid($quota);
        $this->validate(
            ['installments' => ['required', 'integer', "between:1,{$maximum}"]],
            ['installments.*' => "Informe um número de 1 a {$maximum}."],
        );

        $this->moveMoney('installments', fn (): ConsortiumBid => $bids->place($quota, (int) $this->installments, $this->operationKey));

        $this->renewKey();
        $this->announce('Lance retido. Ele espera a próxima assembleia.');
    }

    /**
     * @throws ValidationException
     */
    public function cancelBid(BidService $bids): void
    {
        $bid = $this->quota()->bids()->where('status', BidStatus::Held)->first();
        $this->limitActions('installments');

        if (is_null($bid)) {
            return;
        }

        $this->moveMoney('installments', fn () => $bids->cancel($bid));
        $this->announce('Lance cancelado. O valor voltou para o seu saldo.');
    }

    private function announce(string $message, ?int $receiptId = null): void
    {
        $this->resetErrorBag();
        [$this->message, $this->receiptId] = [$message, $receiptId];
    }

    private function quota(): ConsortiumQuota
    {
        return ConsortiumQuota::query()->where('wallet_id', $this->account()->id)->with(['group', 'installments'])->findOrFail($this->quotaId);
    }

    private function maximumBid(ConsortiumQuota $quota): int
    {
        return max(1, $quota->group->months - $quota->group->nextAssembly());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function payable(ConsortiumQuota $quota, CarbonImmutable $today): array
    {
        if ($quota->group->isClosed()) {
            return [];
        }

        return array_values($quota->installments
            ->filter(fn (ConsortiumInstallment $installment): bool => ! $installment->isPaid() && $installment->number <= $quota->group->nextAssembly())
            ->map(fn (ConsortiumInstallment $installment): array => [
                'number' => $installment->number,
                'dueDate' => $installment->due_date->format('d/m/Y'),
                'isLate' => $installment->isOverdueOn($today),
                'parts' => $this->parts($installment->parts(), $quota->group->credit_cents),
                'total' => Money::label($installment->totalCents()),
                'share' => $this->shareOf($installment->totalCents(), $quota->group->credit_cents),
            ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function offer(ConsortiumQuota $quota, BidService $bids): array
    {
        $maximum = $this->maximumBid($quota);
        $count = filter_var($this->installments, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $maximum]]);

        if ($count === false) {
            return ['maximum' => $maximum, 'amount' => null];
        }

        $offered = $bids->offered($quota, $quota->group->nextAssembly(), $count);
        $cents = $offered->sum(fn (ConsortiumInstallment $installment): int => $installment->totalCents());

        return [
            'maximum' => $maximum,
            'which' => $count === 1 ? "a {$offered->last()?->number}ª" : "da {$offered->last()?->number}ª à {$offered->first()?->number}ª",
            'amount' => Money::label($cents),
            'share' => $this->shareOf($cents, $quota->group->credit_cents),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentBid(ConsortiumBid $bid, int $creditCents): array
    {
        return [
            'id' => $bid->id,
            'assembly' => $bid->assembly_number,
            'count' => $bid->installment_count,
            'amount' => Money::label($bid->amount_cents),
            'share' => $this->shareOf($bid->amount_cents, $creditCents),
            'status' => $bid->status->label(),
            'tone' => $bid->status === BidStatus::Won ? 'ok' : 'info',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(ConsortiumQuota $quota, CarbonImmutable $today): array
    {
        return array_values($quota->installments->map(fn (ConsortiumInstallment $installment): array => [
            'number' => $installment->number,
            'dueDate' => $installment->due_date->format('d/m/Y'),
            'fund' => Money::digits($installment->fund_cents),
            'reserve' => Money::digits($installment->reserve_cents),
            'fee' => Money::digits($installment->fee_cents),
            'total' => Money::digits($installment->totalCents()),
            'paidOn' => $installment->paid_on?->format('d/m/Y'),
            'byBid' => ! is_null($installment->consortium_bid_id),
            'receiptUrl' => is_null($installment->ledger_transaction_id) ? null : route('receipt.show', $installment->ledger_transaction_id),
            'tone' => match (true) {
                $installment->isPaid() => 'ok',
                $installment->isOverdueOn($today) => 'error',
                default => 'info',
            },
            'status' => match (true) {
                $installment->isPaid() => 'Paga',
                $quota->isExcluded() => 'Não paga',
                $installment->isOverdueOn($today) => 'Atrasada',
                default => 'A vencer',
            },
        ])->all());
    }

    public function render(BusinessDate $businessDate, BidService $bids): View
    {
        $quota = $this->quota();
        $group = $quota->group;
        $today = $businessDate->today();
        $payable = $this->payable($quota, $today);
        $allBids = $quota->bids;
        $held = $allBids->firstWhere('status', BidStatus::Held);
        $refusal = $bids->refusal($quota, $group);
        $paid = $quota->installments->filter(fn (ConsortiumInstallment $installment): bool => $installment->isPaid());
        $unpaid = $quota->installments->diff($paid);

        return view('livewire.consortium.quota-show', [
            'quota' => $quota,
            'group' => $group,
            'credit' => Money::label($group->credit_cents),
            'nextAssembly' => $group->isClosed() ? null : $group->assemblyDate($group->nextAssembly())->format('d/m/Y'),
            'isLate' => in_array(true, array_column($payable, 'isLate'), true),
            'payable' => $payable,
            'paidCount' => $paid->count(),
            'installmentCount' => $quota->installments->count(),
            'paidShare' => $this->shareOf((int) $paid->sum('fund_cents'), $group->credit_cents),
            'owed' => Money::label($unpaid->sum(fn (ConsortiumInstallment $installment): int => $installment->totalCents())),
            'refund' => $quota->isExcluded() ? Money::label((int) $quota->refund_cents) : null,
            'reserveShare' => is_null($quota->reserve_share_cents) ? null : Money::label($quota->reserve_share_cents),
            'held' => is_null($held) ? null : $this->presentBid($held, $group->credit_cents),
            'refusal' => $refusal,
            'offer' => is_null($refusal) ? $this->offer($quota, $bids) : null,
            'pastBids' => $allBids->where('status', '!=', BidStatus::Held)->map(fn (ConsortiumBid $bid): array => $this->presentBid($bid, $group->credit_cents))->values()->all(),
            'rows' => $this->rows($quota, $today),
            'hasSimulator' => config('banking.simulator') && ! $group->isClosed(),
        ]);
    }
}
