<?php

declare(strict_types=1);

namespace Tests\Feature\Statement;

use App\Livewire\Statement\Index;
use App\Models\User;
use App\Services\Bank\RecentConfirmation;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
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
        $this->transfer($marina, $bruno, 12345);

        $this->statement($marina)->assertSeeInOrder(['Transferência para Bruno Dias', '− 123,45', '376,55', 'Depósito', '+ 500,00', '500,00']);
        $this->statement($bruno)
            ->assertSeeInOrder(['Transferência de Marina Costa', '+ 123,45', '125,45'])
            ->assertDontSee('376,55');
    }

    public function test_an_account_without_movement_says_so(): void
    {
        $this->statement($this->holderWithAccount())->assertSee('Nenhum lançamento ainda');
    }

    public function test_the_summary_follows_the_period_and_not_the_other_filters(): void
    {
        $this->travelTo('2026-12-01 10:00:00');
        $marina = $this->holderWithAccount('Marina Costa', 50000);
        $this->travelTo('2026-12-23 10:00:00');
        $this->transfer($marina, $this->holderWithAccount('Bruno Dias'), 12345);

        $closing = ['Saldo inicial', 'R$ 500,00', 'Entradas', 'R$ 0,00', 'Saídas', 'R$ 123,45', 'Saldo final', 'R$ 376,55'];

        $this->screen($marina)
            ->assertSeeInOrder(['Saldo inicial', 'R$ 0,00', 'Entradas', 'R$ 500,00', 'Saídas', 'R$ 123,45', 'Saldo final', 'R$ 376,55'])
            ->set('period', 'today')
            ->assertSeeHtmlInOrder($closing)
            ->assertDontSee('+ 500,00')
            ->set('direction', 'credit')
            ->assertSeeHtmlInOrder($closing)
            ->assertSee('Nenhum lançamento com esses filtros')
            ->call('clearFilters')
            ->assertSee('+ 500,00');
    }

    public function test_a_custom_period_starts_from_the_current_one_and_refuses_a_wrong_order(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $this->screen($this->holderWithAccount('Marina Costa', 50000))
            ->set('period', 'custom')
            ->assertSet('from', '2026-11-24')
            ->assertSet('to', '2026-12-23')
            ->assertSee('+ 500,00')
            ->set('from', '2026-12-24')
            ->assertHasErrors('to')
            ->assertSee('A data final vem antes da inicial.')
            ->assertDontSee('+ 500,00')
            ->set('from', 'ontem')
            ->assertHasErrors('from');
    }

    public function test_what_the_browser_invents_as_filter_falls_back_to_the_default(): void
    {
        Livewire::withQueryParams(['periodo' => 'sempre', 'sentido' => 'lado'])
            ->actingAs($this->holderWithAccount('Marina Costa', 50000))
            ->test(Index::class)
            ->assertSet('period', '30')
            ->assertSet('direction', '')
            ->assertSee('+ 500,00');
    }

    public function test_the_file_has_the_same_numbers_as_the_screen(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $marina = $this->holderWithAccount('Marina Costa', 50000);
        $this->transfer($marina, $this->holderWithAccount('Bruno Dias'), 12345);

        $screen = $this->screen($marina)->call('export')->assertFileDownloaded('extrato-2026-11-24-a-2026-12-23.csv');
        $lines = array_map(
            fn (string $line): array => str_getcsv($line, ';', '"', ''),
            explode("\r\n", trim(base64_decode($screen->effects['download']['content']), "\r\n\u{FEFF}")),
        );

        $this->assertSame(['Data', 'Tipo', 'Histórico', 'Débito', 'Crédito', 'Saldo', 'Identificador'], $lines[0]);
        $this->assertSame(['24/11/2026', '', 'Saldo inicial', '', '', '0,00', ''], $lines[1]);
        $this->assertSame(['23/12/2026', 'Depósito', 'Depósito', '', '500,00', '500,00'], array_slice($lines[2], 0, 6));
        $this->assertSame(['23/12/2026', 'Transferência', 'Transferência para Bruno Dias', '123,45', '', '376,55'], array_slice($lines[3], 0, 6));
        $this->assertSame(['23/12/2026', '', 'Saldo final', '', '', '376,55', ''], $lines[4]);
        $this->assertCount(5, $lines);
    }

    public function test_a_name_that_looks_like_a_formula_is_only_text_in_the_file(): void
    {
        $marina = $this->holderWithAccount();
        app(WalletService::class)->deposit($this->walletOf($marina), 100, 'k1', '=HYPERLINK("http://x")');

        $content = base64_decode($this->screen($marina)->call('export')->effects['download']['content']);

        $this->assertStringContainsString('"\'=HYPERLINK(""http://x"")"', $content);
    }

    public function test_printing_brings_every_line_to_the_sheet(): void
    {
        $marina = $this->holderWithAccount();
        foreach (range(1, 60) as $number) {
            app(WalletService::class)->deposit($this->walletOf($marina), $number, "k{$number}", "Depósito número {$number}.");
        }

        $this->screen($marina)
            ->assertSee('Folha 1 de 2')
            ->assertDontSee('Depósito número 1.')
            ->call('printAll')
            ->assertSee('Depósito número 1.')
            ->assertDontSee('Folha 1 de');
    }

    private function transfer(User $from, User $to, int $cents): void
    {
        $confirmation = RecentConfirmation::from(now()->getTimestamp());
        $this->assertNotNull($confirmation);
        app(WalletService::class)->transfer($this->walletOf($from), $this->walletOf($to), $cents, 'k1', $confirmation);
    }

    /**
     * @return Testable<Index>
     */
    private function screen(User $user): Testable
    {
        return Livewire::actingAs($user)->test(Index::class);
    }

    /**
     * @return TestResponse<Response>
     */
    private function statement(User $user): TestResponse
    {
        return $this->actingAs($user)->get('/extrato')->assertOk();
    }
}
