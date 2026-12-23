<?php

declare(strict_types=1);

namespace Tests\Feature\Statement;

use App\Models\User;
use App\Services\Bank\RecentConfirmation;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WithHolders;
use Tests\TestCase;

final class StatementScreenTest extends TestCase
{
    use RefreshDatabase;
    use WithHolders;

    public function test_both_sides_see_the_transfer_with_their_own_balance(): void
    {
        $marina = $this->holderWithAccount('Marina Costa', 50000);
        $bruno = $this->holderWithAccount('Bruno Dias', 200);
        $confirmation = RecentConfirmation::from(now()->getTimestamp());
        $this->assertNotNull($confirmation);
        app(WalletService::class)->transfer($this->walletOf($marina), $this->walletOf($bruno), 12345, 'k1', $confirmation);

        $this->statement($marina)->assertSeeInOrder(['Transferência para Bruno Dias', '- R$ 123,45', 'R$ 376,55', 'Depósito', '+ R$ 500,00']);
        $this->statement($bruno)
            ->assertSeeInOrder(['Transferência de Marina Costa', '+ R$ 123,45', 'R$ 125,45'])
            ->assertDontSee('376,55');
    }

    public function test_an_account_without_movement_says_so(): void
    {
        $this->statement($this->holderWithAccount())->assertSee('Nenhum lançamento');
    }

    /**
     * @return TestResponse<Response>
     */
    private function statement(User $user): TestResponse
    {
        return $this->actingAs($user)->get('/extrato')->assertOk();
    }
}
