<?php

declare(strict_types=1);

namespace App\Services\Bank;

use App\Events\BusinessDayOpening;
use App\Events\BusinessDayStarted;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;

#[Scoped]
final class BusinessDate
{
    private ?CarbonImmutable $runningDay = null;

    /**
     * A data contábil é a real mais os dias avançados pelo simulador. Durante a rotina, é o dia que está
     * sendo processado: o que ela lança num dia atrasado leva a data daquele dia.
     */
    public function today(): CarbonImmutable
    {
        return $this->runningDay ?? CarbonImmutable::today()->addDays((int) DB::table('bank_settings')->value('day_offset'));
    }

    /**
     * Zero quando a rotina do dia já rodou hoje.
     */
    public function daysLate(): int
    {
        return max(0, (int) CarbonImmutable::parse((string) DB::table('bank_settings')->value('last_run_date'))->diffInDays($this->today()));
    }

    public function advance(int $days): void
    {
        DB::table('bank_settings')->increment('day_offset', $days);
    }

    /**
     * Roda e fecha o dia seguinte ao último fechado. Nulo quando não há dia pendente. Dois processos podem
     * rodar o mesmo dia juntos, mas nenhum passa ao próximo antes de um deles terminar este por inteiro.
     * A data fica nos logs até quem chamou tirar: o aviso de dia fechado e o de falha também são daquele dia.
     */
    public function runNextDay(): ?CarbonImmutable
    {
        $lastDay = CarbonImmutable::parse((string) DB::table('bank_settings')->value('last_run_date'));

        if ($lastDay->greaterThanOrEqualTo($this->today())) {
            return null;
        }

        $this->runningDay = $lastDay->addDay();
        Context::add('business_date', $this->runningDay->toDateString());

        try {
            BusinessDayOpening::dispatch();
            BusinessDayStarted::dispatch($this->runningDay);
            DB::table('bank_settings')
                ->where('last_run_date', $lastDay->toDateString())
                ->update(['last_run_date' => $this->runningDay->toDateString()]);

            return $this->runningDay;
        } finally {
            $this->runningDay = null;
        }
    }
}
