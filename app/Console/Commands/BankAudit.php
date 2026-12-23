<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LedgerTransaction;
use App\Services\Ledger\LedgerAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class BankAudit extends Command
{
    protected $signature = 'bank:audit';

    protected $description = 'Confere o livro-caixa: nada criado, nada sumido, nenhum cliente negativo';

    public function handle(LedgerAudit $audit): int
    {
        $violations = $audit->violations();

        if (empty($violations)) {
            $this->info(LedgerTransaction::query()->count().' lançamentos conferidos. O livro-caixa fecha.');

            return self::SUCCESS;
        }

        foreach ($violations as $violation) {
            $this->error($violation);
        }

        $this->line(count($violations).' violações encontradas.');
        Log::channel('banking')->error('[ERRO] o livro-caixa não fecha', ['violations' => $violations]);

        return self::FAILURE;
    }
}
