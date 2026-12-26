<?php

declare(strict_types=1);

namespace App\Services\Cards;

use App\Domain\Audit\AuditAction;
use App\Domain\Cards\CardStatus;
use App\Domain\Cards\InvoiceStatus;
use App\Exceptions\Blocks\AccountBlockedException;
use App\Exceptions\Cards\CardException;
use App\Exceptions\Wallet\WalletException;
use App\Models\Card;
use App\Models\LedgerAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Audit\AuditTrail;
use App\Services\Bank\BusinessDate;
use App\Services\Bank\RecentConfirmation;
use App\Services\Blocks\BlockGuard;
use App\Services\Ledger\LedgerService;
use Illuminate\Support\Facades\DB;
use JsonException;
use Random\RandomException;

final readonly class CardService
{
    public function __construct(private BusinessDate $businessDate, private BlockGuard $blockGuard, private AuditTrail $trail) {}

    /**
     * Um cartão por conta: pedir de novo devolve o que já existe. Cartão novo é crédito novo, e por isso a conta
     * bloqueada para saída não pede.
     *
     * @throws AccountBlockedException
     * @throws JsonException
     * @throws RandomException
     */
    public function order(Wallet $wallet, User $holder): Card
    {
        return DB::transaction(function () use ($wallet, $holder): Card {
            LedgerAccount::query()->where('code', "customer:{$wallet->id}")->lockForUpdate()->sole();
            $existing = Card::query()->where('wallet_id', $wallet->id)->first();

            if (! is_null($existing)) {
                return $existing;
            }

            $this->blockGuard->assertAllows($wallet->id, 'card_order');

            $card = Card::query()->create([
                'wallet_id' => $wallet->id,
                'last4' => sprintf('%04d', random_int(0, 9999)),
                'status' => CardStatus::Active,
                'limit_cents' => config('cards.limit_cents'),
                'closing_day' => config('cards.closing_day'),
            ]);
            $this->openFirstInvoice($card);
            $this->trail->record(AuditAction::CardCreated, $holder, $card, $wallet->id, after: [
                'status' => $card->status->value,
                'last4' => $card->last4,
                'limit_cents' => $card->limit_cents,
            ]);

            return $card;
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Sem confirmação de identidade: quem perdeu o cartão tem pressa, e bloquear não tira nada de ninguém.
     *
     * @throws JsonException
     * @throws WalletException
     */
    public function block(Card $card, User $holder): void
    {
        $this->change($card, $holder, CardStatus::Active, CardStatus::Blocked, AuditAction::CardBlocked);
    }

    /**
     * @throws JsonException
     * @throws WalletException
     */
    public function unblock(Card $card, User $holder, RecentConfirmation $confirmation): void
    {
        $this->change($card, $holder, CardStatus::Blocked, CardStatus::Active, AuditAction::CardUnblocked);
    }

    /**
     * @throws CardException
     * @throws JsonException
     */
    private function change(Card $card, User $holder, CardStatus $from, CardStatus $to, AuditAction $action): void
    {
        DB::transaction(function () use ($card, $holder, $from, $to, $action): void {
            if (Card::query()->whereKey($card->id)->where('status', $from)->update(['status' => $to]) !== 1) {
                throw new CardException($to === CardStatus::Blocked ? 'O cartão já está bloqueado.' : 'O cartão já está desbloqueado.');
            }

            $this->trail->record($action, $holder, $card, $card->wallet_id,
                before: ['status' => $from->value, 'last4' => $card->last4],
                after: ['status' => $to->value, 'last4' => $card->last4],
            );
        }, LedgerService::DEADLOCK_ATTEMPTS);
    }

    /**
     * Pedido no próprio dia do fechamento, a primeira fatura fecha no mês seguinte.
     */
    private function openFirstInvoice(Card $card): void
    {
        $closesOn = $this->businessDate->today()->startOfMonth()->addDays($card->closing_day - 1);

        if ($closesOn->lessThanOrEqualTo($this->businessDate->today())) {
            $closesOn = $closesOn->addMonthNoOverflow();
        }

        $card->invoices()->create([
            'number' => 1,
            'closes_on' => $closesOn,
            'due_on' => $closesOn->addDays(config('cards.due_days')),
            'status' => InvoiceStatus::Open,
        ]);
    }
}
