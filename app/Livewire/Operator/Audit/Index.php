<?php

declare(strict_types=1);

namespace App\Livewire\Operator\Audit;

use App\Domain\Audit\AuditAction;
use App\Livewire\Concerns\ActsAsOperator;
use App\Models\AuditEvent;
use App\Models\Wallet;
use App\Services\Audit\AuditEventPresenter;
use App\Services\Audit\AuditTrail;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

final class Index extends Component
{
    use ActsAsOperator;
    use WithPagination;

    private const int PER_PAGE = 30;

    #[Url(as: 'evento')]
    public string $event = '';

    #[Url(as: 'conta')]
    public string $account = '';

    #[Url(as: 'de')]
    public string $from = '';

    #[Url(as: 'ate')]
    public string $to = '';

    /** @var array{count: int, last_hash: string, violations: list<string>} */
    #[Locked]
    public array $check;

    /**
     * ponytail: relê a corrente inteira a cada abertura, com a cabeça travada. Com muitas linhas, passa a mostrar o
     * resultado da última conferência do bank:audit.
     */
    public function mount(AuditTrail $trail): void
    {
        $this->check = $trail->check();
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, AuditEvent>
     */
    private function events(): LengthAwarePaginator
    {
        $from = $this->day($this->from);
        $to = $this->day($this->to);
        $account = mb_trim($this->account);

        return AuditEvent::query()
            ->when($this->event !== '', fn (Builder $query): Builder => $query->where('event', $this->event))
            ->when($account !== '', fn (Builder $query): Builder => $query->ofAccount((int) Wallet::query()->where('number', $account)->value('id')))
            ->when($from, fn (Builder $query, CarbonImmutable $day): Builder => $query->where('occurred_at', '>=', $this->instant($day)))
            ->when($to, fn (Builder $query, CarbonImmutable $day): Builder => $query->where('occurred_at', '<', $this->instant($day->addDay())))
            ->latest('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * O campo vem do navegador e do endereço: data que não existe é como não ter filtro.
     */
    private function day(string $date): ?CarbonImmutable
    {
        return CarbonImmutable::canBeCreatedFromFormat($date, 'Y-m-d') ? CarbonImmutable::parse($date)->startOfDay() : null;
    }

    // occurred_at é texto em UTC, num formato que ordena igual ao tempo.
    private function instant(CarbonImmutable $day): string
    {
        return $day->utc()->format('Y-m-d\TH:i:s.u\Z');
    }

    public function render(AuditEventPresenter $presenter): View
    {
        $events = $this->events();

        return view('livewire.operator.audit.index', [
            'events' => $events,
            'rows' => $presenter->rows($events->getCollection(), $this->operator()),
            'isFiltering' => $this->event.$this->account.$this->from.$this->to !== '',
            'actions' => AuditAction::cases(),
        ]);
    }
}
