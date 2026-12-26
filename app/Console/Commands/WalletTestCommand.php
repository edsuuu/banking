<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Money;
use App\Models\Wallet;
use App\Services\Wallet\WalletService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class WalletTestCommand extends Command
{
    protected $signature = 'wallet:test {--business= : ID do business para testar}';

    protected $description = 'Roda depósito, retenção e estorno na conta e mostra o saldo de cada passo (só com o simulador ligado)';

    public function handle(WalletService $walletService): int
    {
        if (! config('banking.simulator')) {
            $this->error('Este comando credita dinheiro de mentira. Ligue BANKING_SIMULATOR para usar.');

            return self::FAILURE;
        }

        $businessId = $this->option('business');
        $wallet = Wallet::query()
            ->whereNotNull('opened_at')
            ->when(! is_null($businessId), fn ($query) => $query->where('business_id', $businessId))
            ->first();

        if (is_null($wallet)) {
            $this->error('Nenhuma conta aberta encontrada.');

            return self::FAILURE;
        }

        $run = (string) Str::uuid();
        $rows = [$this->balances('Antes', $wallet, $walletService)];

        $deposit = $walletService->deposit($wallet, 500000, $run, 'Depósito do wallet:test');
        $rows[] = $this->balances('Depósito de R$ 5.000,00', $wallet, $walletService);

        $hold = $walletService->createHold($wallet, 100000, 'Retenção do wallet:test', $run);
        $rows[] = $this->balances('Retenção de R$ 1.000,00', $wallet, $walletService);

        $walletService->releaseHold($hold);
        $rows[] = $this->balances('Retenção liberada', $wallet, $walletService);

        $walletService->refund($deposit, 'Estorno do wallet:test');
        $rows[] = $this->balances('Depósito estornado', $wallet, $walletService);

        $this->table(['Passo', 'Disponível', 'Retido', 'A liberar'], $rows);

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function balances(string $step, Wallet $wallet, WalletService $walletService): array
    {
        return [
            $step,
            (new Money($walletService->getAvailableBalance($wallet)))->format(),
            (new Money($walletService->getHeldBalance($wallet)))->format(),
            (new Money($walletService->getPendingBalance($wallet)))->format(),
        ];
    }
}
