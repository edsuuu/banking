<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Audit\AuditAction;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use JsonException;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;

final readonly class SecurityAudit
{
    public function __construct(private AuditTrail $trail) {}

    /**
     * @throws JsonException
     */
    public function handleLogin(Login $event): void
    {
        if ($event->user instanceof User && $event->user->isOperator()) {
            $this->trail->record(AuditAction::OperatorLogin, $event->user, $event->user);
        }
    }

    /**
     * O Fortify avisa toda vez que o código é aceito, inclusive ao confirmar a identidade. Só conta quando não estava ligado.
     *
     * @throws JsonException
     */
    public function handleTwoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $previous = $this->previousConfirmation($event->user);

        if ($previous['changed'] && is_null($previous['value'])) {
            $this->trail->record(AuditAction::TwoFactorEnabled, $event->user, $event->user);
        }
    }

    /**
     * Desistir no meio da ativação também avisa, e ali não havia o que desligar.
     *
     * @throws JsonException
     */
    public function handleTwoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        if (! is_null($this->previousConfirmation($event->user)['value'])) {
            $this->trail->record(AuditAction::TwoFactorDisabled, $event->user, $event->user);
        }
    }

    /**
     * A rota do Fortify aceita trocar o segredo com as duas etapas já ligadas. Começar a ativação avisa igual, e ali
     * nada valia ainda.
     *
     * @throws JsonException
     */
    public function handleTwoFactorReplaced(TwoFactorAuthenticationEnabled $event): void
    {
        $this->recordReplacement(AuditAction::TwoFactorReplaced, $event->user);
    }

    /**
     * @throws JsonException
     */
    public function handleRecoveryCodesReplaced(RecoveryCodesGenerated $event): void
    {
        $this->recordReplacement(AuditAction::RecoveryCodesReplaced, $event->user);
    }

    /**
     * @throws JsonException
     */
    private function recordReplacement(AuditAction $action, User $user): void
    {
        if (! is_null($user->two_factor_confirmed_at)) {
            $this->trail->record($action, $user, $user);
        }
    }

    /**
     * @return array{changed: bool, value: mixed}
     */
    private function previousConfirmation(Model $user): array
    {
        $previous = $user->getPrevious();

        return ['changed' => array_key_exists('two_factor_confirmed_at', $previous), 'value' => $previous['two_factor_confirmed_at'] ?? null];
    }
}
