<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\UserRole;
use App\Domain\Audit\AuditAction;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use JsonException;

final class BankOperator extends Command
{
    protected $signature = 'bank:operator {email : E-mail de quem já tem cadastro} {--revoke : Tira o papel}';

    protected $description = 'Torna uma pessoa operadora do banco, ou tira dela esse papel';

    /**
     * @throws JsonException
     */
    public function handle(AuditTrail $trail): int
    {
        $role = $this->option('revoke') ? UserRole::Customer : UserRole::Operator;

        return DB::transaction(function () use ($trail, $role): int {
            $user = User::query()->where('email', mb_strtolower($this->argument('email')))->lockForUpdate()->first();

            if (is_null($user)) {
                $this->error('Ninguém tem cadastro com esse e-mail.');

                return self::FAILURE;
            }

            if ($user->role === $role) {
                $this->info("{$user->name} já é {$role->label()}. Nada mudou.");

                return self::SUCCESS;
            }

            $before = $user->role;
            $user->forceFill(['role' => $role])->save();
            $trail->record(
                $role === UserRole::Operator ? AuditAction::RoleGranted : AuditAction::RoleRevoked,
                null,
                $user,
                before: ['role' => $before->value],
                after: ['role' => $role->value],
            );
            $this->info("{$user->name} agora é {$role->label()}.");

            return self::SUCCESS;
        });
    }
}
