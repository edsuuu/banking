<?php

declare(strict_types=1);

namespace Tests\Corrida;

use App\Domain\Loans\AmortizationSystem;
use App\Domain\Pix\PixKeyType;
use App\Models\BankAccount;
use App\Models\ConsortiumGroup;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalMethod;
use App\Services\Bank\BusinessDate;
use App\Services\Bank\RecentConfirmation;
use App\Services\Cards\CardPurchaseService;
use App\Services\Cards\CardService;
use App\Services\Consortium\ConsortiumService;
use App\Services\Loans\LoanService;
use App\Services\Pix\PixKeyService;
use App\Services\Wallet\WalletService;
use RuntimeException;
use Tests\Concerns\WithHolders;

/**
 * Um banco em funcionamento: gente com saldo, chave Pix e conta para saque, devedores com parcela atrasada dois
 * grupos de consórcio e cartões em uso. Vem tudo pelos serviços da tela.
 */
trait WithBankWorld
{
    use WithHolders;

    /**
     * @return list<int> as carteiras
     */
    protected function bankWorld(): array
    {
        $users = [];

        foreach (range(1, 8) as $number) {
            $users[] = $this->holderWithBankDetails("Pessoa {$number}", 2_000_000);
        }

        foreach (range(1, 4) as $number) {
            $users[] = $debtor = $this->holderWithBankDetails("Devedor {$number}", 0);
            $confirmation = $this->recentConfirmation();

            foreach ([1, 2] as $loanNumber) {
                $loan = app(LoanService::class)->contract($this->walletOf($debtor), AmortizationSystem::Price, 300000, 12, "mundo-{$number}-{$loanNumber}", $confirmation);
                // Gasta por saque, que não tem limite noturno: a corrida roda a qualquer hora.
                app(WalletService::class)->processWithdrawal(app(WalletService::class)->requestWithdrawal(
                    $this->walletOf($debtor),
                    $loan->principal_cents - $loan->iofCents(),
                    (int) WithdrawalMethod::query()->where('code', 'pix')->value('id'),
                    BankAccount::query()->where('business_id', $debtor->business_id)->sole(),
                    "gasto-{$number}-{$loanNumber}",
                    $confirmation,
                ));
            }
        }

        $businessDate = app(BusinessDate::class);
        $businessDate->advance(45);
        $this->artisan('bank:run-day')->assertExitCode(0);

        $wallets = array_map(fn (User $user): Wallet => $this->walletOf($user), $users);
        $this->group('Longo', 120000, 12, array_slice($wallets, 0, 6));
        $this->group('Curto', 60000, 3, array_slice($wallets, 6, 3));

        foreach (array_slice($users, 0, 8) as $user) {
            $this->cardInUse($user);
        }

        return array_map(fn (Wallet $wallet): int => $wallet->id, $wallets);
    }

    protected function recentConfirmation(): RecentConfirmation
    {
        return RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('Confirmação vencida.');
    }

    private function holderWithBankDetails(string $name, int $cents): User
    {
        $user = $this->holderWithAccount($name, $cents);

        BankAccount::query()->create([
            'business_id' => $user->business_id,
            'bank_code' => '001',
            'bank_name' => 'Banco do Brasil',
            'agency' => '1234',
            'account' => '56789-0',
            'holder_name' => $name,
            'holder_document' => '52998224725',
            'is_active' => true,
        ]);

        foreach ([PixKeyType::Email, PixKeyType::Random] as $type) {
            app(PixKeyService::class)->register($this->walletOf($user), $type);
        }

        return $user;
    }

    /**
     * Uma compra em três vezes já na fatura e outra que a loja ainda não confirmou.
     */
    private function cardInUse(User $user): void
    {
        $card = app(CardService::class)->order($this->walletOf($user), $user);
        $purchases = app(CardPurchaseService::class);

        $purchases->capture($purchases->authorize($card, 'Mercado da Vila', 30000, 3, 'mundo-confirmada'));
        $purchases->authorize($card, 'Livraria Central', 5000, 1, 'mundo-autorizada');
    }

    /**
     * @param  list<Wallet>  $wallets
     */
    private function group(string $name, int $creditCents, int $months, array $wallets): ConsortiumGroup
    {
        $consortium = app(ConsortiumService::class);
        $group = $consortium->openGroup($name, $creditCents, $months, count($wallets), app(BusinessDate::class)->today()->addDays(10));

        foreach ($wallets as $wallet) {
            $consortium->join($wallet, $group->refresh(), $months);
        }

        return $group;
    }
}
