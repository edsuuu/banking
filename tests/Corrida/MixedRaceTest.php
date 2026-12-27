<?php

declare(strict_types=1);

namespace Tests\Corrida;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithBankInvariants;
use Tests\Concerns\WithOperators;
use Tests\Corrida\Scenarios\Mixed\MixedTraffic;

final class MixedRaceTest extends RaceTestCase
{
    use WithBankInvariants;
    use WithBankWorld;
    use WithOperators;

    private const int PROCESSES = 40;

    private const int SECONDS = 60;

    public function test_forty_processes_doing_everything_for_a_minute_leave_the_books_closed(): void
    {
        $wallets = $this->bankWorld();
        $this->operator();
        $startedAt = microtime(true);

        $results = $this->race(MixedTraffic::class, self::PROCESSES, ['wallet_ids' => $wallets, 'seconds' => self::SECONDS]);

        $this->assertGreaterThanOrEqual(self::SECONDS, microtime(true) - $startedAt);
        $this->assertSame([], array_values(array_unique(array_merge(...array_column($results, 'errors')))));
        $this->assertBankInvariants();
        $this->assertEverythingHappened($results);
    }

    /**
     * Sem isto, um sorteio em que tudo é recusado passaria sem ter disputado nada.
     *
     * @param  list<array<string, mixed>>  $results
     */
    private function assertEverythingHappened(array $results): void
    {
        $kinds = DB::table('ledger_transactions')->distinct()->pluck('kind')->all();
        $expected = [
            'transfer', 'pix', 'pix_refund', 'withdrawal_hold', 'withdrawal', 'withdrawal_release', 'loan_disbursement',
            'loan_installment', 'agreement_acceptance', 'consortium_installment', 'consortium_bid', 'consortium_bid_release',
            'card_purchase', 'card_refund', 'card_invoice_payment', 'card_dispute_provisional', 'card_dispute_won', 'card_dispute_lost',
        ];

        $this->assertSame([], array_values(array_diff($expected, $kinds)), 'faltou acontecer: '.json_encode(array_column($results, 'done')));
        $this->assertGreaterThan(0, DB::table('account_blocks')->whereNull('origin_type')->where('status', 'released')->count());
        $this->assertGreaterThan(0, DB::table('pix_med_cases')->where('refunded_cents', '>', 0)->count());
        $this->assertGreaterThan(0, DB::table('fraud_reviews')->where('status', 'approved')->count());
        $this->assertGreaterThan(0, DB::table('fraud_reviews')->where('status', 'rejected')->count());
        $this->assertEqualsCanonicalizing(['system', 'user'], DB::table('audit_events')->where('event', 'card.purchase_cancelled')->distinct()->pluck('actor_type')->all());
        $this->assertGreaterThan(0, DB::table('consortium_assemblies')->count());
        $this->assertGreaterThan(45 + 30, (int) DB::table('bank_settings')->value('day_offset'));
    }
}
