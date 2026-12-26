<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Pix;

use App\Domain\Pix\PixKeyType;
use App\Exceptions\Wallet\WalletException;
use App\Models\Wallet;
use App\Services\Pix\PixKeyService;
use Tests\Corrida\Scenario;

final readonly class RegisterKey implements Scenario
{
    public function __construct(private PixKeyService $keys) {}

    /**
     * @param  array{wallet_ids: list<int>, type: string}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        try {
            $this->keys->register(Wallet::query()->findOrFail($arguments['wallet_ids'][$index]), PixKeyType::from($arguments['type']));
        } catch (WalletException $exception) {
            return ['outcome' => str_contains($exception->getMessage(), 'outra conta') ? 'de outra conta' : 'recusada'];
        }

        return ['outcome' => 'cadastrada'];
    }
}
