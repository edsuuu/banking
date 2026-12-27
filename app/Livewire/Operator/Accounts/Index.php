<?php

declare(strict_types=1);

namespace App\Livewire\Operator\Accounts;

use App\Domain\Accounts\HolderFormat;
use App\Domain\Blocks\BlockStatus;
use App\Livewire\Concerns\ActsAsOperator;
use App\Models\AccountBlock;
use App\Models\Wallet;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use ActsAsOperator;
    use WithPagination;

    private const int PER_PAGE = 20;

    private const int MAX_SEARCH = 100;

    // Fora do endereço: nome e documento de cliente não ficam no histórico do navegador nem no log do servidor.
    public string $search = '';

    #[Url(as: 'bloqueadas')]
    public bool $onlyBlocked = false;

    public function updated(): void
    {
        $this->resetPage();
    }

    /**
     * ponytail: o nome e o documento do titular saem de consulta por linha, no máximo 20 por página. Se a página crescer,
     * o Business passa a ler o titular da relação já carregada.
     *
     * @return LengthAwarePaginator<int, Wallet>
     */
    private function wallets(): LengthAwarePaginator
    {
        $search = mb_substr(mb_trim($this->search), 0, self::MAX_SEARCH);
        $blocked = AccountBlock::query()->select('wallet_id')->where('status', BlockStatus::Active);

        return Wallet::query()
            ->with('business')
            ->whereNotNull('opened_at')
            ->when($this->onlyBlocked, fn (Builder $query): Builder => $query->whereIn('id', $blocked))
            ->when($search !== '', fn (Builder $query): Builder => $query->where(fn (Builder $match): Builder => $match
                ->where('number', $search)
                ->orWhereHas('business.users', fn (Builder $user): Builder => $user
                    ->whereLike('name', '%'.addcslashes($search, '%_\\').'%')
                    ->orWhere('email', mb_strtolower($search))
                    ->orWhere('document', HolderFormat::document($search)))))
            ->latest('id')
            ->paginate(self::PER_PAGE);
    }

    public function render(): View
    {
        $wallets = $this->wallets();
        $blocked = AccountBlock::query()->whereIn('wallet_id', $wallets->pluck('id'))->where('status', BlockStatus::Active)->pluck('wallet_id')->all();

        return view('livewire.operator.accounts.index', [
            'wallets' => $wallets,
            'rows' => array_map(fn (Wallet $wallet): array => [
                'url' => route('operator.accounts.show', $wallet->id),
                'holder' => $wallet->business->holderName(),
                'document' => HolderFormat::maskedDocument($wallet->business->holderDocument()),
                'number' => $wallet->number,
                'openedOn' => $wallet->opened_at?->format('d/m/Y'),
                'isBlocked' => in_array($wallet->id, $blocked, true),
            ], $wallets->items()),
        ]);
    }
}
