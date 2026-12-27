<?php

declare(strict_types=1);

namespace App\Domain\Audit;

enum AuditAction: string
{
    case RoleGranted = 'role.granted';
    case RoleRevoked = 'role.revoked';
    case OperatorLogin = 'auth.operator_login';
    case PasswordChanged = 'security.password_changed';
    case PasswordReset = 'security.password_reset';
    case TwoFactorEnabled = 'security.two_factor_enabled';
    case TwoFactorDisabled = 'security.two_factor_disabled';
    case TwoFactorReplaced = 'security.two_factor_replaced';
    case RecoveryCodesReplaced = 'security.recovery_codes_replaced';
    case AccountViewed = 'operator.account_viewed';
    case BlockCreated = 'account.block_created';
    case BlockReleased = 'account.block_released';
    case CardCreated = 'card.created';
    case CardBlocked = 'card.blocked';
    case CardUnblocked = 'card.unblocked';
    case PurchaseCancelled = 'card.purchase_cancelled';
    case DisputeOpened = 'card.dispute_opened';
    case DisputeDecided = 'card.dispute_decided';
    case FraudHeld = 'fraud.held';
    case FraudDenied = 'fraud.denied';
    case FraudApproved = 'fraud.approved';
    case FraudRejected = 'fraud.rejected';
    case FraudExpired = 'fraud.expired';
    case MedOpened = 'pix.med_opened';
    case MedCancelled = 'pix.med_cancelled';
    case MedDecided = 'pix.med_decided';

    public function label(): string
    {
        return match ($this) {
            self::RoleGranted => 'Papel de operador dado',
            self::RoleRevoked => 'Papel de operador retirado',
            self::OperatorLogin => 'Operador entrou',
            self::PasswordChanged => 'Senha trocada',
            self::PasswordReset => 'Senha redefinida por e-mail',
            self::TwoFactorEnabled => 'Verificação em duas etapas ligada',
            self::TwoFactorDisabled => 'Verificação em duas etapas desligada',
            self::TwoFactorReplaced => 'Segredo das duas etapas trocado',
            self::RecoveryCodesReplaced => 'Códigos de recuperação trocados',
            self::AccountViewed => 'Conta vista pelo operador',
            self::BlockCreated => 'Conta bloqueada',
            self::BlockReleased => 'Bloqueio encerrado',
            self::CardCreated => 'Cartão pedido',
            self::CardBlocked => 'Cartão bloqueado',
            self::CardUnblocked => 'Cartão desbloqueado',
            self::PurchaseCancelled => 'Compra no cartão cancelada',
            self::DisputeOpened => 'Compra no cartão contestada',
            self::DisputeDecided => 'Contestação de compra decidida',
            self::FraudHeld => 'Operação segurada para conferência',
            self::FraudDenied => 'Operação recusada pela triagem',
            self::FraudApproved => 'Operação aprovada',
            self::FraudRejected => 'Operação rejeitada',
            self::FraudExpired => 'Operação venceu sem resposta',
            self::MedOpened => 'Pix contestado por golpe',
            self::MedCancelled => 'Contestação de Pix cancelada',
            self::MedDecided => 'Contestação de Pix encerrada',
        };
    }
}
