<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use App\Domain\Accounts\AccountNumber;
use App\Domain\Ledger\AccountKind;
use App\Exceptions\Wallet\WalletException;
use App\Models\Address;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Ledger\LedgerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class OpenAccount
{
    /**
     * Um titular tem uma conta só. Repetir o pedido devolve a que já existe, sem mudar número, data ou endereço.
     *
     * @param  array<string, string|null>  $address
     *
     * @throws WalletException
     */
    public function open(User $user, array $address): Wallet
    {
        if (is_null($user->business_id) || blank($user->document) || blank($user->phone)) {
            throw new WalletException('Seu cadastro está sem CPF ou CNPJ, ou sem celular. Complete o cadastro para abrir a conta.');
        }

        return DB::transaction(function () use ($user, $address): Wallet {
            $wallet = Wallet::query()->firstOrCreate(['business_id' => $user->business_id]);

            $opened = Wallet::query()->whereKey($wallet->id)->whereNull('opened_at')->update([
                'branch' => AccountNumber::BRANCH,
                'number' => AccountNumber::fromSequence($wallet->id)->format(),
                'opened_at' => now(),
            ]);

            if ($opened === 1) {
                $this->createLedgerAccounts($wallet);
                Address::query()->updateOrCreate(['business_id' => $user->business_id, 'is_primary' => true], $address);
                Log::channel('banking')->info('[INFO] conta aberta', ['wallet_id' => $wallet->id, 'user_id' => $user->id]);
            }

            return $wallet->refresh();
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    private function createLedgerAccounts(Wallet $wallet): void
    {
        foreach ([AccountKind::Customer, AccountKind::Held, AccountKind::Pending] as $kind) {
            LedgerAccount::query()->create([
                'code' => "{$kind->value}:{$wallet->id}",
                'kind' => $kind,
                'wallet_id' => $wallet->id,
            ]);
        }

        // As contas do banco nascem aqui, na primeira abertura. Nascendo no meio de um pagamento, um pagamento recusado
        // as desfazia e, no MySQL, travava os outros que esperavam por elas.
        foreach (AccountKind::cases() as $kind) {
            if (! $kind->hasOwner()) {
                LedgerAccount::query()->firstOrCreate(['code' => $kind->value], ['kind' => $kind, 'allow_negative' => $kind->allowsNegative()]);
            }
        }
    }
}
