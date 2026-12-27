<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use InvalidArgumentException;

enum AccountKind: string
{
    case Customer = 'customer';
    case Held = 'held';
    case Pending = 'pending';
    case Settlement = 'settlement';
    case LoansReceivable = 'loans_receivable';
    case InterestIncome = 'interest_income';
    case LateFeeIncome = 'late_fee_income';
    case AdminFeeIncome = 'admin_fee_income';
    case IofPayable = 'iof_payable';
    case AgreementsReceivable = 'agreements_receivable';
    case DiscountsGranted = 'discounts_granted';
    case ConsortiumFund = 'consortium_fund';
    case ConsortiumReserve = 'consortium_reserve';
    case ConsortiumReceivable = 'consortium_receivable';
    case CardReceivable = 'card_receivable';
    case DisputesProvisional = 'disputes_provisional';
    case DisputeLosses = 'dispute_losses';

    /**
     * O código da conta é a natureza ("settlement") ou a natureza e o id do dono ("customer:12").
     *
     * @throws InvalidArgumentException
     */
    public static function fromCode(string $code): self
    {
        $kind = self::tryFrom(explode(':', $code)[0]);

        if (is_null($kind) || $kind->hasOwner() !== (preg_match('/^[a-z_]+:[1-9]\d*$/', $code) === 1)) {
            throw new InvalidArgumentException("Conta fora do plano de contas: {$code}.");
        }

        return $kind;
    }

    /**
     * Como a natureza aparece para quem lê um comprovante.
     */
    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Conta',
            self::Held => 'Valor retido',
            self::Pending => 'Valor a liberar',
            self::Settlement => 'Fora do banco (simulação)',
            self::LoansReceivable => 'Empréstimos a receber',
            self::InterestIncome => 'Juros',
            self::LateFeeIncome => 'Multa e mora',
            self::AdminFeeIncome => 'Taxa de administração',
            self::IofPayable => 'IOF a recolher',
            self::AgreementsReceivable => 'Acordos a receber',
            self::DiscountsGranted => 'Descontos de acordo',
            self::ConsortiumFund => 'Fundo comum do consórcio',
            self::ConsortiumReserve => 'Fundo de reserva do consórcio',
            self::ConsortiumReceivable => 'Adiantamento ao consórcio',
            self::CardReceivable => 'Cartão de crédito',
            self::DisputesProvisional => 'Compras em contestação',
            self::DisputeLosses => 'Contestações pagas pelo banco',
        };
    }

    public function belongsToCustomer(): bool
    {
        return in_array($this, [self::Customer, self::Held, self::Pending], true);
    }

    public function hasOwner(): bool
    {
        return $this->belongsToCustomer()
            || in_array($this, [self::ConsortiumFund, self::ConsortiumReserve, self::ConsortiumReceivable, self::CardReceivable], true);
    }

    public function allowsNegative(): bool
    {
        return ! $this->belongsToCustomer()
            && ! in_array($this, [self::ConsortiumFund, self::ConsortiumReserve], true);
    }
}
