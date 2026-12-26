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
    case AccountViewed = 'operator.account_viewed';
    case BlockCreated = 'account.block_created';
    case BlockReleased = 'account.block_released';
    case CardCreated = 'card.created';
    case CardBlocked = 'card.blocked';
    case CardUnblocked = 'card.unblocked';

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
            self::AccountViewed => 'Conta vista pelo operador',
            self::BlockCreated => 'Conta bloqueada',
            self::BlockReleased => 'Bloqueio encerrado',
            self::CardCreated => 'Cartão pedido',
            self::CardBlocked => 'Cartão bloqueado',
            self::CardUnblocked => 'Cartão desbloqueado',
        };
    }
}
