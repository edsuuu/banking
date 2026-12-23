<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Debts\AgreementStatus;
use App\Events\BusinessDayStarted;
use App\Exceptions\Wallet\WalletException;
use App\Models\DebtAgreementInstallment;
use App\Services\Debts\AgreementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

final readonly class DebtsDailyRoutine
{
    public function __construct(private AgreementService $agreements) {}

    /**
     * Do vencimento até o fim da tolerância, tenta debitar todo dia. Passou dela sem pagamento, o acordo quebra.
     */
    public function handle(BusinessDayStarted $event): void
    {
        $due = DebtAgreementInstallment::query()->with('agreement')
            ->whereHas('agreement', fn (Builder $query): Builder => $query->where('status', AgreementStatus::Active))
            ->whereNull('paid_on')
            ->where('due_date', '<=', $event->date)
            ->lazyById();

        foreach ($due as $installment) {
            if ($event->date->greaterThan($installment->agreement->graceUntil($installment->due_date))) {
                $this->agreements->breakWhenOverdue($installment->agreement);

                continue;
            }

            $this->debit($installment);
        }
    }

    private function debit(DebtAgreementInstallment $installment): void
    {
        try {
            $this->agreements->pay($installment);
        } catch (WalletException $exception) {
            Log::channel('banking')->info('[INFO] débito automático de parcela de acordo não feito', [
                'debt_agreement_installment_id' => $installment->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
