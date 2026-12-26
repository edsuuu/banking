<?php

declare(strict_types=1);

namespace Database\Seeders\Bank;

use App\Models\ConsortiumGroup;
use App\Services\Consortium\BidService;
use Carbon\CarbonImmutable;
use Closure;
use Database\Seeders\Concerns\LivesConsortiumGroups;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

final class ConsortiumSeeder extends Seeder
{
    use LivesConsortiumGroups;

    private const int PEOPLE = 43;

    /**
     * Um grupo no quinto mês, com lances e uma cota em atraso, e outro em formação, com todas as cotas livres. O atraso
     * vem desde a primeira parcela: se a pessoa concorresse, um sorteio a favor dela pagaria a dívida.
     */
    public function run(BidService $bids): void
    {
        $group = $this->openPastGroup('Casa e Reforma', 6000000, 24, 48, 5);

        foreach (range(1, self::PEOPLE) as $sequence) {
            $this->join($group, $this->participant($sequence, $sequence === self::PEOPLE ? 200000 : 7500000));
        }

        $this->live($group, 5, array_fill_keys([2, 3, 5], $this->twoBids($group, $bids)));

        $this->consortium->openGroup('Carro Novo', 3600000, 36, 72, CarbonImmutable::today()->addDays(45));
    }

    private function twoBids(ConsortiumGroup $group, BidService $bids): Closure
    {
        return function () use ($group, $bids): void {
            foreach ($group->quotas()->whereNotNull('wallet_id')->whereNull('contemplated_assembly')->limit(2)->get() as $index => $quota) {
                $bids->place($quota, 3 + $index, (string) Str::uuid());
            }
        };
    }
}
