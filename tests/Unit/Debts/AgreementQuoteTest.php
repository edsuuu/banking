<?php

declare(strict_types=1);

namespace Tests\Unit\Debts;

use App\Domain\Debts\AgreementQuote;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AgreementQuoteTest extends TestCase
{
    /**
     * O exemplo da arquitetura com 1% ao mês. Parcelas e custo efetivo vieram de tests/fixtures/loans/gerar.py.
     */
    public function test_the_example_of_the_architecture_in_installments(): void
    {
        $quote = $this->quote(discount: 5000, downPayment: 15000, installments: 6);

        $this->assertSame([105000, 3150, 125900], [$quote->totalCents(), $quote->agreementInterestCents(), $quote->effectiveCostPpm()]);
        $this->assertSame([15000, 15000, 15000, 15000, 15000, 15000], array_column($quote->installments, 'principal_cents'));
        $this->assertSame([900, 750, 600, 450, 300, 150], array_column($quote->installments, 'interest_cents'));
        $this->assertSame(
            ['2027-04-01', '2027-05-01', '2027-06-01', '2027-07-01', '2027-08-01', '2027-09-01'],
            array_map(fn (array $row): string => $row['due_date']->toDateString(), $quote->installments),
        );
    }

    public function test_cash_has_no_installment_and_no_effective_cost(): void
    {
        $quote = $this->quote(discount: 8000, downPayment: 102000, installments: 0);

        $this->assertSame([102000, 0, null, []], [$quote->totalCents(), $quote->agreementInterestCents(), $quote->effectiveCostPpm(), $quote->installments]);
    }

    public function test_the_whole_charge_can_be_discounted(): void
    {
        $this->assertSame(100000, $this->quote(discount: 10000, downPayment: 100000, installments: 0)->totalCents());
    }

    #[DataProvider('refused')]
    public function test_impossible_terms_are_refused(int $discount, int $downPayment, int $installments): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->quote($discount, $downPayment, $installments);
    }

    /**
     * @return array<string, array{int, int, int}>
     */
    public static function refused(): array
    {
        return [
            'desconto maior que os encargos' => [10001, 99999, 0],
            'desconto negativo' => [-1, 110001, 0],
            'parcelado sem entrada' => [5000, 0, 6],
            'entrada maior que o total' => [5000, 105001, 6],
            'à vista sem pagar tudo' => [5000, 104999, 0],
            'sobra menos de um centavo por parcela' => [5000, 104995, 6],
        ];
    }

    private function quote(int $discount, int $downPayment, int $installments): AgreementQuote
    {
        return new AgreementQuote(80000, 20000, 10000, $discount, $downPayment, $installments, 10000, CarbonImmutable::parse('2027-03-01'));
    }
}
