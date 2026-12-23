<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Domain\Loans\AmortizationSystem;
use App\Events\BusinessDayStarted;
use App\Listeners\LoansDailyRoutine;
use App\Models\Business;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Accounts\OpenAccount;
use App\Services\Bank\RecentConfirmation;
use App\Services\Loans\LoanService;
use App\Services\Wallet\WalletService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Quem deve ao banco, com história de verdade: contrata no passado e vive cada dia até hoje. Roda depois do
 * StatementSeeder, pela ordem do nome, para não mudar o número das contas dele. A senha de todos é "password".
 */
final class UnpaidLoansSeeder extends Seeder
{
    private const int DAYS_AGO = 100;

    public function __construct(
        private readonly OpenAccount $openAccount,
        private readonly WalletService $walletService,
        private readonly LoanService $loanService,
        private readonly LoansDailyRoutine $routine,
    ) {}

    public function run(): void
    {
        $today = CarbonImmutable::today();
        Carbon::setTestNow($today->subDays(self::DAYS_AGO)->setTime(9, 0));

        $this->person('Dora Pinto', 'contrata@example.com', '234.567.890-92', '(11) 97777-0021', 0);
        $teresa = $this->person('Teresa Lopes', 'emdia@example.com', '345.678.901-75', '(11) 97777-0022', 900000);
        $otavio = $this->person('Otávio Reis', 'atraso@example.com', '456.789.012-49', '(11) 97777-0023', 15000);

        $this->borrow($teresa, AmortizationSystem::Price, 120000, 2);
        $this->borrow($teresa, AmortizationSystem::Sac, 1000000, 24);
        $this->borrow($otavio, AmortizationSystem::Price, 300000, 12);
        $this->spend($otavio, 270000);

        for ($day = $today->subDays(self::DAYS_AGO); $day->lessThanOrEqualTo($today); $day = $day->addDay()) {
            Carbon::setTestNow($day->setTime(6, 0));
            $this->routine->handle(new BusinessDayStarted($day));
        }

        Carbon::setTestNow();
    }

    private function borrow(Wallet $wallet, AmortizationSystem $system, int $cents, int $installments): void
    {
        $this->loanService->contract($wallet, $system, $cents, $installments, "demo-{$cents}", $this->confirmation());
    }

    private function spend(Wallet $wallet, int $cents): void
    {
        $market = User::query()->where('email', 'mercado@example.com')->sole()->openWallet() ?? throw new RuntimeException('A conta do mercado não abriu.');
        $this->walletService->transfer($wallet, $market, $cents, 'demo-gasto', $this->confirmation());
    }

    private function confirmation(): RecentConfirmation
    {
        return RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('A confirmação do seed venceu.');
    }

    private function person(string $name, string $email, string $document, string $phone, int $cents): Wallet
    {
        $user = User::factory()->create([
            'business_id' => Business::query()->create(['trading_name' => $name])->id,
            'name' => $name,
            'email' => $email,
            'document' => $document,
            'phone' => $phone,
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
            $this->walletService->deposit($wallet, $cents, "demo-abertura-{$user->id}", 'Depósito de abertura');
        }

        return $wallet;
    }
}
