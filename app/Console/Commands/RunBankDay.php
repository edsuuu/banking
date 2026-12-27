<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Bank\BusinessDate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RunBankDay extends Command
{
    protected $signature = 'bank:run-day';

    protected $description = 'Fecha cada dia contábil pendente, um por um, sem repetir efeito';

    public function handle(BusinessDate $businessDate): int
    {
        try {
            while (! is_null($day = $businessDate->runNextDay())) {
                $this->info("Dia {$day->format('d/m/Y')} fechado.");
                Log::channel('banking')->info('[INFO] dia contábil fechado', ['date' => $day->toDateString()]);
            }
        } catch (Throwable $exception) {
            Log::channel('banking')->error('[ERRO] a rotina do dia parou no meio', [
                'exception' => $exception,
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);
            $this->error('A rotina parou no meio de um dia. Rode de novo: ela retoma desse dia.');

            return self::FAILURE;
        } finally {
            Context::forget('business_date');
        }

        $this->info('Nenhum dia pendente.');

        return self::SUCCESS;
    }
}
