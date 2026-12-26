<?php

declare(strict_types=1);

namespace App\Livewire\Statement;

use App\Domain\Money;
use App\Livewire\Concerns\MovesMoney;
use App\Models\Wallet;
use App\Services\Bank\BusinessDate;
use App\Services\Wallet\Queries\StatementFilter;
use App\Services\Wallet\Queries\StatementService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class Index extends Component
{
    use MovesMoney;
    use WithPagination;

    private const int LINES_PER_SHEET = 50;

    private const string DEFAULT_PERIOD = '30';

    private const array PERIODS = ['today' => 'Hoje', '7' => '7 dias', '30' => '30 dias', 'custom' => 'Datas'];

    private const array DIRECTIONS = ['' => 'Tudo', 'credit' => 'Entradas', 'debit' => 'Saídas'];

    #[Url(as: 'periodo')]
    public string $period = self::DEFAULT_PERIOD;

    #[Url(as: 'de')]
    public string $from = '';

    #[Url(as: 'ate')]
    public string $to = '';

    #[Url(as: 'sentido')]
    public string $direction = '';

    #[Url(as: 'tipo')]
    public string $kind = '';

    public bool $showsEveryLine = false;

    public function mount(): void
    {
        $this->keepKnownFilters();
    }

    public function updated(string $property): void
    {
        $this->keepKnownFilters();
        $this->showsEveryLine = false;
        $this->resetPage();
    }

    public function updatingPeriod(string $period): void
    {
        if ($period !== 'custom' || ! in_array($this->period, ['today', '7', '30'], true)) {
            return;
        }

        [$start, $end] = $this->presetPeriod();
        $this->from = $start->toDateString();
        $this->to = $end->toDateString();
    }

    public function clearFilters(): void
    {
        $this->reset('period', 'from', 'to', 'direction', 'kind', 'showsEveryLine');
        $this->resetErrorBag();
        $this->resetPage();
    }

    public function printAll(): void
    {
        $this->showsEveryLine = true;
        $this->resetPage();
        $this->js('window.print()');
    }

    public function export(StatementService $statement): StreamedResponse
    {
        $wallet = $this->account();
        $filter = $this->filter();
        $summary = $statement->summary($wallet, $filter);
        // ponytail: o período inteiro vai para a memória; trocar por cursor() se passar de dezenas de milhares de linhas.
        $entries = $statement->lines($wallet, $filter)->get()->reverse();

        return response()->streamDownload(function () use ($entries, $filter, $summary): void {
            $file = fopen('php://output', 'wb');

            if ($file === false) {
                return;
            }

            fwrite($file, "\u{FEFF}");
            $this->writeRow($file, ['Data', 'Tipo', 'Histórico', 'Débito', 'Crédito', 'Saldo', 'Identificador']);
            $this->writeRow($file, [$filter->start->format('d/m/Y'), '', 'Saldo inicial', '', '', Money::digits($summary['opening']), '']);

            foreach ($entries as $entry) {
                $amount = Money::digits(abs($entry->amount_cents));

                $this->writeRow($file, [
                    $entry->transaction->business_date->format('d/m/Y'),
                    $entry->transaction->type->label ?? '',
                    $entry->memo,
                    $entry->isCredit() ? '' : $amount,
                    $entry->isCredit() ? $amount : '',
                    $entry->balanceAfter(),
                    $entry->transaction->identifier(),
                ]);
            }

            $this->writeRow($file, [$filter->end->format('d/m/Y'), '', 'Saldo final', '', '', Money::digits($summary['closing']), '']);
            fclose($file);
        }, "extrato-{$filter->start->toDateString()}-a-{$filter->end->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Texto que começa como fórmula, e não é número, ganha um apóstrofo: a planilha mostra em vez de calcular.
     *
     * @param  resource  $file
     * @param  list<string>  $row
     */
    private function writeRow($file, array $row): void
    {
        $safe = array_map(fn (string $cell): string => preg_match('/^[=+\-@\t\r](?![\d.,]+$)/', $cell) === 1 ? "'{$cell}" : $cell, $row);

        fputcsv($file, $safe, ';', '"', '', "\r\n");
    }

    private function keepKnownFilters(): void
    {
        if (! array_key_exists($this->period, self::PERIODS)) {
            $this->period = self::DEFAULT_PERIOD;
        }

        if (! array_key_exists($this->direction, self::DIRECTIONS)) {
            $this->direction = '';
        }
    }

    /**
     * @throws ValidationException
     */
    private function filter(): StatementFilter
    {
        [$start, $end] = $this->period === 'custom' ? $this->customPeriod() : $this->presetPeriod();
        $direction = match ($this->direction) {
            'credit' => 'credit',
            'debit' => 'debit',
            default => null,
        };

        return new StatementFilter($start, $end, $direction, $this->kind === '' ? null : $this->kind);
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function presetPeriod(): array
    {
        $today = app(BusinessDate::class)->today();
        $days = $this->period === 'today' ? 1 : (int) $this->period;

        return [$today->subDays($days - 1), $today];
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     *
     * @throws ValidationException
     */
    private function customPeriod(): array
    {
        $dates = $this->validate(
            ['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']],
            ['to.after_or_equal' => 'A data final vem antes da inicial.', 'required' => 'Informe a data.', 'date_format' => 'Informe uma data válida.'],
        );

        return [CarbonImmutable::parse($dates['from']), CarbonImmutable::parse($dates['to'])];
    }

    /**
     * @return array<string, mixed>
     */
    private function sheet(StatementService $statement, Wallet $wallet): array
    {
        try {
            $filter = $this->filter();
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return ['hasPeriod' => false];
        }

        $lines = $statement->lines($wallet, $filter);
        $entries = $lines->paginate($this->showsEveryLine ? max(1, $lines->count()) : self::LINES_PER_SHEET);

        return [
            'hasPeriod' => true,
            'entries' => $entries,
            'summary' => array_map(Money::label(...), $statement->summary($wallet, $filter)),
            'periodText' => $filter->start->equalTo($filter->end) ? $filter->end->format('d/m/Y') : "{$filter->start->format('d/m/Y')} a {$filter->end->format('d/m/Y')}",
        ];
    }

    public function render(StatementService $statement): View
    {
        $wallet = $this->account();
        $kinds = $statement->kinds($wallet);

        return view('livewire.statement.index', [
            'wallet' => $wallet,
            'holderName' => $wallet->business->holderName(),
            'periods' => self::PERIODS,
            'directions' => self::DIRECTIONS,
            'kinds' => $kinds,
            'hasMovement' => $kinds !== [],
            'isNarrowed' => $this->direction !== '' || $this->kind !== '',
            ...$this->sheet($statement, $wallet),
        ]);
    }
}
