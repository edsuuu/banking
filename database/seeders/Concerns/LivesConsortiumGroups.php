<?php

declare(strict_types=1);

namespace Database\Seeders\Concerns;

use App\Exceptions\Wallet\WalletException;
use App\Models\Business;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumInstallment;
use App\Models\ConsortiumQuota;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Accounts\OpenAccount;
use App\Services\Consortium\AssemblyService;
use App\Services\Consortium\ConsortiumService;
use App\Services\Wallet\WalletService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Grupo de consórcio com história de verdade: abre no passado e vive cada vencimento e cada assembleia pelos mesmos
 * serviços da tela. Titulares inventados, um por cota. A senha de todos é "password".
 */
trait LivesConsortiumGroups
{
    private const array FIRST_NAMES = ['Alice', 'Breno', 'Clara', 'Davi', 'Elisa', 'Fábio', 'Gilda', 'Heitor', 'Irene', 'Jonas'];

    private const array LAST_NAMES = ['Amaral', 'Barreto', 'Campos', 'Dantas', 'Esteves', 'Fonseca', 'Garcia'];

    public function __construct(
        private readonly OpenAccount $openAccount,
        private readonly WalletService $walletService,
        private readonly ConsortiumService $consortium,
        private readonly AssemblyService $assemblies,
    ) {}

    /**
     * Abre o grupo 30 dias antes da primeira parcela, numa data em que as $held primeiras assembleias já passaram.
     */
    private function openPastGroup(string $name, int $creditCents, int $months, int $quotas, int $held): ConsortiumGroup
    {
        $firstDueDate = CarbonImmutable::today()->subDays(10)->subMonthsNoOverflow($held - 1);
        Carbon::setTestNow($firstDueDate->subDays(30)->setTime(9, 0));

        return $this->consortium->openGroup($name, $creditCents, $months, $quotas, $firstDueDate);
    }

    private function join(ConsortiumGroup $group, Wallet $wallet): ConsortiumQuota
    {
        $group->refresh();

        return $this->consortium->join($wallet, $group, $group->months - $group->held_assemblies);
    }

    /**
     * @param  array<int, Closure(): void>  $before  o que acontece antes do vencimento de cada parcela
     */
    private function live(ConsortiumGroup $group, int $assemblies, array $before = []): void
    {
        foreach (range($group->held_assemblies + 1, $group->held_assemblies + $assemblies) as $number) {
            Carbon::setTestNow($group->dueDate($number)->setTime(9, 0));
            ($before[$number] ?? fn () => null)();

            foreach (ConsortiumInstallment::query()->whereRelation('quota', 'consortium_group_id', $group->id)->where('number', $number)->whereNull('ledger_transaction_id')->get() as $installment) {
                $this->pay($installment);
            }

            Carbon::setTestNow($group->assemblyDate($number)->setTime(6, 0));
            $this->assemblies->hold($group);
        }

        Carbon::setTestNow();
        $group->refresh();
    }

    private function pay(ConsortiumInstallment $installment): void
    {
        try {
            $this->consortium->pay($installment);
        } catch (WalletException $exception) {
            Log::channel('banking')->info('[INFO] parcela de exemplo ficou em atraso', ['consortium_installment_id' => $installment->id, 'message' => $exception->getMessage()]);
        }
    }

    private function participant(int $sequence, int $cents): Wallet
    {
        $name = self::FIRST_NAMES[$sequence % 10].' '.self::LAST_NAMES[$sequence % 7];

        return $this->person($name, sprintf('cotista%03d@example.com', $sequence), $sequence, $cents);
    }

    private function person(string $name, string $email, int $sequence, int $cents): Wallet
    {
        $user = User::factory()->create([
            'business_id' => Business::query()->create(['trading_name' => $name])->id,
            'name' => $name,
            'email' => $email,
            'document' => $this->document($sequence),
            'phone' => sprintf('(11) 95555-%04d', $sequence),
        ]);

        $wallet = $this->openAccount->open($user, [
            'zip_code' => '01310-100',
            'street' => 'Avenida Paulista',
            'number' => (string) (1000 + $user->id),
            'neighborhood' => 'Bela Vista',
            'city' => 'São Paulo',
            'state' => 'SP',
        ]);

        if ($cents > 0) {
            $this->walletService->deposit($wallet, $cents, "consorcio-abertura-{$user->id}", 'Depósito de abertura');
        }

        return $wallet;
    }

    /**
     * CPF inventado, com os dígitos que a abertura de conta confere.
     */
    private function document(int $sequence): string
    {
        $digits = sprintf('900000%03d', $sequence);

        foreach ([10, 11] as $weight) {
            $sum = 0;

            foreach (str_split($digits) as $index => $digit) {
                $sum += (int) $digit * ($weight - $index);
            }

            $digits .= (string) ($sum * 10 % 11 % 10);
        }

        return vsprintf('%s%s%s.%s%s%s.%s%s%s-%s%s', str_split($digits));
    }
}
