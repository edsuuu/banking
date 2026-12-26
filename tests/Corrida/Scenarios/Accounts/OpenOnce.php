<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Accounts;

use App\Models\User;
use App\Services\Accounts\OpenAccount;
use Tests\Corrida\Scenario;

final readonly class OpenOnce implements Scenario
{
    public function __construct(private OpenAccount $openAccount) {}

    /**
     * @param  array{user_id: int, address: array<string, string>}  $arguments
     * @return array{outcome: string|null}
     */
    public function run(int $index, array $arguments): array
    {
        return ['outcome' => $this->openAccount->open(User::query()->findOrFail($arguments['user_id']), $arguments['address'])->number];
    }
}
