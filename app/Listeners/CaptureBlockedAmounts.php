<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Blocks\BlockStatus;
use App\Events\BusinessDayOpening;
use App\Exceptions\Wallet\WalletException;
use App\Models\AccountBlock;
use App\Models\Wallet;
use App\Services\Blocks\AccountBlockService;
use Illuminate\Support\Facades\Log;

final readonly class CaptureBlockedAmounts
{
    public function __construct(private AccountBlockService $blocks) {}

    public function handle(BusinessDayOpening $event): void
    {
        $waiting = Wallet::query()
            ->whereIn('id', AccountBlock::query()->select('wallet_id')->where('status', BlockStatus::Active)->where('pending_cents', '>', 0))
            ->lazyById();

        foreach ($waiting as $wallet) {
            $this->capture($wallet);
        }
    }

    private function capture(Wallet $wallet): void
    {
        try {
            $this->blocks->captureMissing($wallet);
        } catch (WalletException $exception) {
            Log::channel('banking')->error('[ERRO] valor bloqueado não foi separado', ['wallet_id' => $wallet->id, 'exception' => $exception]);
        }
    }
}
