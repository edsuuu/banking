<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class DesignSystem extends Component
{
    private const array COLORS = [
        'paper' => 'Folha',
        'paper-raised' => 'Folha por cima',
        'rule' => 'Pauta',
        'rule-strong' => 'Borda de campo',
        'ink' => 'Tinta',
        'ink-soft' => 'Tinta de apoio',
        'ink-mute' => 'Tinta fraca',
        'action' => 'Ação',
        'debit' => 'Débito e erro',
        'ok' => 'Concluído',
        'warn' => 'Atenção',
        'sim' => 'Simulador',
    ];

    /**
     * Partidas montadas na memória: a página não lê nem grava lançamento.
     *
     * @return list<LedgerEntry>
     */
    private function entries(): array
    {
        $lines = [
            [4, '2026-12-23', 'Depósito pelo simulador', 25000, 162950],
            [3, '2026-12-22', 'Transferência para João Silva', -12050, 137950],
            [2, '2026-12-22', 'Transferência de Maria Aparecida dos Santos Figueiredo de Albuquerque Cavalcanti', 100000, 150000],
            [1, '2026-12-21', 'Depósito inicial de exemplo', 50000, 50000],
        ];

        return array_map(function (array $line): LedgerEntry {
            [$id, $date, $memo, $cents, $balance] = $line;
            $transaction = (new LedgerTransaction)->forceFill(['id' => $id, 'business_date' => CarbonImmutable::parse($date)]);

            return (new LedgerEntry)
                ->forceFill(['id' => $id, 'ledger_transaction_id' => $id, 'memo' => $memo, 'amount_cents' => $cents, 'balance_after_cents' => $balance])
                ->setRelation('transaction', $transaction);
        }, $lines);
    }

    public function render(): View
    {
        return view('components.design-system', ['colors' => self::COLORS, 'entries' => $this->entries()]);
    }
}
