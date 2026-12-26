<?php

declare(strict_types=1);

namespace Tests\Feature\Consortium;

use App\Domain\Consortium\BidStatus;
use App\Domain\Ledger\Posting;
use App\Exceptions\Consortium\ConsortiumException;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\ConsortiumBid;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumQuota;
use App\Services\Consortium\BidService;
use App\Services\Ledger\LedgerService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class BidServiceTest extends TestCase
{
    use RefreshDatabase;
    use WithConsortium;

    private ConsortiumGroup $group;

    private ConsortiumQuota $quota;

    private BidService $bids;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2026-12-23');
        $this->bids = app(BidService::class);
        $this->group = $this->openGroup();
        $this->quota = $this->join($this->group, $this->newWallet(100000));
    }

    public function test_the_bid_holds_the_value_of_the_last_installments(): void
    {
        $bid = $this->bid($this->quota, 3);

        $this->assertSame([1, 3, 70800, BidStatus::Held], [$bid->assembly_number, $bid->installment_count, $bid->amount_cents, $bid->status]);
        $this->assertSame([29200, 70800], $this->pockets());
    }

    public function test_the_same_bid_sent_twice_holds_once_and_other_data_is_refused(): void
    {
        $bid = $this->bid($this->quota, 2, 'mesma');

        $this->assertSame($bid->id, $this->bid($this->quota, 2, 'mesma')->id);
        $this->assertThrows(fn () => $this->bid($this->quota, 3, 'mesma'), IdempotencyConflictException::class);
        $this->assertSame([52800, 47200], $this->pockets());

        $this->bids->cancel($bid);
        $this->assertSame($bid->id, $this->bid($this->quota, 2, 'mesma')->id);
        $this->assertSame([100000, 0], $this->pockets());
    }

    public function test_one_bid_at_a_time_and_cancelling_gives_back_every_cent(): void
    {
        $bid = $this->bid($this->quota, 1);
        $this->assertRefused('já tem um lance', fn () => $this->bid($this->quota, 2));

        $this->bids->cancel($bid);
        $this->bids->cancel($bid);

        $this->assertSame([[100000, 0], BidStatus::Cancelled], [$this->pockets(), $bid->refresh()->status]);
        $this->assertSame(2, $this->bid($this->quota, 2)->installment_count);
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    public function test_only_installments_after_the_next_assembly_enter_the_bid(): void
    {
        $this->setBalance($this->quota, 1000000);
        $this->assertRefused('de 1 a 5', fn () => $this->bid($this->quota, 0));
        $this->assertRefused('de 1 a 5', fn () => $this->bid($this->quota, 6));

        $this->untilNextAssembly($this->group);
        $this->assertRefused('de 1 a 4', fn () => $this->bid($this->quota, 5));
        $this->assertSame([2, 94400], [$this->bid($this->quota, 4)->assembly_number, $this->quota->bids()->first()?->amount_cents]);
    }

    public function test_the_last_assembly_takes_no_bid(): void
    {
        $group = $this->openGroup(months: 2, name: 'Curto');
        $quota = $this->join($group);
        $this->untilNextAssembly($group);

        $this->assertRefused('última assembleia', fn () => $this->bid($quota, 1));
    }

    public function test_without_balance_there_is_no_bid(): void
    {
        $this->assertThrows(fn () => $this->bid($this->quota, 5), InsufficientBalanceException::class);
        $this->assertSame([0, [100000, 0]], [ConsortiumBid::query()->count(), $this->pockets()]);
    }

    public function test_a_late_or_contemplated_quota_does_not_bid(): void
    {
        $this->setBalance($this->quota, 0);
        $this->untilNextAssembly($this->group);
        $this->setBalance($this->quota, 100000);
        $this->assertRefused('vencida', fn () => $this->bid($this->quota, 1));

        $rich = $this->openGroup(6, 6, '2027-02-15', 'Seis cotas');
        $quotas = $this->fill($rich, 6);
        $this->untilNextAssembly($rich);
        $winner = collect($quotas)->map->refresh()->first(fn (ConsortiumQuota $quota): bool => $quota->isContemplated());
        $this->assertRefused('já foi contemplada', fn () => $this->bid($winner, 1));
    }

    public function test_a_bid_already_settled_cannot_be_cancelled_with_other_held_money(): void
    {
        $this->fill($this->group, 4);
        $bid = $this->bid($this->quota, 1);
        $this->untilNextAssembly($this->group);
        $this->assertSame(BidStatus::Won, $bid->refresh()->status);
        $this->assertRefused('já foi decidido', fn () => $this->bids->cancel($bid));

        app(LedgerService::class)->post('outra-retencao', 'hold', (new Posting)
            ->debit("customer:{$this->quota->wallet_id}", $bid->amount_cents, 'Saque')
            ->credit("held:{$this->quota->wallet_id}", $bid->amount_cents, 'Saque'));

        $this->assertRefused('já foi decidido', fn () => $this->bids->cancel($bid));
        $this->assertSame($bid->amount_cents, $this->balanceOf("held:{$this->quota->wallet_id}"));
    }

    /**
     * @return array{int, int}
     */
    private function pockets(): array
    {
        return [$this->balanceOf("customer:{$this->quota->wallet_id}"), $this->balanceOf("held:{$this->quota->wallet_id}")];
    }

    private function assertRefused(string $message, Closure $operation): void
    {
        $this->assertThrows($operation, fn (ConsortiumException $exception): bool => str_contains($exception->getMessage(), $message));
    }
}
