<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Mixed;

use App\Domain\Access\UserRole;
use App\Domain\Cards\DisputeReason;
use App\Domain\Loans\AmortizationSystem;
use App\Domain\Pix\MedSituation;
use App\Domain\Pix\PixKey;
use App\Domain\Pix\PixOrigin;
use App\Exceptions\Fraud\OperationHeldException;
use App\Models\Card;
use App\Models\CardDispute;
use App\Models\CardInvoice;
use App\Models\CardPurchase;
use App\Models\ConsortiumBid;
use App\Models\ConsortiumGroup;
use App\Models\ConsortiumInstallment;
use App\Models\ConsortiumQuota;
use App\Models\DebtAgreement;
use App\Models\FraudReview;
use App\Models\LoanInstallment;
use App\Models\PixMedCase;
use App\Models\PixPayment;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalMethod;
use App\Models\WithdrawalRequest;
use App\Services\Accounts\OpenAccount;
use App\Services\Bank\RecentConfirmation;
use App\Services\Cards\CardDisputeService;
use App\Services\Cards\CardInvoiceService;
use App\Services\Cards\CardPurchaseService;
use App\Services\Cards\CardRefundService;
use App\Services\Cards\CardService;
use App\Services\Consortium\AssemblyService;
use App\Services\Consortium\BidService;
use App\Services\Consortium\ConsortiumService;
use App\Services\Debts\AgreementService;
use App\Services\Fraud\FraudReviewService;
use App\Services\Loans\LoanService;
use App\Services\Pix\PixDirectoryService;
use App\Services\Pix\PixMedService;
use App\Services\Pix\PixPaymentService;
use App\Services\Pix\PixRefundService;
use App\Services\Wallet\WalletService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Corrida\Scenario;

/**
 * Faz uma operação e mata o próprio processo com SIGKILL logo depois da enésima escrita no banco, antes de a
 * transação fechar. Sem a morte (a operação tem menos escritas que o número), termina normalmente.
 */
final class KillMidway implements Scenario
{
    private const int SIGKILL = 9;

    /**
     * @param  array{operation: string, kill_after: int, wallet_id: int, other_id: int, target_id: int}  $arguments
     * @return array{writes: int}
     */
    public function run(int $index, array $arguments): array
    {
        $writes = 0;

        DB::listen(function (QueryExecuted $query) use (&$writes, $arguments): void {
            if (preg_match('/^\s*(insert|update|delete)\b/i', $query->sql) === 1 && ++$writes === $arguments['kill_after']) {
                posix_kill((int) getmypid(), self::SIGKILL);
            }
        });

        $this->perform($arguments['operation'], $arguments['wallet_id'], $arguments['other_id'], $arguments['target_id']);

        return ['writes' => $writes];
    }

    private function perform(string $operation, int $walletId, int $otherId, int $targetId): void
    {
        $wallet = Wallet::query()->find($walletId);
        $confirmation = RecentConfirmation::from(now()->getTimestamp()) ?? throw new RuntimeException('Confirmação vencida.');

        match ($operation) {
            'abrir conta' => app(OpenAccount::class)->open(User::query()->findOrFail($targetId), [
                'zip_code' => '01310100', 'street' => 'Avenida Paulista', 'number' => '1000', 'complement' => null,
                'neighborhood' => 'Bela Vista', 'city' => 'São Paulo', 'state' => 'SP',
            ]),
            'depósito' => app(WalletService::class)->deposit($wallet, 1000, 'morte'),
            'transferência' => app(WalletService::class)->transfer($wallet, Wallet::query()->findOrFail($otherId), 1000, 'morte', $confirmation),
            'Pix interno' => $this->pix($wallet, PixKey::fromStored((string) DB::table('pix_keys')->where('wallet_id', $otherId)->where('type', 'email')->value('key')), $confirmation),
            'Pix para fora' => $this->pix($wallet, PixKey::fromStored('rafael@vizinho.example.com'), $confirmation),
            'Pix de fora' => app(PixPaymentService::class)->receive($wallet, app(PixDirectoryService::class)->external('rafael@vizinho.example.com') ?? throw new RuntimeException('Sem banco de fora.'), 1000, 'morte'),
            'devolução' => app(PixRefundService::class)->refund($wallet, PixPayment::query()->findOrFail($targetId), 500, 'morte', $confirmation),
            'pedir saque' => app(WalletService::class)->requestWithdrawal($wallet, 5000, (int) WithdrawalMethod::query()->where('code', 'pix')->value('id'), $wallet->business->bankAccounts()->sole(), 'morte', $confirmation),
            'liquidar saque' => app(WalletService::class)->processWithdrawal(WithdrawalRequest::query()->findOrFail($targetId)),
            'cancelar saque' => app(WalletService::class)->cancelWithdrawal(WithdrawalRequest::query()->findOrFail($targetId), 'Cancelado'),
            'recusar saque' => app(WalletService::class)->rejectWithdrawal(WithdrawalRequest::query()->findOrFail($targetId), 'Recusado'),
            'contratar empréstimo' => app(LoanService::class)->contract($wallet, AmortizationSystem::Price, 50000, 3, 'morte', $confirmation),
            'pagar empréstimo' => app(LoanService::class)->pay(LoanInstallment::query()->findOrFail($targetId)),
            'aceitar acordo' => app(AgreementService::class)->accept(DebtAgreement::query()->findOrFail($targetId)),
            'pagar acordo' => app(AgreementService::class)->pay(DebtAgreement::query()->findOrFail($targetId)->installments()->whereNull('paid_on')->firstOrFail()),
            'entrar no consórcio' => app(ConsortiumService::class)->join($wallet, ConsortiumGroup::query()->findOrFail($targetId), 6),
            'pagar consórcio' => app(ConsortiumService::class)->pay(ConsortiumInstallment::query()->findOrFail($targetId)),
            'lance' => app(BidService::class)->place(ConsortiumQuota::query()->findOrFail($targetId), 1, 'morte'),
            'cancelar lance' => app(BidService::class)->cancel(ConsortiumBid::query()->findOrFail($targetId)),
            'assembleia' => app(AssemblyService::class)->hold(ConsortiumGroup::query()->findOrFail($targetId)) ?? throw new RuntimeException('Não era dia de assembleia.'),
            'pedir cartão' => app(CardService::class)->order(Wallet::query()->findOrFail($otherId), User::query()->firstOrFail()),
            'comprar no cartão' => app(CardPurchaseService::class)->authorize(Card::query()->findOrFail($targetId), 'Mercado da Vila', 1000, 1, 'morte'),
            'confirmar compra' => app(CardPurchaseService::class)->capture(CardPurchase::query()->findOrFail($targetId)),
            'cancelar compra' => app(CardPurchaseService::class)->cancel(CardPurchase::query()->findOrFail($targetId)),
            'estornar compra' => app(CardRefundService::class)->refund(CardPurchase::query()->findOrFail($targetId), 15000, 'morte'),
            'pagar fatura' => app(CardInvoiceService::class)->pay(CardInvoice::query()->findOrFail($targetId), $confirmation),
            'receber crédito' => app(CardInvoiceService::class)->receiveCredit(Card::query()->findOrFail($targetId), 'morte'),
            'bloquear cartão' => app(CardService::class)->block(Card::query()->findOrFail($targetId), User::query()->firstOrFail()),
            'segurar envio' => $this->holdTransfer($wallet, Wallet::query()->findOrFail($otherId), $confirmation),
            'aprovar análise' => app(FraudReviewService::class)->approve(FraudReview::query()->findOrFail($targetId), 'Titular confirmou o envio', $this->operator(), $confirmation),
            'rejeitar análise' => app(FraudReviewService::class)->reject(FraudReview::query()->findOrFail($targetId), 'Titular não reconhece', $this->operator(), $confirmation),
            'contestar Pix' => $this->contest(PixPayment::query()->findOrFail($targetId)),
            'aceitar contestação' => app(PixMedService::class)->accept(PixMedCase::query()->findOrFail($targetId), 'Golpe confirmado', $this->operator(), $confirmation),
            'contestar compra' => app(CardDisputeService::class)->open(CardPurchase::query()->findOrFail($targetId), DisputeReason::NotReceived, 15000, '', User::query()->where('business_id', $wallet->business_id)->sole()),
            'compra a favor do cliente' => app(CardDisputeService::class)->accept(CardDispute::query()->findOrFail($targetId), 'Loja não provou a entrega', $this->operator(), $confirmation),
            'compra contra o cliente' => app(CardDisputeService::class)->reject(CardDispute::query()->findOrFail($targetId), 'Loja provou a entrega', $this->operator(), $confirmation),
            'rotina do dia' => Artisan::call('bank:run-day') === 0 ?: throw new RuntimeException(Artisan::output()),
            default => throw new RuntimeException("Operação desconhecida: {$operation}."),
        };
    }

    private function operator(): User
    {
        return User::query()->where('role', UserRole::Operator)->firstOrFail();
    }

    private function holdTransfer(Wallet $from, Wallet $to, RecentConfirmation $confirmation): void
    {
        config(['fraud.screening' => true, 'fraud.hold_at' => 0]);

        try {
            app(WalletService::class)->transfer($from, $to, 1000, 'morte', $confirmation);
        } catch (OperationHeldException) {
            return;
        }

        throw new RuntimeException('A transferência deveria ficar em conferência.');
    }

    private function contest(PixPayment $payment): void
    {
        $payer = Wallet::query()->findOrFail($payment->payer_wallet_id);

        app(PixMedService::class)->open($payer, $payment, MedSituation::Scam, '', User::query()->where('business_id', $payer->business_id)->sole());
    }

    private function pix(Wallet $wallet, PixKey $key, RecentConfirmation $confirmation): void
    {
        app(PixPaymentService::class)->send($wallet, $key, app(PixDirectoryService::class)->find($key)?->registrationId, 1000, PixOrigin::Key, 'morte', $confirmation);
    }
}
