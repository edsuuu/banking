<?php

declare(strict_types=1);

namespace App\Services\Bank;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class HealthCheck
{
    private const int MAX_DAYS_LATE = 1;

    public function __construct(private BusinessDate $businessDate) {}

    /**
     * O motivo da falha vai só para o log: quem pergunta de fora não fica sabendo o que quebrou.
     */
    public function isHealthy(): bool
    {
        try {
            $total = (int) DB::table('ledger_accounts')->sum('balance_cents');
            $daysLate = $this->businessDate->daysLate();
        } catch (Throwable $exception) {
            Log::channel('banking')->error('[ERRO] a conferência de saúde não conseguiu ler o banco de dados', ['exception' => $exception]);

            return false;
        }

        if ($total === 0 && $daysLate <= self::MAX_DAYS_LATE) {
            return true;
        }

        Log::channel('banking')->error('[ERRO] a conferência de saúde falhou', ['balance_sum_cents' => $total, 'days_late' => $daysLate]);

        return false;
    }
}
