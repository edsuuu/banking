<?php

declare(strict_types=1);

namespace App\Services\Ledger;

use App\Domain\Ledger\AccountKind;
use App\Domain\Ledger\Posting;
use App\Domain\Money;
use App\Exceptions\Blocks\AccountBlockedException;
use App\Exceptions\Ledger\AccountNotOpenException;
use App\Exceptions\Ledger\IdempotencyConflictException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Exceptions\Wallet\TransactionTypeNotFoundException;
use App\Exceptions\Wallet\WalletException;
use App\Models\LedgerAccount;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use App\Models\TransactionType;
use App\Services\Bank\BusinessDate;
use App\Services\Blocks\BlockGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use JsonException;

final class LedgerService
{
    private const int MAX_KEY_LENGTH = 191;

    public const int DEADLOCK_ATTEMPTS = 3;

    public function __construct(private readonly BusinessDate $businessDate, private readonly BlockGuard $blockGuard) {}

    /**
     * Único lugar que escreve no livro-caixa. Com chave repetida devolve o lançamento original,
     * com wasRecentlyCreated em false. Em $metadata entram só dados do pedido: eles fazem parte
     * da comparação da chave, então identificador gerado na hora faria o reenvio ser recusado.
     * Chave que termina em ":" é a de um serviço que recebeu a dele vazia ("transfer:12:").
     *
     * As contas são travadas antes de gravar a chave: quem repete o pedido espera na conta. Se
     * esperasse no índice da chave, no MySQL um pedido desfeito deixaria os outros travados entre si.
     *
     * O bloqueio é conferido depois da chave: o pedido que já foi feito devolve o original, mesmo com a conta bloqueada
     * nesse meio. Quem mexe em account_blocks segura a conta customer da carteira, então ler ali não trava ninguém.
     *
     * @param  array<string, mixed>  $metadata
     *
     * @throws AccountBlockedException
     * @throws AccountNotOpenException
     * @throws IdempotencyConflictException
     * @throws InsufficientBalanceException
     * @throws InvalidArgumentException
     * @throws JsonException
     * @throws TransactionTypeNotFoundException
     * @throws WalletException
     */
    public function post(string $key, string $kind, Posting $posting, array $metadata = [], ?int $reversesId = null): LedgerTransaction
    {
        $key = mb_trim($key);

        if ($key === '' || str_ends_with($key, ':') || mb_strlen($key) > self::MAX_KEY_LENGTH) {
            throw new InvalidArgumentException('A operação precisa de uma chave de idempotência de até 191 caracteres.');
        }

        $posting->assertBalanced();

        if (is_null(TransactionType::findByCode($kind))) {
            throw new TransactionTypeNotFoundException($kind);
        }

        $fingerprint = $this->fingerprint($kind, $posting, $metadata, $reversesId);

        try {
            return DB::transaction(function () use ($key, $kind, $posting, $metadata, $reversesId, $fingerprint): LedgerTransaction {
                $accountIds = $this->accountIds(array_keys($posting->legs()));
                $this->lockAccounts($accountIds);

                $transaction = LedgerTransaction::query()->create([
                    'idempotency_key' => $key,
                    'kind' => $kind,
                    'fingerprint' => $fingerprint,
                    'business_date' => $this->businessDate->today()->toDateString(),
                    'reverses_id' => $reversesId,
                    'metadata' => $metadata,
                ]);

                $this->assertNotBlocked($kind, $posting);
                $this->writeEntries($transaction, $posting, $accountIds);
                DB::afterCommit(fn () => Log::channel('banking')->info('[INFO] lançamento gravado', ['ledger_transaction_id' => $transaction->id, 'kind' => $kind]));

                return $transaction;
            }, self::DEADLOCK_ATTEMPTS);
        } catch (UniqueConstraintViolationException $exception) {
            return $this->original($key, $fingerprint, $exception);
        }
    }

    /**
     * Uma consulta por conta, na ordem recebida. Com whereIn, o MySQL pode percorrer a tabela inteira e travar também
     * as contas do banco que estão no meio.
     *
     * @param  iterable<int>  $accountIds
     */
    public function lockAccounts(iterable $accountIds): void
    {
        foreach ($accountIds as $accountId) {
            LedgerAccount::query()->whereKey($accountId)->lockForUpdate()->value('id');
        }
    }

    /**
     * Só o débito na conta do cliente é barrado: crédito entra sempre, e o que já estava retido segue o destino dele.
     *
     * @throws AccountBlockedException
     */
    private function assertNotBlocked(string $kind, Posting $posting): void
    {
        $refusesCredit = in_array($kind, config('blocks.credit_kinds_refused'), true);

        foreach ($posting->legs() as $code => $leg) {
            if (AccountKind::fromCode($code) === AccountKind::Customer && ($leg['amount_cents'] < 0 || $refusesCredit)) {
                $this->blockGuard->assertAllows((int) explode(':', $code)[1], $kind);
            }
        }
    }

    /**
     * @param  array<string, int>  $accountIds
     */
    private function writeEntries(LedgerTransaction $transaction, Posting $posting, array $accountIds): void
    {
        $legs = $posting->legs();
        $entries = [];

        foreach ($accountIds as $code => $accountId) {
            $entries[] = [
                'ledger_transaction_id' => $transaction->id,
                'ledger_account_id' => $accountId,
                'amount_cents' => $legs[$code]['amount_cents'],
                'balance_after_cents' => $this->moveBalance($accountId, $legs[$code]['amount_cents']),
                'memo' => $legs[$code]['memo'],
            ];
        }

        LedgerEntry::query()->insert($entries);
    }

    /**
     * Contas de cliente primeiro, depois as do banco, cada grupo em ordem de id. É a ordem em que todos travam: quem
     * faz mais de um lançamento na mesma transação trava antes a conta do cliente.
     *
     * @param  list<string>  $codes
     * @return array<string, int>
     *
     * @throws AccountNotOpenException
     */
    private function accountIds(array $codes): array
    {
        sort($codes);
        $customers = $bank = [];

        foreach ($codes as $code) {
            $kind = AccountKind::fromCode($code);

            $account = $kind->belongsToCustomer()
                ? LedgerAccount::query()->where('code', $code)->first()
                : LedgerAccount::query()->firstOrCreate(['code' => $code], ['kind' => $kind, 'allow_negative' => $kind->allowsNegative()]);

            if (is_null($account)) {
                throw new AccountNotOpenException($code);
            }

            if ($kind->belongsToCustomer()) {
                $customers[$code] = $account->id;
            } else {
                $bank[$code] = $account->id;
            }
        }

        asort($customers);
        asort($bank);

        return [...$customers, ...$bank];
    }

    // A decisão mora no WHERE: ler o saldo, decidir no PHP e gravar perde dinheiro quando dois processos leem juntos.
    // O teto existe porque Money não representa mais que isso: acima dele, toda tela do titular quebraria.
    private function moveBalance(int $accountId, int $cents): int
    {
        $affected = LedgerAccount::query()
            ->whereKey($accountId)
            ->where(fn (Builder $query): Builder => $query
                ->where('allow_negative', 1)
                ->orWhereRaw('balance_cents + ? BETWEEN 0 AND ?', [$cents, Money::MAX_CENTS]))
            ->increment('balance_cents', $cents);

        $balance = (int) LedgerAccount::query()->whereKey($accountId)->value('balance_cents');

        if ($affected !== 1 && $cents > 0) {
            throw new WalletException('A conta que recebe passaria do saldo máximo do sistema, '.(new Money(Money::MAX_CENTS))->format().'.');
        }

        if ($affected !== 1) {
            throw new InsufficientBalanceException((new Money(abs($cents)))->toDecimal(), (new Money($balance))->toDecimal());
        }

        return $balance;
    }

    /**
     * @throws IdempotencyConflictException
     */
    private function original(string $key, string $fingerprint, UniqueConstraintViolationException $exception): LedgerTransaction
    {
        $transaction = LedgerTransaction::query()->where('idempotency_key', $key)->first();

        if (is_null($transaction)) {
            throw $exception;
        }

        $context = ['idempotency_key' => $key, 'ledger_transaction_id' => $transaction->id];

        if (! hash_equals($transaction->fingerprint, $fingerprint)) {
            Log::channel('banking')->warning('[WARN] chave de idempotência reusada com outros dados', $context);

            throw new IdempotencyConflictException($key);
        }

        Log::channel('banking')->info('[INFO] lançamento repetido devolvido sem mover dinheiro', $context);

        return $transaction;
    }

    /**
     * @param  array<string, mixed>  $metadata
     *
     * @throws JsonException
     */
    private function fingerprint(string $kind, Posting $posting, array $metadata, ?int $reversesId): string
    {
        $amounts = array_map(fn (array $leg): int => $leg['amount_cents'], $posting->legs());
        ksort($amounts);
        ksort($metadata);

        return hash('sha256', json_encode([$kind, $amounts, $metadata, $reversesId], JSON_THROW_ON_ERROR));
    }
}
