<?php

declare(strict_types=1);

namespace App\Livewire\Operator;

use App\Livewire\Concerns\MovesMoney;
use App\Services\Bank\OperatorDecision;
use App\Services\Bank\RecentConfirmation;
use Closure;
use Livewire\Attributes\Locked;
use Livewire\WithPagination;

/**
 * Fila de casos com um aberto por vez, onde o operador escreve o motivo e decide.
 */
trait DecidesCases
{
    use MovesMoney;
    use WithPagination;

    private const int PER_PAGE = 20;

    #[Locked]
    public ?int $openId = null;

    #[Locked]
    public string $done = '';

    public string $note = '';

    public function open(int $id): void
    {
        $this->openId = $this->openId === $id ? null : $id;
        $this->done = '';
        $this->reset('note');
        $this->resetValidation();
        $this->opened();
    }

    /**
     * @param  Closure(RecentConfirmation): mixed  $decision
     */
    private function decide(Closure $decision, string $done): void
    {
        $confirmation = $this->confirmation();

        if (is_null($confirmation)) {
            return;
        }

        $this->validate(['note' => OperatorDecision::NOTE_RULES], attributes: ['note' => 'motivo da decisão']);
        $this->limitActions('note');
        $this->moveMoney('note', fn () => $decision($confirmation));

        $this->reset('openId', 'note');
        $this->done = $done;
    }
}
