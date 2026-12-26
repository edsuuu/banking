<?php

declare(strict_types=1);

namespace Tests\Feature\Receipt;

use App\Models\LedgerTransaction;
use App\Models\User;
use App\Services\Bank\RecentConfirmation;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class ReceiptTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    private User $marina;

    private User $bruno;

    private LedgerTransaction $transfer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-23 15:04:05');
        $this->marina = $this->holderWithAccount('Marina Costa', 50000);
        $this->bruno = $this->holderWithAccount('Bruno Dias');
        $confirmation = RecentConfirmation::from(now()->getTimestamp());
        $this->assertNotNull($confirmation);
        $this->transfer = app(WalletService::class)->transfer($this->walletOf($this->marina), $this->walletOf($this->bruno), 12345, 'k1', $confirmation);
    }

    public function test_both_sides_open_the_same_receipt(): void
    {
        foreach ([$this->marina, $this->bruno] as $user) {
            $this->actingAs($user)->get("/comprovante/{$this->transfer->id}")
                ->assertOk()
                ->assertSeeInOrder(['Transferência', 'R$ 123,45', 'Marina Costa', (string) $this->walletOf($this->marina)->number, 'Bruno Dias', (string) $this->walletOf($this->bruno)->number])
                ->assertSee('23/12/2026')
                ->assertSee('15:04:05')
                ->assertSee($this->transfer->identifier())
                ->assertSeeText($this->transfer->authenticationCode())
                ->assertDontSee('376,55');
        }
    }

    public function test_the_receipt_of_someone_else_and_one_that_does_not_exist_get_404(): void
    {
        $this->actingAs($this->holderWithAccount('Clara Mota', 100));

        $this->get("/comprovante/{$this->transfer->id}")->assertNotFound()->assertDontSee('Marina');
        $this->get('/comprovante/999999')->assertNotFound();
        $this->get('/comprovante/abc')->assertNotFound();
        $this->get('/comprovante/99999999999999999999999')->assertNotFound();
    }

    public function test_the_deposit_says_where_the_money_came_from(): void
    {
        $deposit = LedgerTransaction::query()->where('kind', 'deposit')->sole();

        $this->actingAs($this->marina)->get("/comprovante/{$deposit->id}")
            ->assertOk()
            ->assertSeeInOrder(['Depósito', 'R$ 500,00', 'Fora do banco', 'Marina Costa']);
    }

    public function test_the_authentication_code_is_stable_and_changes_when_the_amount_changes(): void
    {
        $code = $this->transfer->authenticationCode();
        $this->assertMatchesRegularExpression('/^([0-9A-F]{4}\.){7}[0-9A-F]{4}$/', $code);

        $transaction = LedgerTransaction::query()->with('entries')->findOrFail($this->transfer->id);
        $this->assertSame($code, $transaction->authenticationCode());

        foreach ($transaction->entries as $entry) {
            $entry->amount_cents += $entry->amount_cents > 0 ? 1 : -1;
        }

        $this->assertNotSame($code, $transaction->authenticationCode());
    }
}
