<?php

declare(strict_types=1);

namespace App\Services\Wallet\Contracts;

use App\Models\Wallet;
use App\Models\WalletHold;
use DateTimeInterface;

interface HoldServiceInterface
{
    public function createHold(Wallet $wallet, int $cents, string $reason, string $key, ?DateTimeInterface $expiresAt = null): WalletHold;

    public function releaseHold(WalletHold $hold): void;

    public function expireHolds(): int;
}
