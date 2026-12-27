<?php

declare(strict_types=1);

namespace App\Services\Bank;

use App\Console\Commands\BankAudit;
use App\Domain\Cards\DisputeStatus;
use App\Domain\Cards\PurchaseStatus;
use App\Domain\Fraud\ReviewStatus;
use App\Domain\Pix\MedStatus;
use App\Logging\CountErrors;
use App\Models\CardDispute;
use App\Models\CardPurchase;
use App\Models\FraudReview;
use App\Models\PixMedCase;
use App\Models\WithdrawalRequest;
use App\Services\Wallet\WalletService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Os números da tela Saúde. Lançamento conta pelo dia contábil; recusa, fila e erro, pelo relógio.
 */
final readonly class HealthReport
{
    private const int DAYS = 7;

    public function __construct(private BusinessDate $businessDate, private WalletService $wallets) {}

    /**
     * Cada lançamento move o que entra nas contas dele, e não a soma das duas pontas.
     *
     * @return list<array{label: string, today: int, week: int, todayCents: int, weekCents: int}>
     */
    public function movements(): array
    {
        $today = $this->businessDate->today()->toDateString();

        return array_values(DB::table('ledger_transactions')
            ->join('ledger_entries', 'ledger_entries.ledger_transaction_id', '=', 'ledger_transactions.id')
            ->join('transaction_types', 'transaction_types.code', '=', 'ledger_transactions.kind')
            ->where('ledger_entries.amount_cents', '>', 0)
            ->where('business_date', '>=', $this->businessDate->today()->subDays(self::DAYS - 1)->toDateString())
            ->groupBy('transaction_types.label')
            ->orderBy('transaction_types.label')
            ->selectRaw('transaction_types.label, count(distinct ledger_transactions.id) as week, sum(ledger_entries.amount_cents) as week_cents')
            ->selectRaw('count(distinct case when business_date = ? then ledger_transactions.id end) as today', [$today])
            ->selectRaw('sum(case when business_date = ? then ledger_entries.amount_cents else 0 end) as today_cents', [$today])
            ->get()
            ->map(fn (stdClass $row): array => [
                'label' => (string) $row->label,
                'today' => (int) $row->today,
                'week' => (int) $row->week,
                'todayCents' => (int) $row->today_cents,
                'weekCents' => (int) $row->week_cents,
            ])->all());
    }

    /**
     * @return list<array{label: string, today: int, week: int}>
     */
    public function refusals(): array
    {
        return [
            $this->refused('Triagem antifraude', FraudReview::query()->where('status', ReviewStatus::Denied)),
            $this->refused('Compras no cartão', CardPurchase::query()->where('status', PurchaseStatus::Declined)),
        ];
    }

    /**
     * @return array{withdrawals: int, bids: int, blocks: int, reviews: int, others: int}
     */
    public function held(): array
    {
        return $this->wallets->getHeldByReason();
    }

    /**
     * @return list<array{label: string, total: int, oldest: CarbonInterface|null}>
     */
    public function queues(): array
    {
        return [
            $this->queue('Operações em conferência', FraudReview::query()->where('status', ReviewStatus::Pending)),
            $this->queue('Pix contestados', PixMedCase::query()->where('status', MedStatus::Analysing)),
            $this->queue('Compras contestadas', CardDispute::query()->where('status', DisputeStatus::Open)),
            $this->queue('Saques esperando', WithdrawalRequest::query()->whereNotNull('ledger_transaction_id')->where('status', 'pending')),
        ];
    }

    /**
     * @return array{waiting: int, oldest: CarbonInterface|null, failed: int}
     */
    public function jobs(): array
    {
        $oldest = DB::table('jobs')->min('created_at');

        return [
            'waiting' => DB::table('jobs')->count(),
            'oldest' => is_null($oldest) ? null : CarbonImmutable::createFromTimestamp((int) $oldest, config('app.timezone')),
            'failed' => DB::table('failed_jobs')->count(),
        ];
    }

    /**
     * @return array<string, int>
     */
    public function errors(): array
    {
        return CountErrors::today();
    }

    /**
     * @return array{lastDay: CarbonInterface, daysLate: int}
     */
    public function routine(): array
    {
        return [
            'lastDay' => CarbonImmutable::parse((string) DB::table('bank_settings')->value('last_run_date')),
            'daysLate' => $this->businessDate->daysLate(),
        ];
    }

    /**
     * O último bank:audit que rodou, pela linha de comando ou pelo botão. Nulo quando nunca rodou.
     *
     * @return array{at: string, total: int, violations: list<string>}|null
     */
    public function audit(): ?array
    {
        return Cache::get(BankAudit::LAST_RESULT);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $refused
     * @return array{label: string, today: int, week: int}
     */
    private function refused(string $label, Builder $refused): array
    {
        return [
            'label' => $label,
            'today' => (clone $refused)->where('created_at', '>=', today())->count(),
            'week' => $refused->where('created_at', '>=', today()->subDays(self::DAYS - 1))->count(),
        ];
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $waiting
     * @return array{label: string, total: int, oldest: CarbonInterface|null}
     */
    private function queue(string $label, Builder $waiting): array
    {
        $oldest = (clone $waiting)->min('created_at');

        return ['label' => $label, 'total' => $waiting->count(), 'oldest' => is_null($oldest) ? null : CarbonImmutable::parse((string) $oldest)];
    }
}
