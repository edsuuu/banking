<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Mixed;

use App\Domain\Consortium\BidStatus;
use App\Domain\Debts\AgreementStatus;
use App\Domain\Loans\AmortizationSystem;
use App\Domain\Loans\InstallmentStatus;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixKeyType;
use App\Domain\Pix\PixOrigin;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Exceptions\Wallet\WalletException;
use App\Models\BankAccount;
use App\Models\ConsortiumBid;
use App\Models\ConsortiumInstallment;
use App\Models\ConsortiumQuota;
use App\Models\DebtAgreement;
use App\Models\LoanInstallment;
use App\Models\PixKeyRegistration;
use App\Models\PixPayment;
use App\Models\Wallet;
use App\Models\WithdrawalMethod;
use App\Models\WithdrawalRequest;
use App\Services\Bank\BusinessDate;
use App\Services\Bank\RecentConfirmation;
use App\Services\Consortium\BidService;
use App\Services\Consortium\ConsortiumService;
use App\Services\Debts\AgreementService;
use App\Services\Debts\AgreementSimulator;
use App\Services\Loans\LoanService;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixPaymentService;
use App\Services\Pix\PixRefundService;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Tests\Corrida\Scenario;
use Throwable;

/**
 * Um processo que faz de tudo, sorteando, até o prazo. Recusa de negócio é esperada e contada; qualquer outra exceção,
 * trava inclusive, vai para a lista de erros. Parte dos pedidos repete a chave de outro processo, com os mesmos dados.
 */
final class MixedTraffic implements Scenario
{
    private const int DAYS_PER_STEP = 3;

    private const int SECONDS_BETWEEN_DAYS = 2;

    private const array OPERATIONS = [
        'transfer', 'transfer', 'pixSend', 'pixSend', 'pixReceive', 'refund', 'refund', 'withdraw', 'finishWithdrawal',
        'finishWithdrawal', 'payLoan', 'contractLoan', 'agreement', 'payAgreement', 'payConsortium', 'bid', 'cancelBid', 'deposit',
    ];

    /** @var list<int> */
    private array $wallets = [];

    private string $key = '';

    private float $nextDayAt = 0;

    public function __construct(
        private readonly WalletService $walletService,
        private readonly PixPaymentService $payments,
        private readonly PixRefundService $refunds,
        private readonly PixDirectoryService $directory,
        private readonly LoanService $loans,
        private readonly AgreementService $agreements,
        private readonly AgreementSimulator $agreementSimulator,
        private readonly ConsortiumService $consortium,
        private readonly BidService $bids,
        private readonly BusinessDate $businessDate,
    ) {}

    /**
     * @param  array{wallet_ids: list<int>, seconds: int}  $arguments
     * @return array{done: array<string, int>, refused: array<string, int>, errors: list<string>}
     */
    public function run(int $index, array $arguments): array
    {
        $this->wallets = $arguments['wallet_ids'];
        $until = microtime(true) + $arguments['seconds'];
        $done = $refused = $errors = [];
        // As chaves próprias não podem repetir as de uma rodada anterior.
        $run = bin2hex(random_bytes(4));

        for ($turn = 0; microtime(true) < $until; $turn++) {
            $operation = $this->pick($index);
            $shared = random_int(1, 5) === 1 ? random_int(1, 60) : null;
            $this->key = is_null($shared) ? "{$run}-{$turn}" : "shared-{$shared}";

            try {
                if ($this->{$operation}($shared ?? random_int(1, 100_000))) {
                    $done[$operation] = ($done[$operation] ?? 0) + 1;
                }
            } catch (IdempotencyConflictException $exception) {
                // Chave compartilhada leva sempre os mesmos dados, menos no lance, cujo valor depende das parcelas em aberto.
                $errors[$operation === 'bid' ? 'ignorado' : "{$operation}: {$exception->getMessage()}"] = true;
            } catch (WalletException) {
                $refused[$operation] = ($refused[$operation] ?? 0) + 1;
            } catch (Throwable $exception) {
                $errors["{$operation}: ".$exception::class.': '.mb_substr($exception->getMessage(), 0, 300)." ({$exception->getFile()}:{$exception->getLine()})"] = true;
            }
        }

        unset($errors['ignorado']);

        return ['done' => $done, 'refused' => $refused, 'errors' => array_slice(array_keys($errors), 0, 10)];
    }

    // Dois processos avançam o calendário do banco, para a rotina do dia disputar com tudo e consigo mesma.
    private function pick(int $index): string
    {
        if ($index < 2 && microtime(true) >= $this->nextDayAt) {
            $this->nextDayAt = microtime(true) + self::SECONDS_BETWEEN_DAYS;

            return 'advanceDays';
        }

        return self::OPERATIONS[random_int(0, count(self::OPERATIONS) - 1)];
    }

    private function advanceDays(int $seed): bool
    {
        $this->businessDate->advance(self::DAYS_PER_STEP);

        if (Artisan::call('bank:run-day') !== 0) {
            throw new RuntimeException('A rotina do dia falhou: '.Artisan::output());
        }

        return true;
    }

    private function wallet(int $position): Wallet
    {
        return Wallet::query()->findOrFail($this->wallets[$position % count($this->wallets)]);
    }

    private function randomWallet(): Wallet
    {
        return $this->wallet(random_int(0, count($this->wallets) - 1));
    }

    private function confirmation(): RecentConfirmation
    {
        return RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('Confirmação vencida.');
    }

    private function deposit(int $seed): bool
    {
        $this->walletService->deposit($this->wallet($seed), 1000 + $seed % 20000, $this->key);

        return true;
    }

    private function transfer(int $seed): bool
    {
        $this->walletService->transfer($this->wallet($seed), $this->wallet($seed + 1), 100 + $seed % 3000, $this->key, $this->confirmation());

        return true;
    }

    private function pixSend(int $seed): bool
    {
        $from = $this->wallet($seed);
        $key = PixKey::fromStored($seed % 4 === 0
            ? 'rafael@vizinho.example.com'
            : PixKeyRegistration::query()->where('wallet_id', $this->wallet($seed + 1)->id)->where('type', PixKeyType::Email)->sole()->key);

        $this->payments->send($from, $key, $this->directory->find($key)?->registrationId, 100 + $seed % 3000, PixOrigin::Key, $this->key, $this->confirmation());

        return true;
    }

    private function pixReceive(int $seed): bool
    {
        $payer = $this->directory->external('rafael@vizinho.example.com') ?? throw new RuntimeException('Sem banco de fora.');
        $this->payments->receive($this->wallet($seed), $payer, 100 + $seed % 3000, $this->key);

        return true;
    }

    // Às vezes pede mais do que resta: quem decide é o serviço.
    private function refund(int $seed): bool
    {
        $payment = PixPayment::query()->whereNotNull('receiver_wallet_id')->whereColumn('refunded_cents', '<', 'amount_cents')->inRandomOrder()->first();

        if (is_null($payment)) {
            return false;
        }

        $this->refunds->refund(Wallet::query()->findOrFail($payment->receiver_wallet_id), $payment, random_int(1, intdiv($payment->refundableCents(), 2) + 50), "w{$seed}-".bin2hex(random_bytes(6)), $this->confirmation());

        return true;
    }

    private function withdraw(int $seed): bool
    {
        $wallet = $this->wallet($seed);

        $this->walletService->requestWithdrawal(
            $wallet,
            5000 + $seed % 3000,
            (int) WithdrawalMethod::query()->where('code', 'pix')->value('id'),
            BankAccount::query()->where('business_id', $wallet->business_id)->sole(),
            $this->key,
            $this->confirmation(),
        );

        return true;
    }

    private function finishWithdrawal(int $seed): bool
    {
        $withdrawal = WithdrawalRequest::query()->where('status', 'pending')->inRandomOrder()->first();

        if (is_null($withdrawal)) {
            return false;
        }

        match ($seed % 3) {
            0 => $this->walletService->processWithdrawal($withdrawal),
            1 => $this->walletService->cancelWithdrawal($withdrawal, 'Cancelado'),
            default => $this->walletService->rejectWithdrawal($withdrawal, 'Recusado'),
        };

        return true;
    }

    private function contractLoan(int $seed): bool
    {
        $this->loans->contract($this->wallet($seed), AmortizationSystem::Price, 50000, 2 + $seed % 3, $this->key, $this->confirmation());

        return true;
    }

    private function payLoan(int $seed): bool
    {
        $installment = LoanInstallment::query()->whereIn('status', [InstallmentStatus::Open, InstallmentStatus::Overdue])
            ->where('due_date', '<=', $this->businessDate->today()->addDays(5))->inRandomOrder()->first();

        if (is_null($installment)) {
            return false;
        }

        $this->loans->pay($installment);

        return true;
    }

    private function agreement(int $seed): bool
    {
        $loan = LoanInstallment::query()->where('status', InstallmentStatus::Overdue)->inRandomOrder()->first()?->loan;

        if (is_null($loan)) {
            return false;
        }

        $quote = $seed % 3 === 0
            ? $this->agreementSimulator->cash($loan)
            : $this->agreementSimulator->inInstallments($loan, $this->agreementSimulator->minimumDownPayment($loan), 3);
        $this->agreements->accept($this->agreements->propose($loan, $quote));

        return true;
    }

    private function payAgreement(int $seed): bool
    {
        $installment = DebtAgreement::query()->where('status', AgreementStatus::Active)->inRandomOrder()->first()
            ?->installments()->whereNull('paid_on')->first();

        if (is_null($installment)) {
            return false;
        }

        $this->agreements->pay($installment);

        return true;
    }

    private function payConsortium(int $seed): bool
    {
        $installment = ConsortiumInstallment::query()->whereNull('ledger_transaction_id')->whereNull('consortium_bid_id')
            ->where('due_date', '<=', $this->businessDate->today()->addDays(40))->inRandomOrder()->first();

        if (is_null($installment)) {
            return false;
        }

        $this->consortium->pay($installment);

        return true;
    }

    private function bid(int $seed): bool
    {
        $quota = ConsortiumQuota::query()->whereNotNull('wallet_id')->whereNull('contemplated_assembly')->inRandomOrder()->first();

        if (is_null($quota)) {
            return false;
        }

        $this->bids->place($quota, 1 + $seed % 2, $this->key);

        return true;
    }

    private function cancelBid(int $seed): bool
    {
        $bid = ConsortiumBid::query()->where('status', BidStatus::Held)->inRandomOrder()->first();

        if (is_null($bid)) {
            return false;
        }

        $this->bids->cancel($bid);

        return true;
    }
}
