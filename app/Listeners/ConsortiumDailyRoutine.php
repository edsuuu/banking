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
     * pagar, porque é ela que escolhe o que quitar primeiro. A assembleia recusada fica para a rotina do dia seguinte e
     * não segura os outros grupos.
     */
    public function handle(BusinessDayStarted $event): void
    {
        foreach (ConsortiumGroup::query()->whereNull('closed_on')->lazyById() as $group) {
            $this->hold($group);
        }

        $due = ConsortiumInstallment::query()->with('quota')
            ->where('due_date', $event->date)
            ->whereNull('ledger_transaction_id')
            ->lazyById();

        foreach ($due as $installment) {
            $this->debit($installment);
        }
    }

    private function hold(ConsortiumGroup $group): void
    {
        try {
            $this->assemblies->hold($group);
        } catch (WalletException $exception) {
            Log::channel('banking')->error('[ERRO] assembleia de consórcio não feita', [
                'consortium_group_id' => $group->id,
                'exception' => $exception,
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);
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
