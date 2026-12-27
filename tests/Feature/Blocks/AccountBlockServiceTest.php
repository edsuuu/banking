<?php

declare(strict_types=1);

namespace Tests\Feature\Blocks;

use App\Domain\Blocks\BlockStatus;
use App\Domain\Blocks\BlockType;
use App\Exceptions\Blocks\BlockException;
use App\Models\AccountBlock;
use App\Models\AuditEvent;
use App\Models\ConsortiumAssembly;
use App\Models\User;
use App\Services\Bank\BusinessDate;
use App\Services\Blocks\AccountBlockService;
use App\Services\Consortium\BidService;
use App\Services\Consortium\ConsortiumService;
use App\Services\Wallet\WalletService;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithBankInvariants;
use Tests\Concerns\WithDatabaseSnapshot;
use Tests\Concerns\WithOperators;
use Tests\Feature\Loans\WithLoans;
use Tests\TestCase;

final class AccountBlockServiceTest extends TestCase
{
    use RefreshDatabase;
    use WithBankInvariants;
    use WithDatabaseSnapshot;
    use WithLoans;
    use WithOperators;

    private User $marina;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOn('2027-01-04');
        $this->marina = $this->holderWithAccount('Marina Costa', 25000);
    }

    public function test_an_amount_above_the_balance_is_completed_by_the_daily_routine_and_given_back_on_release(): void
    {
        $older = app(WalletService::class)->createHold($this->walletOf($this->marina), 1000, 'Outra retenção', 'outra');
        $this->deposit($this->marina, 1000);

        $block = $this->block($this->marina, BlockType::Amount, 40000);
        $this->assertSame([0, 26000, 15000], [$this->cents($this->marina), $this->cents($this->marina, 'held'), $block->pending_cents]);

        $this->deposit($this->marina, 50000);
        $this->assertSame(50000, $this->cents($this->marina));

        $this->advance(1);
        $this->assertSame([35000, 41000], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);
        $this->assertSame(0, $block->refresh()->pending_cents);

        $this->advance(1);
        $this->assertSame(41000, $this->cents($this->marina, 'held'));

        $this->releaseBlock($block);
        $this->assertSame([75000, 1000], [$this->cents($this->marina), $this->cents($this->marina, 'held')]);
        $this->assertSame('active', $older->refresh()->status);
        $this->assertBankInvariants();
    }

    public function test_the_trail_tells_who_decided_and_how_much_was_held(): void
    {
        $operator = $this->operator();
        $block = $this->block($this->marina, BlockType::Amount, 40000, $operator);
        $this->releaseBlock($block, $operator);

        [$created, $released] = AuditEvent::query()->oldest('id')->get()->all();

        $this->assertSame(['account.block_created', $operator->id, 'operator', 'account_block', $block->id, $this->walletOf($this->marina)->id, self::NOTE], [
            $created->event, $created->actor_id, $created->actor_role, $created->subject_type, $created->subject_id, $created->wallet_id, $created->reason,
        ]);
        $this->assertSame('{"amount_cents":40000,"held_cents":25000,"reason_code":"security_check","type":"amount"}', $created->after);
        $this->assertSame(['account.block_released', '{"held_cents":25000,"status":"active"}', '{"held_cents":0,"status":"released"}'], [$released->event, $released->before, $released->after]);
        $this->artisan('bank:audit')->assertExitCode(0);
    }

    #[DataProvider('refusals')]
    public function test_a_decision_out_of_the_rules_changes_nothing(string $message, Closure $decision): void
    {
        $block = $this->block($this->marina, BlockType::Total);
        $operator = $this->operator('Otto Operador');
        $everything = $this->snapshot();

        try {
            $decision->call($this, $block, $operator);
            $this->fail('A decisão deveria ser recusada.');
        } catch (BlockException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }

        $this->assertSame($everything, $this->snapshot());
    }

    /**
     * @return array<string, array{string, Closure}>
     */
    public static function refusals(): array
    {
        $block = fn (string $reason = 'security_check', string $note = self::NOTE, BlockType $type = BlockType::Amount, ?int $cents = 100): Closure => function (AccountBlock $existing, User $operator) use ($reason, $note, $type, $cents): void {
            app(AccountBlockService::class)->block($this->walletOf($this->marina), $type, $reason, $note, $cents, $operator, $this->justConfirmed());
        };

        return [
            'sem motivo' => ['10 a 500', $block(note: '         x         ')],
            'motivo longo demais' => ['10 a 500', $block(note: str_repeat('a', 501))],
            'motivo público fora da lista' => ['Escolha o motivo', $block(reason: 'porque sim')],
            'valor zero' => ['maior que zero', $block(cents: 0)],
            'valor negativo' => ['maior que zero', $block(cents: -1)],
            'valor sem valor' => ['maior que zero', $block(cents: null)],
            'total com valor' => ['só ele tem valor', $block(type: BlockType::Total)],
            'bloquear a própria conta' => ['própria conta', function (): void {
                $this->block($this->marina, BlockType::Total, operator: $this->marina);
            }],
            'desbloquear a própria conta' => ['própria conta', function (AccountBlock $existing): void {
                $this->releaseBlock($existing, $this->marina);
            }],
            'desbloquear sem motivo' => ['10 a 500', function (AccountBlock $existing, User $operator): void {
                app(AccountBlockService::class)->release($existing, 'curto', $operator, $this->justConfirmed());
            }],
            'bloqueio que nasceu de um caso' => ['resultado do caso', function (AccountBlock $existing, User $operator): void {
                $existing->origin_type = 'pix_med_case';
                $this->releaseBlock($existing, $operator);
            }],
        ];
    }

    public function test_the_same_block_is_released_only_once(): void
    {
        $block = $this->block($this->marina, BlockType::Amount, 40000);
        $stale = AccountBlock::query()->findOrFail($block->id);
        $this->releaseBlock($block);

        $this->assertSame(BlockStatus::Released, $block->refresh()->status);
        $this->expectExceptionMessage('já foi encerrado');
        $this->releaseBlock($stale);
    }

    /**
     * Cada pessoa do grupo com um bloqueio de um tipo, uma delas com lance já retido, e todas com parcela vencendo.
     */
    public function test_the_day_closes_and_the_assembly_happens_with_blocked_people_in_the_group(): void
    {
        $consortium = app(ConsortiumService::class);
        $group = $consortium->openGroup('Grupo de teste', 120000, 6, 6, app(BusinessDate::class)->today()->addDays(10));
        $people = [];

        foreach ([[BlockType::Total, null], [BlockType::Outbound, null], [BlockType::Amount, 9_000_000]] as [$type, $cents]) {
            $people[] = $person = $this->holderWithAccount("Pessoa {$type->value}", 500000);
            $quota = $consortium->join($this->walletOf($person), $group->refresh(), 6);
            app(BidService::class)->place($quota, 1, 'lance');
            $this->installment($this->borrow($person), 1)->update(['due_date' => app(BusinessDate::class)->today()->addDay()]);
            $this->block($person, $type, $cents);
        }

        $this->advance(12);

        $this->assertSame(1, ConsortiumAssembly::query()->where('consortium_group_id', $group->id)->count());
        $this->assertSame(0, app(BusinessDate::class)->daysLate());
        $this->assertBankInvariants();
    }
}
