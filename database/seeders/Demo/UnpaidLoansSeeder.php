<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use App\Domain\Loans\AmortizationSystem;
use App\Events\BusinessDayStarted;
use App\Listeners\DebtsDailyRoutine;
use App\Listeners\LoansDailyRoutine;
use App\Models\Business;
use App\Models\Loan;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Accounts\OpenAccount;
use App\Services\Bank\RecentConfirmation;
use App\Services\Debts\AgreementService;
use App\Services\Debts\AgreementSimulator;
use App\Services\Loans\LoanService;
use App\Services\Wallet\WalletService;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Quem deve ao banco, com história de verdade: contrata no passado e vive cada dia até hoje. Roda depois do
 * StatementSeeder, pela ordem do nome, para não mudar o número das contas dele. A senha de todos é "password".
 */
final class UnpaidLoansSeeder extends Seeder
{
    public function __construct(
        private readonly OpenAccount $openAccount,
        private readonly WalletService $walletService,
        private readonly LoanService $loanService,
        private readonly AgreementSimulator $agreementSimulator,
        private readonly AgreementService $agreementService,
        private readonly DebtsDailyRoutine $debtsRoutine,
        private readonly LoansDailyRoutine $loansRoutine,
    ) {}

    public function run(): void
    {
        $this->withoutAgreement();
        $this->withAgreement();

        Carbon::setTestNow();
    }

    private function withoutAgreement(): void
    {
        $this->goBack(100);

        $this->person('Dora Pinto', 'contrata@example.com', '234.567.890-92', '(11) 97777-0021', 0);
        $teresa = $this->person('Teresa Lopes', 'emdia@example.com', '345.678.901-75', '(11) 97777-0022', 900000);
        $otavio = $this->person('Otávio Reis', 'atraso@example.com', '456.789.012-49', '(11) 97777-0023', 15000);

        $this->borrow($teresa, AmortizationSystem::Price, 120000, 2);
        $this->borrow($teresa, AmortizationSystem::Sac, 1000000, 24);
        $this->borrow($otavio, AmortizationSystem::Price, 300000, 12);
        $this->spend($otavio, 270000);

        $this->liveUntilToday(100);
    }

    /**
     * Lívia deve em três contratos e tem saldo para as entradas. Rafael cumpriu um acordo à vista e tem outro, com a
     * segunda parcela vencida dentro da tolerância. O de Sônia quebrou depois da entrada e da primeira parcela.
     */
    private function withAgreement(): void
    {
        $this->goBack(130);

        $livia = $this->person('Lívia Moraes', 'renegocia@example.com', '567.890.123-03', '(11) 97777-0024', 0);
        $rafael = $this->person('Rafael Duarte', 'acordo@example.com', '678.901.234-69', '(11) 97777-0025', 0);
        $sonia = $this->person('Sônia Prado', 'quebrado@example.com', '789.012.345-05', '(11) 97777-0026', 0);

        $this->spend($livia, $this->borrow($livia, AmortizationSystem::Price, 300000, 12)
            + $this->borrow($livia, AmortizationSystem::Sac, 200000, 24)
            + $this->borrow($livia, AmortizationSystem::Price, 150000, 10));
        $this->spend($rafael, $this->borrow($rafael, AmortizationSystem::Price, 300000, 12));
        $this->spend($sonia, $this->borrow($sonia, AmortizationSystem::Price, 300000, 12));

        $this->liveUntilToday(130, [
            95 => fn () => $this->renegotiate($rafael, 0),
            75 => fn () => $this->renegotiate($sonia, 6),
            63 => fn () => $this->renegotiate($rafael, 12),
        ]);
        $this->walletService->deposit($livia, 100000, 'demo-entrada', 'Depósito para as entradas');
    }

    private function goBack(int $days): void
    {
        Carbon::setTestNow(CarbonImmutable::today()->subDays($days)->setTime(9, 0));
    }

    /**
     * @param  array<int, Closure(): void>  $events  o que cada um faz, por quantos dias atrás
     */
    private function liveUntilToday(int $daysAgo, array $events = []): void
    {
        $start = CarbonImmutable::today();

        for ($day = 0; $day <= $daysAgo; $day++) {
            Carbon::setTestNow($start->addDays($day)->setTime(6, 0));
            $this->debtsRoutine->handle(new BusinessDayStarted(CarbonImmutable::today()));
            $this->loansRoutine->handle(new BusinessDayStarted(CarbonImmutable::today()));
            ($events[$daysAgo - $day] ?? fn () => null)();
        }

        Carbon::setTestNow();
    }

    /**
     * Deposita só a entrada e a primeira parcela: é menos que uma parcela do empréstimo, que por isso não leva o saldo.
     */
    private function renegotiate(Wallet $wallet, int $installments): void
    {
        $loan = Loan::query()->where('wallet_id', $wallet->id)->sole();
        $quote = $installments === 0
            ? $this->agreementSimulator->cash($loan)
            : $this->agreementSimulator->inInstallments($loan, $this->agreementSimulator->minimumDownPayment($loan), $installments);
        $first = $quote->installments[0] ?? ['principal_cents' => 0, 'interest_cents' => 0];

        $this->walletService->deposit($wallet, $quote->downPaymentCents + $first['principal_cents'] + $first['interest_cents'], "demo-acordo-{$installments}", 'Depósito para o acordo');
        $this->agreementService->accept($this->agreementService->propose($loan, $quote));
    }

    private function borrow(Wallet $wallet, AmortizationSystem $system, int $cents, int $installments): int
    {
        $loan = $this->loanService->contract($wallet, $system, $cents, $installments, "demo-{$cents}", $this->confirmation());

        return $loan->principal_cents - $loan->iofCents();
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
