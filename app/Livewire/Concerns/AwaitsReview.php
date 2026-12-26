<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Exceptions\Fraud\OperationHeldException;
use Closure;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;

/**
 * Envio que pode ficar em conferência. Pede MovesMoney na mesma classe.
 */
trait AwaitsReview
{
    #[Locked]
    public ?string $answerBy = null;

    /**
     * Nulo quando a operação ficou em conferência: o prazo da resposta está em $answerBy.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T|null
     */
    protected function sendMoney(string $field, Closure $operation): mixed
    {
        return $this->moveMoney($field, function () use ($operation): mixed {
            try {
                return $operation();
            } catch (OperationHeldException $exception) {
                Log::channel('banking')->info('[INFO] operação em conferência', ['operation_key' => $this->operationKey, 'message' => $exception->getMessage()]);
                $this->answerBy = $exception->answerBy;

                return null;
            }
        });
    }
}
