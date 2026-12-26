<?php

declare(strict_types=1);

namespace App\Services\Fraud;

use App\Domain\Fraud\FraudOperation;
use App\Models\Wallet;

final readonly class ScreenedOperation
{
    public string $requestKey;

    /**
     * @param  string  $requestKey  a chave que a operação usa no livro-caixa
     * @param  array<string, int|string|null>  $payload  o bastante para executar depois: to_wallet_id diz a conta de destino deste banco, e external_key a chave de outro
     */
    public function __construct(
        public Wallet $wallet,
        public FraudOperation $operation,
        string $requestKey,
        public int $cents,
        public array $payload,
    ) {
        $this->requestKey = mb_trim($requestKey);
    }

    /**
     * Quem recusa a chave vazia é o serviço da operação, como sempre. Aqui ela só não pode virar uma análise.
     */
    public function isPossible(): bool
    {
        return $this->cents > 0 && ! str_ends_with($this->requestKey, ':') && mb_strlen($this->requestKey) <= 191;
    }
}
