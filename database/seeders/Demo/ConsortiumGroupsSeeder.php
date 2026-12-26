<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Models\ConsortiumGroup;
use App\Models\ConsortiumQuota;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Bank\RecentConfirmation;
use App\Services\Consortium\BidService;
use Database\Seeders\Concerns\LivesConsortiumGroups;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * As situações de cota que os testes de navegador e os prints abrem. O sorteio é de verdade e muda a cada execução:
 * o que cada pessoa vive aqui não depende dele.
 */
final class ConsortiumGroupsSeeder extends Seeder
{
    use LivesConsortiumGroups;

    private int $sequence = 100;

    public function run(BidService $bids): void
    {
        $this->person('Beatriz Freire', 'semcota@example.com', $this->sequence++, 500000);
        $this->withoutContemplation();
        $this->withWinner($bids);
        $this->closedWithAdvance();
        $this->closedWithShare(User::query()->where('email', 'encerrada@example.com')->sole()->openWallet() ?? throw new RuntimeException('A conta de quem viu o grupo encerrar não abriu.'));
    }

    /**
     * Quatro cotas vendidas de dez: em três meses o fundo comum não chega a uma carta, e ninguém é contemplado.
     */
    private function withoutContemplation(): void
    {
        $group = $this->openPastGroup('Moto', 2000000, 20, 10, 3);
        $this->join($group, $this->person('Helena Castro', 'consorcio@example.com', $this->sequence++, 3000000));
        $this->join($group, $this->person('Ivo Teles', 'cotaatrasada@example.com', $this->sequence++, 120000));
        $this->fill($group, 2, 3000000);
        $this->live($group, 3);
    }

    /**
     * O maior lance cobre a carta logo na primeira assembleia: Laura é contemplada por ele ou pelo sorteio.
     */
    private function withWinner(BidService $bids): void
    {
        $group = $this->openPastGroup('Grupo dos Moradores da Rua das Laranjeiras para Reforma', 1200000, 12, 12, 2);
        $laura = $this->join($group, $this->person('Laura Pires', 'contemplada@example.com', $this->sequence++, 3000000));
        $this->fill($group, 10, 2000000);
        $this->live($group, 2, [1 => fn () => $bids->place($laura, 4, 'exemplo')]);
    }

    /**
     * Marta paga a primeira parcela depois da assembleia e para: é excluída e recebe de volta o que pôs no fundo comum.
     * Outra pessoa recebe a carta e some, e o banco adianta o que falta.
     */
    private function closedWithAdvance(): void
    {
        $group = $this->openPastGroup('Viagem', 600000, 3, 6, 3);
        $marta = $this->person('Marta Vilela', 'encerrada@example.com', $this->sequence++, 0);
        $quota = $this->join($group, $marta);
        $this->fill($group, 5, 1000000);

        $this->live($group, 3, [2 => function () use ($group, $quota, $marta): void {
            $first = $quota->installments()->where('number', 1)->sole();
            $this->walletService->deposit($marta, $first->totalCents(), 'exemplo-parcela', 'Depósito para a parcela');
            $this->consortium->pay($first);
            $this->emptyAccount($group->quotas()->whereNotNull('contemplated_assembly')->firstOrFail());
        }]);
    }

    private function closedWithShare(Wallet $marta): void
    {
        $group = $this->openPastGroup('Eletrodomésticos', 300000, 3, 6, 3);
        $this->walletService->deposit($marta, 500000, 'exemplo-parcelas', 'Depósito para as parcelas');
        $this->join($group, $marta);
        $this->fill($group, 5, 1000000);
        $this->live($group, 3);
    }

    private function fill(ConsortiumGroup $group, int $people, int $cents): void
    {
        foreach (range(1, $people) as $person) {
            $this->join($group, $this->participant($this->sequence++, $cents));
        }
    }

    private function emptyAccount(ConsortiumQuota $quota): void
    {
        $wallet = Wallet::query()->findOrFail($quota->wallet_id);
        $confirmation = RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('A confirmação do seed venceu.');
        $this->walletService->transfer($wallet, $this->person('Loja da Praça', 'loja@example.com', $this->sequence++, 0), $this->walletService->getAvailableBalance($wallet), 'exemplo-gasto', $confirmation);
    }
}
