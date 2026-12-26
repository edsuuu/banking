<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Ledger\AccountKind;
use App\Domain\Ledger\Posting;
use App\Models\Business;
use App\Models\LedgerAccount;
use App\Models\Wallet;
use App\Services\Ledger\LedgerService;

trait WithLedgerAccounts
{
    protected function openAccount(int $openingCents = 0): string
    {
        $wallet = Wallet::query()->create(['business_id' => Business::query()->create()->id]);
        $code = "customer:{$wallet->id}";

        LedgerAccount::query()->create(['code' => $code, 'kind' => AccountKind::Customer, 'wallet_id' => $wallet->id]);

        if ($openingCents > 0) {
            app(LedgerService::class)->post("abertura-{$code}", 'deposit', (new Posting)
                ->debit('settlement', $openingCents, 'Depósito')
                ->credit($code, $openingCents, 'Depósito'));
        }

        return $code;
    }

    protected function balance(string $accountCode): int
    {
        return LedgerAccount::query()->where('code', $accountCode)->sole()->balance_cents;
    }
}
