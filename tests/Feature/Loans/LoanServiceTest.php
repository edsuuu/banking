<?php

declare(strict_types=1);

namespace Tests\Feature\Loans;

use App\Domain\Loans\AmortizationSystem;
use App\Domain\Loans\InstallmentStatus;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Exceptions\Loans\LoanException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\LedgerTransaction;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\User;
use App\Services\Bank\BusinessDate;
use App\Services\Loans\LoanService;
use App\Services\Loans\LoanSimulator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class LoanServiceTest extends TestCase
{
    use RefreshDatabase;
    use WithLoans;

    private User $marina;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2026-12-23');
        $this->marina = $this->holderWithAccount();
    }

    #[DataProvider('systems')]
    public function test_contracting_credits_the_net_amount_and_creates_the_fixed_table(AmortizationSystem $system): void
    {
        $expected = json_decode((string) file_get_contents(base_path("tests/fixtures/loans/{$system->value}-12x.json")), true, flags: JSON_THROW_ON_ERROR);
        $loan = $this->borrow($this->marina, system: $system);

        $this->assertSame(1000000 - $expected['iof_cents'], $this->cents($this->marina));
        $this->assertSame([-1000000, $expected['iof_cents']], [$this->balance('loans_receivable'), $this->balance('iof_payable')]);
        $this->assertSame((int) str_replace('.', '', $expected['effective_cost']) * 100, $loan->effective_cost_ppm);
        $this->assertSame(
            array_map(fn (array $row): array => array_slice($row, 0, 4), $expected['rows']),
            $loan->installments->map(fn (LoanInstallment $row): array => [$row->number, $row->due_date->toDateString(), $row->amortization_cents, $row->interest_cents])->all(),
        );
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    /**
     * @return list<array{AmortizationSystem}>
     */
    public static function systems(): array
    {
        return [[AmortizationSystem::Price], [AmortizationSystem::Sac]];
    }

    public function test_the_same_key_releases_the_money_once(): void
    {
        $first = $this->borrow($this->marina, key: 'mesma-chave');
        $second = $this->borrow($this->marina, key: 'mesma-chave');

        $this->assertTrue($first->is($second));
        $this->assertSame([1, 12, 979157], [Loan::query()->count(), LoanInstallment::query()->count(), $this->cents($this->marina)]);
    }

    public function test_due_dates_fall_on_the_last_day_of_a_short_month(): void
    {
        $this->startOn('2027-01-31');

        $dates = $this->borrow($this->marina, installments: 4)->installments->map(fn (LoanInstallment $row): string => $row->due_date->toDateString());

        $this->assertSame(['2027-02-28', '2027-03-31', '2027-04-30', '2027-05-31'], $dates->all());
    }

    public function test_the_limit_counts_what_is_still_owed(): void
    {
        $service = app(LoanService::class);
        $this->borrow($this->marina, 1500000);
        $this->assertSame(500000, $service->availableLimit($this->walletOf($this->marina)));

        $this->assertRefused('R$ 5.000,00', fn () => $this->borrow($this->marina, 500001));
        $this->assertSame(1, Loan::query()->count());
        $this->assertSame(-1500000, $this->balance('loans_receivable'));

        $this->borrow($this->marina, 500000);
        $this->assertSame(0, $service->availableLimit($this->walletOf($this->marina)));
    }

    public function test_who_is_late_does_not_borrow(): void
    {
        $this->borrow($this->marina, 100000, 2);
        $this->emptyAccount($this->marina);
        $this->advance(35);

        $this->assertRefused('parcela em atraso', fn () => $this->borrow($this->marina, 100000));
        $this->assertSame(0, $this->cents($this->marina));
    }

    public function test_a_company_does_not_borrow(): void
    {
        $this->marina->update(['document' => '11.222.333/0001-81']);

        $this->assertRefused('pessoa física', fn () => $this->borrow($this->marina));
        $this->assertSame(0, $this->cents($this->marina));
    }

    #[DataProvider('requestsOutOfRange')]
    public function test_amount_and_installments_have_limits(int $cents, int $installments, string $message): void
    {
        $this->assertRefused($message, fn () => $this->borrow($this->marina, $cents, $installments));
        $this->assertSame(0, LedgerTransaction::query()->count());
    }

    /**
     * @return array<string, array{int, int, string}>
     */
    public static function requestsOutOfRange(): array
    {
        return [
            'valor baixo' => [49999, 12, 'R$ 500,00'],
            'valor acima do limite' => [2000001, 12, 'R$ 20.000,00'],
            'parcelas de menos' => [100000, 1, 'de 2 a 24'],
            'parcelas demais' => [100000, 25, 'de 2 a 24'],
        ];
    }

    public function test_paying_by_hand_splits_the_money_and_happens_once(): void
    {
        $loan = $this->borrow($this->marina);
        $this->startOn('2027-01-23');
        $installment = $this->installment($loan, 1);

        $first = app(LoanService::class)->pay($installment);
        $second = app(LoanService::class)->pay($installment);

        $this->assertTrue($first->is($second));
        $this->assertSame(979157 - 99863, $this->cents($this->marina));
        $this->assertSame(['customer:'.$loan->wallet_id => -99863, 'interest_income' => 29000, 'loans_receivable' => 70863], $this->legsOf($first));
        $this->assertSame([InstallmentStatus::Paid, 70863, 29000, 0, '2027-01-23'], $this->paid($installment));
    }

    /**
     * O gancho paga a parcela por fora assim que ela é lida, e o dia vira: o valor calculado já é outro. Aqui os dois usam
     * a mesma conexão, e a recusa desfaz tudo; que só um pagamento entra, quem prova é a corrida.
     */
    public function test_who_read_the_installment_before_another_payment_is_told_it_changed(): void
    {
        $loan = $this->borrow($this->marina);
        $this->emptyAccount($this->marina);
        $this->startOn('2027-01-23');
        $this->advance(3);
        $this->deposit($this->marina, 500000);
        $installment = $this->installment($loan, 1);
        $this->assertSame(InstallmentStatus::Overdue, $installment->status);

        $isFirstRead = true;
        LoanInstallment::retrieved(function () use ($installment, &$isFirstRead): void {
            if ($isFirstRead) {
                $isFirstRead = false;
                app(LoanService::class)->pay($installment);
                app(BusinessDate::class)->advance(1);
            }
        });

        $this->assertRefused('Esta parcela mudou de situação agora há pouco', fn () => app(LoanService::class)->pay($installment));
    }

    public function test_an_installment_is_not_paid_before_the_due_date(): void
    {
        $loan = $this->borrow($this->marina);
        $this->startOn('2027-01-22');

        $this->assertRefused('23/01/2027', fn () => app(LoanService::class)->pay($this->installment($loan, 1)));
        $this->assertSame(979157, $this->cents($this->marina));
    }

    public function test_without_balance_the_payment_leaves_the_installment_as_it_was(): void
    {
        $loan = $this->borrow($this->marina);
        $this->emptyAccount($this->marina);
        $this->startOn('2027-01-23');

        try {
            app(LoanService::class)->pay($this->installment($loan, 1));
            $this->fail('Sem saldo não paga.');
        } catch (InsufficientBalanceException) {
            $this->assertSame([InstallmentStatus::Open, 0, 0, 0, null], $this->paid($this->installment($loan, 1)));
        }
    }

    public function test_the_last_installment_closes_the_loan_and_zeroes_what_the_bank_had_to_receive(): void
    {
        $this->deposit($this->marina, 500000);
        $loan = $this->borrow($this->marina, 100000, 3, AmortizationSystem::Sac);

        $this->advance(60);
        $this->assertNull($loan->refresh()->settled_on);

        $this->advance(40);
        $this->assertSame('2027-03-23', $loan->refresh()->settled_on?->toDateString());
        $this->assertSame(0, $this->balance('loans_receivable'));
        $this->assertSame($loan->installments->sum('interest_cents'), $this->balance('interest_income'));
        $this->assertSame(2000000, app(LoanService::class)->availableLimit($this->walletOf($this->marina)));
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_simulating_touches_nothing(): void
    {
        $quote = app(LoanSimulator::class)->simulate(AmortizationSystem::Price, 1000000, 12);

        $this->assertSame([979157, 198361, 1198361], [$quote->netCents(), $quote->interestCents(), $quote->totalCents()]);
        $this->assertSame([0, 0], [LedgerTransaction::query()->count(), Loan::query()->count()]);
    }

    /**
     * @return array{InstallmentStatus, int, int, int, string|null}
     */
    /**
     * O IOF e os vencimentos mudam com o dia. O pedido é o mesmo: quem repete depois da virada recebe o contrato feito.
     */
    public function test_the_same_request_repeated_after_the_day_turns_returns_the_loan_already_made(): void
    {
        $first = $this->borrow($this->marina, key: 'mesma-chave');
        // Dez dias depois o IOF deste pedido já é outro.
        $this->advance(10);

        $second = $this->borrow($this->marina, key: 'mesma-chave');

        $this->assertTrue($first->is($second));
        $this->assertSame([1, 979157], [Loan::query()->count(), $this->cents($this->marina)]);
    }

    #[DataProvider('otherRequests')]
    public function test_the_same_key_with_another_request_is_refused(int $cents, int $installments, AmortizationSystem $system): void
    {
        $this->borrow($this->marina, key: 'mesma-chave');

        try {
            $this->borrow($this->marina, $cents, $installments, $system, 'mesma-chave');
            $this->fail('A chave reusada com outros dados deveria ser recusada.');
        } catch (IdempotencyConflictException) {
            $this->assertSame([1, 979157], [Loan::query()->count(), $this->cents($this->marina)]);
        }
    }

    /**
     * @return array<string, array{int, int, AmortizationSystem}>
     */
    public static function otherRequests(): array
    {
        return [
            'outro valor' => [900000, 12, AmortizationSystem::Price],
            'outro número de parcelas' => [1000000, 11, AmortizationSystem::Price],
            'outra tabela' => [1000000, 12, AmortizationSystem::Sac],
        ];
    }

    private function paid(LoanInstallment $installment): array
    {
        $installment->refresh();

        return [$installment->status, $installment->paid_amortization_cents, $installment->paid_interest_cents, $installment->paid_charges_cents, $installment->paid_on?->toDateString()];
    }

    private function assertRefused(string $message, callable $operation): void
    {
        try {
            $operation();
        } catch (LoanException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());

            return;
        }

        $this->fail("Deveria recusar com: {$message}.");
    }
}
