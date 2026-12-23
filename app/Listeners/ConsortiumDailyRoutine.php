<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\BusinessDayStarted;
use App\Exceptions\Wallet\WalletException;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumInstallment;
use App\Services\Consortium\AssemblyService;
use App\Services\Consortium\ConsortiumService;
use Illuminate\Support\Facades\Log;

final readonly class ConsortiumDailyRoutine
{
    public function __construct(private ConsortiumService $consortium, private AssemblyService $assemblies) {}

    /**
     * No vencimento, debita a parcela uma vez. No dia seguinte, faz a assembleia. Parcela atrasada espera a pessoa
     * pagar, porque é ela que escolhe o que quitar primeiro.
     */
    public function handle(BusinessDayStarted $event): void
    {
        foreach (ConsortiumGroup::query()->whereNull('closed_on')->lazyById() as $group) {
            $this->assemblies->hold($group);
        }

        $due = ConsortiumInstallment::query()->with('quota')
            ->where('due_date', $event->date)
            ->whereNull('ledger_transaction_id')
            ->lazyById();

        foreach ($due as $installment) {
            $this->debit($installment);
        }
    }

    private function debit(ConsortiumInstallment $installment): void
    {
        try {
            $this->consortium->pay($installment);
        } catch (WalletException $exception) {
            Log::channel('banking')->info('[INFO] débito automático de parcela de consórcio não feito', [
                'consortium_installment_id' => $installment->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
