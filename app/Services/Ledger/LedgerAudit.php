<?php

declare(strict_types=1);

namespace App\Services\Ledger;

use App\Domain\Money;
use Illuminate\Support\Facades\DB;
use stdClass;

final class LedgerAudit
{
    /**
     * Confere as cinco invariantes do livro-caixa e o limite dos cartões. Cada uma é uma consulta só, então vale mesmo
     * com lançamentos entrando enquanto a conferência roda.
     *
     * @return list<string> uma frase por violação; vazio quando tudo fecha
     */
    public function violations(): array
    {
        return [
            ...$this->transactionsThatDoNotClose(),
            ...$this->totalThatIsNotZero(),
            ...$this->storedBalancesThatDoNotMatch(),
            ...$this->runningBalancesThatDoNotMatch(),
            ...$this->negativeCustomers(),
            ...$this->cardsWithAnotherLimitInUse(),
        ];
    }

    /**
     * @return list<string>
     */
    private function transactionsThatDoNotClose(): array
    {
        return $this->describe(<<<'SQL'
            SELECT t.id, COUNT(e.id) AS entries, COALESCE(SUM(e.amount_cents), 0) AS total
            FROM ledger_transactions t
            LEFT JOIN ledger_entries e ON e.ledger_transaction_id = t.id
            GROUP BY t.id
            HAVING COUNT(e.id) = 0 OR SUM(e.amount_cents) <> 0
            ORDER BY t.id
            SQL, fn (stdClass $row): string => (int) $row->entries === 0
            ? "lançamento {$row->id} não tem partidas"
            : "lançamento {$row->id} não fecha em zero: sobra {$this->money($row->total)}");
    }

    /**
     * @return list<string>
     */
    private function totalThatIsNotZero(): array
    {
        $total = (int) DB::table('ledger_accounts')->sum('balance_cents');

        if ($total === 0) {
            return [];
        }

        return ["a soma de todos os saldos deveria ser zero e é {$this->money($total)}"];
    }

    /**
     * @return list<string>
     */
    private function storedBalancesThatDoNotMatch(): array
    {
        return $this->describe(<<<'SQL'
            SELECT a.code, a.balance_cents, COALESCE(SUM(e.amount_cents), 0) AS total
            FROM ledger_accounts a
            LEFT JOIN ledger_entries e ON e.ledger_account_id = a.id
            GROUP BY a.id, a.code, a.balance_cents
            HAVING a.balance_cents <> COALESCE(SUM(e.amount_cents), 0)
            ORDER BY a.id
            SQL, fn (stdClass $row): string => "conta {$row->code} guarda {$this->money($row->balance_cents)} e as partidas somam {$this->money($row->total)}");
    }

    /**
     * @return list<string>
     */
    private function runningBalancesThatDoNotMatch(): array
    {
        return $this->describe(<<<'SQL'
            SELECT id, balance_after_cents, total
            FROM (
                SELECT id, balance_after_cents, SUM(amount_cents) OVER (PARTITION BY ledger_account_id ORDER BY id) AS total
                FROM ledger_entries
            ) running
            WHERE balance_after_cents <> total
            ORDER BY id
            SQL, fn (stdClass $row): string => "partida {$row->id} mostra saldo {$this->money($row->balance_after_cents)} e o corrido é {$this->money($row->total)}");
    }

    /**
     * @return list<string>
     */
    private function negativeCustomers(): array
    {
        return $this->describe(<<<'SQL'
            SELECT code, balance_cents
            FROM ledger_accounts
            WHERE balance_cents < 0 AND (allow_negative = 0 OR wallet_id IS NOT NULL)
            ORDER BY id
            SQL, fn (stdClass $row): string => "conta {$row->code} está negativa: {$this->money($row->balance_cents)}");
    }

    /**
     * Em uso é o autorizado, mais o que se deve nas faturas, mais o que ainda está em contestação.
     *
     * @return list<string>
     */
    private function cardsWithAnotherLimitInUse(): array
    {
        return $this->describe(<<<'SQL'
            SELECT id, used_cents, expected_cents
            FROM (
                SELECT c.id, c.used_cents,
                    (SELECT COALESCE(SUM(p.amount_cents), 0) FROM card_purchases p WHERE p.card_id = c.id AND p.status = 'authorized')
                    + (SELECT COALESCE(SUM(i.amount_cents), 0) FROM card_invoice_items i JOIN card_invoices f ON f.id = i.card_invoice_id WHERE f.card_id = c.id)
                    + (SELECT COALESCE(SUM(d.amount_cents), 0) FROM card_disputes d JOIN card_purchases p ON p.id = d.card_purchase_id WHERE p.card_id = c.id AND d.status = 'open') AS expected_cents
                FROM cards c
            ) limits
            WHERE used_cents <> expected_cents
            ORDER BY id
            SQL, fn (stdClass $row): string => "cartão {$row->id} guarda {$this->money($row->used_cents)} em uso e o certo é {$this->money($row->expected_cents)}");
    }

    /**
     * @param  callable(stdClass): string  $sentence
     * @return list<string>
     */
    private function describe(string $sql, callable $sentence): array
    {
        return array_values(array_map($sentence, DB::select($sql)));
    }

    // Conta interna e soma passam do teto de Money, e a conferência precisa dizer o número mesmo assim.
    private function money(int|string $cents): string
    {
        $cents = (int) $cents;

        return abs($cents) > Money::MAX_CENTS ? "{$cents} centavos" : (new Money($cents))->format();
    }
}
