<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LedgerTransaction;
use App\Services\Audit\AuditTrail;
use App\Services\Ledger\LedgerAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use JsonException;

final class BankAudit extends Command
{
    private const int MAX_SHOWN = 50;

    /** Onde a tela Saúde lê o último resultado. */
    public const string LAST_RESULT = 'bank-audit:last';

    protected $signature = 'bank:audit';

    protected $description = 'Confere o livro-caixa e a trilha de auditoria: nada criado, nada sumido, nada alterado';

    /**
     * @throws JsonException
     */
    public function handle(LedgerAudit $audit, AuditTrail $trail): int
    {
        $ledgerViolations = $audit->violations();
        $check = $trail->check();
        $violations = [...$ledgerViolations, ...$check['violations']];
        $shown = array_slice($violations, 0, self::MAX_SHOWN);

        if (empty($ledgerViolations)) {
            $this->info(LedgerTransaction::query()->count().' lançamentos conferidos. O livro-caixa fecha.');
        }

        if (empty($check['violations'])) {
            $this->info("{$check['count']} eventos de auditoria conferidos. A trilha fecha.");
            $this->line("Último hash da trilha: {$check['last_hash']}");
        }

        // Cache fora do ar vai para o log e não muda a resposta: quem vigia o banco lê o código de saída.
        rescue(fn () => Cache::forever(self::LAST_RESULT, ['at' => now()->toDateTimeString(), 'total' => count($violations), 'violations' => $shown]));

        if (empty($violations)) {
            return self::SUCCESS;
        }

        foreach ($shown as $violation) {
            $this->error($violation);
        }

        $this->line('Violações: '.count($violations).'. Mostrando até '.self::MAX_SHOWN.'.');
        Log::channel('banking')->error('[ERRO] o livro-caixa ou a trilha de auditoria não fecha', ['total' => count($violations), 'violations' => $shown]);

        return self::FAILURE;
    }
}
