<?php

declare(strict_types=1);

namespace Tests\Feature\Loans;

use App\Domain\Loans\InstallmentStatus;
use App\Events\BusinessDayStarted;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\User;
use App\Services\Bank\BusinessDate;
use App\Services\Loans\LoanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class LoansDailyRoutineTest extends TestCase
{
    use RefreshDatabase;
    use WithLoans;

    private User $marina;

    private Loan $loan;

    /**
     * A primeira parcela, de R$ 998,63, vence no sábado 23/01/2027.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2026-12-23');
        $this->marina = $this->holderWithAccount();
        $this->loan = $this->borrow($this->marina);
    }

    public function test_the_installment_is_debited_on_the_due_date(): void
    {
        $this->advance(30);
        $this->assertSame([InstallmentStatus::Open, 979157], [$this->installment($this->loan, 1)->status, $this->cents($this->marina)]);

        $this->advance(1);
        $this->assertSame([InstallmentStatus::Paid, 979157 - 99863], [$this->installment($this->loan, 1)->status, $this->cents($this->marina)]);
    }

    public function test_a_due_date_on_a_saturday_is_tried_again_on_monday_without_charges(): void
    {
        $this->emptyAccount($this->marina);
        $this->advance(32);
        $this->assertSame([InstallmentStatus::Open, 99863], $this->owed());

        $this->deposit($this->marina, 99863);
        $this->advance(1);

        $this->assertSame([InstallmentStatus::Paid, 0], [$this->installment($this->loan, 1)->status, $this->cents($this->marina)]);
        $this->assertSame('2027-01-25', $this->installment($this->loan, 1)->paid_on?->toDateString());
    }

    public function test_after_the_first_business_day_the_charges_count_from_the_original_date(): void
    {
        $this->emptyAccount($this->marina);
        $this->advance(33);
        $this->assertSame([InstallmentStatus::Open, 99863], $this->owed());

        $this->advance(1);
        $this->assertSame([InstallmentStatus::Overdue, 99863 + 1997 + 100], $this->owed());

        $this->deposit($this->marina, 200000);
        $payment = app(LoanService::class)->pay($this->installment($this->loan, 1));

        $this->assertSame(200000 - 101960, $this->cents($this->marina));
        $this->assertSame(2097, $this->legsOf($payment)['late_fee_income']);
    }

    /**
     * Quem deposita depois do prazo escolhe qual parcela paga: o débito automático não volta numa parcela atrasada.
     */
    public function test_an_overdue_installment_waits_for_the_person(): void
    {
        $this->emptyAccount($this->marina);
        $this->advance(34);
        $this->deposit($this->marina, 500000);
        $this->advance(1);

        $this->assertSame([InstallmentStatus::Overdue, 500000], [$this->installment($this->loan, 1)->status, $this->cents($this->marina)]);
    }

    public function test_the_same_day_run_twice_charges_nothing_new(): void
    {
        $this->emptyAccount($this->marina);
        $this->advance(44);
        $before = $this->installments();

        BusinessDayStarted::dispatch(app(BusinessDate::class)->today());

        $this->assertSame($before, $this->installments());
        $this->assertSame([InstallmentStatus::Overdue, 99863 + 1997 + 433], $this->owed());
    }

    public function test_sixty_days_at_once_are_the_same_as_one_by_one(): void
    {
        $this->emptyAccount($this->marina);
        $this->deposit($this->marina, 150000);

        DB::beginTransaction();
        $this->advance(60);
        $atOnce = [$this->installments(), $this->cents($this->marina)];
        DB::rollBack();

        for ($day = 1; $day <= 60; $day++) {
            $this->advance(1);
        }

        $this->assertSame($atOnce, [$this->installments(), $this->cents($this->marina)]);
        $this->assertSame(50137, $this->cents($this->marina));
    }

    public function test_one_customer_without_balance_does_not_stop_the_others(): void
    {
        $this->emptyAccount($this->marina);
        $other = $this->holderWithAccount('Bruno Dias');
        $loan = $this->borrow($other);

        $this->advance(34);

        $this->assertSame([InstallmentStatus::Overdue, InstallmentStatus::Paid], [$this->installment($this->loan, 1)->status, $this->installment($loan, 1)->status]);
    }

    /**
     * @return array{InstallmentStatus, int}
     */
    private function owed(): array
    {
        $installment = $this->installment($this->loan, 1);

        return [$installment->status, $installment->debt()->remainingOn(app(BusinessDate::class)->today())];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function installments(): array
    {
        return LoanInstallment::query()->orderBy('id')->get()->map(fn (LoanInstallment $row): array => $row->only(['status', 'late_fee_cents', 'late_interest_cents', 'paid_charges_cents', 'paid_interest_cents', 'paid_amortization_cents']))->all();
    }
}
