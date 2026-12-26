<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Loans\BankCalendar;
use App\Domain\Loans\InstallmentStatus;
use App\Events\BusinessDayStarted;
use App\Exceptions\Wallet\WalletException;
use App\Models\LoanInstallment;
use App\Services\Loans\LoanService;
use Illuminate\Support\Facades\Log;

final readonly class LoansDailyRoutine
{
    public function __construct(private LoanService $loans) {}

    /**
     * Do vencimento até o primeiro dia útil, tenta debitar todo dia. Passou dele sem pagamento, a parcela atrasa.
     */
    public function handle(BusinessDayStarted $event): void
    {
        $calendar = new BankCalendar(config('loans.holidays'));

        $due = LoanInstallment::query()->with('loan')
            ->where('status', InstallmentStatus::Open)
            ->where('due_date', '<=', $event->date)
            ->lazyById();

        foreach ($due as $installment) {
            if ($event->date->greaterThan($calendar->onOrAfter($installment->due_date))) {
                $this->loans->markOverdue($installment);

                continue;
            }

            $this->debit($installment);
        }
    }

    private function debit(LoanInstallment $installment): void
    {
        try {
            $this->loans->pay($installment);
        } catch (WalletException $exception) {
            Log::channel('banking')->info('[INFO] débito automático de parcela não feito', [
                'loan_installment_id' => $installment->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
