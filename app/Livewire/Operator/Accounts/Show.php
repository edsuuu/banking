<?php

declare(strict_types=1);

namespace App\Livewire\Operator\Accounts;

use App\Domain\Accounts\HolderFormat;
use App\Domain\Audit\AuditAction;
use App\Domain\Blocks\BlockStatus;
use App\Domain\Blocks\BlockType;
use App\Domain\Money;
use App\Livewire\Concerns\ActsAsOperator;
use App\Livewire\Concerns\MovesMoney;
use App\Models\AccountBlock;
use App\Models\AuditEvent;
use App\Models\PixMedCase;
use App\Models\Wallet;
use App\Services\Audit\AuditEventPresenter;
use App\Services\Audit\AuditTrail;
use App\Services\Bank\OperatorDecision;
use App\Services\Blocks\AccountBlockService;
use App\Services\Wallet\WalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Show extends Component
{
    use ActsAsOperator;
    use MovesMoney;

    private const int EVENTS_SHOWN = 20;

    #[Locked]
    public int $walletId = 0;

    #[Locked]
    public string $done = '';

    public string $type = 'outbound';

    public string $reason = 'security_check';

    public string $amount = '';

    public string $note = '';

    /** @var array<int, string> */
    public array $releaseNotes = [];

    public function mount(string|int $wallet, AccountBlockService $blocks, AuditTrail $trail): void
    {
        $this->walletId = (int) $wallet;
        $wallet = $this->wallet();

        $blocks->captureMissing($wallet);
        $trail->record(AuditAction::AccountViewed, $this->operator(), $wallet, $wallet->id);
    }

    public function block(AccountBlockService $blocks): void
    {
        $confirmation = $this->confirmation();

        if (is_null($confirmation)) {
            return;
        }

        $this->done = '';
        $this->validate([
            'type' => ['required', Rule::enum(BlockType::class)],
            'reason' => ['required', Rule::in(array_keys(config('blocks.reasons')))],
            'note' => OperatorDecision::NOTE_RULES,
        ], attributes: ['type' => 'tipo', 'reason' => 'motivo que a pessoa lê', 'note' => 'motivo da decisão']);
        $this->limitActions('note');

        $type = BlockType::from($this->type);
        $cents = $type === BlockType::Amount ? $this->cents('amount') : null;

        $this->moveMoney('note', fn () => $blocks->block($this->wallet(), $type, $this->reason, $this->note, $cents, $this->operator(), $confirmation));

        $this->reset('type', 'reason', 'amount', 'note');
        $this->done = 'Conta bloqueada. A pessoa já vê o aviso na tela da Conta.';
    }

    public function releaseBlock(int $blockId, AccountBlockService $blocks): void
    {
        $confirmation = $this->confirmation();

        if (is_null($confirmation)) {
            return;
        }

        $this->done = '';
        $field = "releaseNotes.{$blockId}";
        $this->validate([$field => OperatorDecision::NOTE_RULES], attributes: [$field => 'motivo da decisão']);
        $this->limitActions($field);

        $block = AccountBlock::query()->where('wallet_id', $this->walletId)->findOrFail($blockId);

        $this->moveMoney($field, fn () => $blocks->release($block, $this->releaseNotes[$blockId], $this->operator(), $confirmation));

        unset($this->releaseNotes[$blockId]);
        $this->done = 'Bloqueio encerrado. O que ele separava voltou para o saldo.';
    }

    private function wallet(): Wallet
    {
        return Wallet::query()->whereNotNull('opened_at')->findOrFail($this->walletId);
    }

    /**
     * Os bloqueios que nasceram de um Pix contestado em que quem lê pagou ou recebeu.
     *
     * @param  Collection<int, AccountBlock>  $blocks
     * @return list<int>
     */
    private function fromOwnCases(Collection $blocks): array
    {
        $businessId = $this->operator()->business_id;

        return array_values(PixMedCase::query()->with(['payer', 'receiver'])->whereIn('account_block_id', $blocks->modelKeys())->get()
            ->filter(fn (PixMedCase $case): bool => in_array($businessId, [$case->payer->business_id, $case->receiver->business_id], true))
            ->pluck('account_block_id')->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function row(AccountBlock $block, bool $isOwn, bool $isFromOwnCase): array
    {
        return [
            'id' => $block->id,
            'type' => $block->type->label(),
            'status' => $block->status->label(),
            'isActive' => $block->status === BlockStatus::Active,
            'reason' => $block->publicReason(),
            'note' => $isOwn || $isFromOwnCase ? null : $block->internal_note,
            'since' => $block->created_at->format('d/m/Y H:i'),
            'releasedAt' => $block->released_at?->format('d/m/Y H:i'),
            'releaseNote' => $isOwn || $isFromOwnCase ? null : $block->release_note,
            'amount' => is_null($block->amount_cents) || $isFromOwnCase ? null : Money::label($block->amount_cents),
            'pending' => $block->pending_cents > 0 ? Money::label($block->pending_cents) : null,
            'hasOrigin' => ! is_null($block->origin_type),
            'isFromOwnCase' => $isFromOwnCase,
        ];
    }

    public function render(WalletService $walletService, AuditEventPresenter $presenter): View
    {
        $wallet = $this->wallet();
        $business = $wallet->business;
        $isOwn = $wallet->business_id === $this->operator()->business_id;
        $blocks = AccountBlock::query()->where('wallet_id', $wallet->id)->orderBy('status')->latest('id')->get();
        $fromOwnCases = $this->fromOwnCases($blocks);

        return view('livewire.operator.accounts.show', [
            'holder' => $business->holderName(),
            'document' => HolderFormat::maskedDocument($business->holderDocument()),
            'account' => "Agência {$wallet->branch} · Conta {$wallet->number}",
            'openedOn' => $wallet->opened_at?->format('d/m/Y'),
            'balances' => [
                'Disponível' => Money::label($walletService->getAvailableBalance($wallet)),
                'Retido' => Money::label($walletService->getHeldBalance($wallet)),
                'A liberar' => Money::label($walletService->getPendingBalance($wallet)),
            ],
            'isOwn' => $isOwn,
            'blocks' => $blocks->map(fn (AccountBlock $block): array => $this->row($block, $isOwn, in_array($block->id, $fromOwnCases, true)))->all(),
            'types' => BlockType::cases(),
            'reasons' => config('blocks.reasons'),
            'events' => $isOwn ? [] : $presenter->rows(AuditEvent::query()->ofAccount($wallet->id)->latest('id')->limit(self::EVENTS_SHOWN)->get(), $this->operator()),
        ]);
    }
}
