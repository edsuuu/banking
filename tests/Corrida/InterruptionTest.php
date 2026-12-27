<?php

declare(strict_types=1);

namespace Tests\Corrida;

use App\Domain\Cards\DisputeReason;
use App\Domain\Cards\PurchaseStatus;
use App\Domain\Pix\MedSituation;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixOrigin;
use App\Exceptions\Fraud\OperationHeldException;
use App\Models\Card;
use App\Models\CardDispute;
use App\Models\CardInvoice;
use App\Models\CardPurchase;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumInstallment;
use App\Models\ConsortiumQuota;
use App\Models\DebtAgreement;
use App\Models\FraudReview;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\PixKeyRegistration;
use App\Models\PixMedCase;
use App\Models\PixPayment;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Services\Bank\BusinessDate;
use App\Services\Cards\CardDisputeService;
use App\Services\Cards\CardInvoiceService;
use App\Services\Cards\CardRefundService;
use App\Services\Consortium\BidService;
use App\Services\Consortium\ConsortiumService;
use App\Services\Debts\AgreementService;
use App\Services\Debts\AgreementSimulator;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixMedService;
use App\Services\Pix\PixPaymentService;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Tests\Concerns\WithBankInvariants;
use Tests\Concerns\WithDatabaseSnapshot;
use Tests\Concerns\WithOperators;
use Tests\Corrida\Scenarios\Mixed\KillMidway;
use Tests\Corrida\Scenarios\Mixed\MixedTraffic;

/**
 * Processo morto no meio: ou a operação aconteceu inteira, ou nada dela existe, e os livros continuam fechando.
 */
final class InterruptionTest extends RaceTestCase
{
    use WithBankInvariants;
    use WithBankWorld;
    use WithDatabaseSnapshot;
    use WithOperators;

    private const array OPERATIONS = [
        'abrir conta', 'depósito', 'transferência', 'Pix interno', 'Pix para fora', 'Pix de fora', 'devolução',
        'pedir saque', 'liquidar saque', 'cancelar saque', 'recusar saque', 'contratar empréstimo', 'pagar empréstimo',
        'aceitar acordo', 'pagar acordo', 'entrar no consórcio', 'pagar consórcio', 'lance', 'cancelar lance', 'assembleia',
        'pedir cartão', 'comprar no cartão', 'confirmar compra', 'cancelar compra', 'estornar compra', 'pagar fatura', 'receber crédito', 'bloquear cartão',
        'segurar envio', 'aprovar análise', 'rejeitar análise', 'contestar Pix', 'aceitar contestação',
        'contestar compra', 'compra a favor do cliente', 'compra contra o cliente',
    ];

    #[DataProvider('operations')]
    public function test_killed_after_any_write_the_operation_leaves_nothing(string $operation): void
    {
        $wallets = $this->bankWorld();
        $arguments = ['operation' => $operation, 'wallet_id' => $wallets[0], 'other_id' => $operation === 'pedir cartão' ? $wallets[8] : $wallets[1], 'target_id' => $this->target($operation, $wallets)];
        $before = $this->snapshot();

        $kills = $this->killUntilItFinishes($arguments, step: 1, afterEachKill: function (int $killAfter) use ($before, $operation): void {
            $this->assertSame($before, $this->snapshot(), "{$operation}: sobrou coisa depois de morrer na escrita {$killAfter}.");
        });

        $this->assertGreaterThan(0, $kills);
        $this->assertNotSame($before, $this->snapshot(), "{$operation} terminou sem gravar nada.");
        $this->assertBankInvariants();
    }

    public function test_the_day_routine_killed_over_and_over_ends_as_if_never_interrupted(): void
    {
        $this->daysBehind();
        $this->artisan('bank:run-day')->assertExitCode(0);
        $uninterrupted = $this->totals();

        $this->freshDatabase();
        $wallets = $this->daysBehind();

        // Passo crescente: cada morte acontece mais adiante, e o que já fechou fica.
        $kills = $this->killUntilItFinishes(['operation' => 'rotina do dia', 'wallet_id' => $wallets[0], 'other_id' => $wallets[1], 'target_id' => 0], step: 2, afterEachKill: function (): void {
            $this->assertBankInvariants();
        });

        $this->assertGreaterThan(5, $kills);
        $this->assertSame($uninterrupted, $this->totals());
        $this->assertBankInvariants();
    }

    public function test_forty_processes_killed_at_random_leave_the_books_closed(): void
    {
        $wallets = $this->bankWorld();
        $this->operator();
        $workers = $this->start(MixedTraffic::class, 40, ['wallet_ids' => $wallets, 'seconds' => 90]);
        $deaths = array_map(fn (): int => random_int(500, 12_000), $workers);
        asort($deaths);
        $started = microtime(true);
        $posted = DB::table('ledger_transactions')->count();

        try {
            foreach ($deaths as $index => $milliseconds) {
                usleep(max(0, (int) (($started + $milliseconds / 1000 - microtime(true)) * 1_000_000)));
                $this->assertTrue($workers[$index]->isRunning(), "O processo {$index} caiu sozinho:\n{$workers[$index]->getOutput()}{$workers[$index]->getErrorOutput()}");
                $workers[$index]->signal(9);
            }
        } finally {
            foreach ($workers as $worker) {
                $worker->stop(0);
            }
        }

        $this->waitForTheServerToDropTheDead();
        $this->assertGreaterThan($posted + 40, DB::table('ledger_transactions')->count());
        $this->assertBankInvariants();

        // Quem vem depois trabalha normalmente: nada ficou travado nem pela metade.
        foreach ($this->race(MixedTraffic::class, 8, ['wallet_ids' => $wallets, 'seconds' => 5]) as $result) {
            $this->assertSame([], $result['errors']);
        }

        $this->artisan('bank:run-day')->assertExitCode(0);
        $this->assertBankInvariants();
    }

    /**
     * Matar o processo não encerra a sessão dele no servidor: um COMMIT que já tinha chegado termina depois, e podia cair
     * entre duas leituras da conferência.
     */
    private function waitForTheServerToDropTheDead(): void
    {
        $sessions = match (DB::getDriverName()) {
            'mysql' => 'select count(*) from information_schema.processlist where db = database() and id <> connection_id()',
            'pgsql' => "select count(*) from pg_stat_activity where datname = current_database() and backend_type = 'client backend' and pid <> pg_backend_pid()",
            default => null,
        };
        $until = microtime(true) + 60;

        while (! is_null($sessions) && (int) DB::scalar($sessions) > 0) {
            $this->assertLessThan($until, microtime(true), 'O servidor ainda tem sessão de processo morto.');
            usleep(20_000);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function operations(): iterable
    {
        foreach (self::OPERATIONS as $operation) {
            yield $operation => [$operation];
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  callable(int): void  $afterEachKill
     * @return int quantas vezes o processo morreu antes de terminar
     */
    private function killUntilItFinishes(array $arguments, int $step, callable $afterEachKill): int
    {
        for ($kills = 0; $kills < 500; $kills++) {
            $killAfter = 1 + $kills * $step;
            [$process] = $this->start(KillMidway::class, 1, [...$arguments, 'kill_after' => $killAfter]);

            try {
                // Exige a resposta, e não só a saída 0: exceção não tratada no processo também sai com 0.
                $this->readResult($process);

                return $kills;
            } catch (ProcessSignaledException) {
                $this->assertSame(9, $process->getTermSignal());
                DB::purge();
                $afterEachKill($killAfter);
            }
        }

        $this->fail('A operação nunca terminou.');
    }

    /**
     * Um mês e meio sem rodar a rotina: parcelas vencendo, acordo para quebrar e assembleias para fazer.
     *
     * @return list<int>
     */
    private function daysBehind(): array
    {
        $wallets = $this->bankWorld();
        $agreement = $this->proposal($wallets);
        app(AgreementService::class)->accept($agreement);
        $this->heldTransfer($wallets);
        $this->contestedPix($wallets);
        $this->contestedPurchase($wallets[0]);
        app(BusinessDate::class)->advance(45);

        return $wallets;
    }

    /**
     * O que não depende do sorteio da assembleia.
     *
     * @return array<string, mixed>
     */
    private function totals(): array
    {
        $count = fn (string $table, string $column): array => DB::table($table)->select($column, DB::raw('count(*) as total'))->groupBy($column)->orderBy($column)->pluck('total', $column)->map(fn ($total): int => (int) $total)->all();

        return [
            'saldos' => DB::table('ledger_accounts')->select('kind', DB::raw('sum(balance_cents) as total'))->groupBy('kind')->orderBy('kind')->pluck('total', 'kind')->map(fn ($total): int => (int) $total)->all(),
            'lancamentos' => $count('ledger_transactions', 'kind'),
            'parcelas' => $count('loan_installments', 'status'),
            'acordos' => $count('debt_agreements', 'status'),
            'assembleias' => DB::table('consortium_assemblies')->count(),
            'faturas' => $count('card_invoices', 'status'),
            'compras' => $count('card_purchases', 'status'),
            'linhas de fatura' => $count('card_invoice_items', 'kind'),
            'análises' => $count('fraud_reviews', 'status'),
            'contestações' => $count('pix_med_cases', 'status'),
            'compras contestadas' => $count('card_disputes', 'status'),
            'limite em uso' => (int) DB::table('cards')->sum('used_cents'),
            'dia' => (string) DB::table('bank_settings')->value('last_run_date'),
        ];
    }

    /**
     * @param  list<int>  $wallets
     */
    private function proposal(array $wallets): DebtAgreement
    {
        $loan = Loan::query()->where('wallet_id', $wallets[8])->oldest('id')->firstOrFail();
        $simulator = app(AgreementSimulator::class);
        app(WalletService::class)->deposit($this->walletById($wallets[8]), 300000, 'entrada-do-acordo');

        return app(AgreementService::class)->propose($loan, $simulator->inInstallments($loan, $simulator->minimumDownPayment($loan), 3));
    }

    private function walletById(int $id): Wallet
    {
        return Wallet::query()->findOrFail($id);
    }

    /**
     * Deixa pronto aquilo em que a operação mexe.
     *
     * @param  list<int>  $wallets
     */
    private function target(string $operation, array $wallets): int
    {
        return match ($operation) {
            'abrir conta' => $this->holder('Clara Mota')->id,
            'devolução' => $this->receivedPix($wallets)->id,
            'liquidar saque', 'cancelar saque', 'recusar saque' => $this->pendingWithdrawal($wallets[0])->id,
            'pagar empréstimo' => $this->overdueInstallment($wallets)->id,
            'aceitar acordo' => $this->proposal($wallets)->id,
            'pagar acordo' => $this->agreementOnDueDay($wallets)->id,
            'entrar no consórcio' => app(ConsortiumService::class)->openGroup('Novo', 120000, 6, 6, app(BusinessDate::class)->today()->addDays(10))->id,
            'pagar consórcio' => ConsortiumInstallment::query()->whereNull('ledger_transaction_id')->whereRelation('quota', 'wallet_id', $wallets[0])->oldest('due_date')->firstOrFail()->id,
            'lance' => ConsortiumQuota::query()->where('wallet_id', $wallets[0])->firstOrFail()->id,
            'cancelar lance' => app(BidService::class)->place(ConsortiumQuota::query()->where('wallet_id', $wallets[0])->firstOrFail(), 1, 'antes')->id,
            'assembleia' => $this->groupOnAssemblyDay()->id,
            'comprar no cartão', 'bloquear cartão' => $this->cardOf($wallets[0])->id,
            'confirmar compra', 'cancelar compra' => $this->purchaseOf($wallets[0], PurchaseStatus::Authorized)->id,
            'contestar compra', 'estornar compra' => $this->purchaseOf($wallets[0], PurchaseStatus::Captured)->id,
            'pagar fatura' => $this->closedInvoice($wallets[0])->id,
            'receber crédito' => $this->cardInCredit($wallets[0])->id,
            'aprovar análise', 'rejeitar análise' => $this->heldTransfer($wallets)->id,
            'contestar Pix' => $this->paidPix($wallets)->id,
            'aceitar contestação' => $this->contestedPix($wallets)->id,
            'compra a favor do cliente', 'compra contra o cliente' => $this->contestedPurchase($wallets[0])->id,
            default => 0,
        };
    }

    /**
     * @param  list<int>  $wallets
     */
    private function heldTransfer(array $wallets): FraudReview
    {
        $this->operator();
        config(['fraud.screening' => true, 'fraud.hold_at' => 0]);

        try {
            app(WalletService::class)->transfer($this->walletById($wallets[0]), $this->walletById($wallets[1]), 1000, 'segurada', $this->recentConfirmation());
        } catch (OperationHeldException) {
            config(['fraud.screening' => false]);
        }

        return FraudReview::query()->sole();
    }

    /**
     * @param  list<int>  $wallets
     */
    private function paidPix(array $wallets): PixPayment
    {
        $key = PixKey::fromStored(PixKeyRegistration::query()->where('wallet_id', $wallets[1])->oldest('id')->firstOrFail()->key);

        return app(PixPaymentService::class)->send($this->walletById($wallets[0]), $key, app(PixDirectoryService::class)->find($key)?->registrationId, 5000, PixOrigin::Key, 'golpe', $this->recentConfirmation());
    }

    /**
     * @param  list<int>  $wallets
     */
    private function contestedPix(array $wallets): PixMedCase
    {
        $this->operator();
        $payer = $this->walletById($wallets[0]);

        return app(PixMedService::class)->open($payer, $this->paidPix($wallets), MedSituation::Scam, '', User::query()->where('business_id', $payer->business_id)->sole());
    }

    /**
     * @param  list<int>  $wallets
     */
    private function agreementOnDueDay(array $wallets): DebtAgreement
    {
        $agreement = app(AgreementService::class)->accept($this->proposal($wallets));
        app(BusinessDate::class)->advance(31);

        return $agreement;
    }

    /**
     * @param  list<int>  $wallets
     */
    private function receivedPix(array $wallets): PixPayment
    {
        app(PixPaymentService::class)->receive(
            $this->walletById($wallets[0]),
            app(PixDirectoryService::class)->external('rafael@vizinho.example.com') ?? throw new RuntimeException('Sem banco de fora.'),
            5000,
            'recebido',
        );

        return PixPayment::query()->latest('id')->firstOrFail();
    }

    private function pendingWithdrawal(int $walletId): WithdrawalRequest
    {
        $wallet = $this->walletById($walletId);

        return app(WalletService::class)->requestWithdrawal(
            $wallet,
            5000,
            (int) DB::table('withdrawal_methods')->where('code', 'pix')->value('id'),
            $wallet->business->bankAccounts()->sole(),
            'pendente',
            $this->recentConfirmation(),
        );
    }

    /**
     * @param  list<int>  $wallets
     */
    private function overdueInstallment(array $wallets): LoanInstallment
    {
        app(WalletService::class)->deposit($this->walletById($wallets[8]), 100000, 'para-pagar');

        return LoanInstallment::query()->whereRelation('loan', 'wallet_id', $wallets[8])->where('status', 'overdue')->oldest('id')->firstOrFail();
    }

    private function groupOnAssemblyDay(): ConsortiumGroup
    {
        app(BusinessDate::class)->advance(40);

        return ConsortiumGroup::query()->where('name', 'Longo')->sole();
    }

    private function cardOf(int $walletId): Card
    {
        return Card::query()->where('wallet_id', $walletId)->sole();
    }

    private function purchaseOf(int $walletId, PurchaseStatus $status): CardPurchase
    {
        return $this->cardOf($walletId)->purchases()->where('status', $status)->sole();
    }

    private function contestedPurchase(int $walletId): CardDispute
    {
        $this->operator();
        $purchase = $this->purchaseOf($walletId, PurchaseStatus::Captured);
        $holder = User::query()->where('business_id', $this->walletById($walletId)->business_id)->sole();

        return app(CardDisputeService::class)->open($purchase, DisputeReason::NotReceived, $purchase->refundableCents(), '', $holder);
    }

    private function closedInvoice(int $walletId): CardInvoice
    {
        app(BusinessDate::class)->advance(31);
        $this->artisan('bank:run-day')->assertExitCode(0);

        return $this->cardOf($walletId)->invoices()->where('number', 1)->sole();
    }

    private function cardInCredit(int $walletId): Card
    {
        app(CardInvoiceService::class)->pay($this->closedInvoice($walletId), $this->recentConfirmation());
        app(CardRefundService::class)->refund($this->purchaseOf($walletId, PurchaseStatus::Captured), 30000, 'antes');

        return $this->cardOf($walletId);
    }
}
