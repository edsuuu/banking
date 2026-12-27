<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Domain\Access\UserRole;
use App\Domain\Blocks\BlockStatus;
use App\Domain\Blocks\BlockType;
use App\Domain\Cards\CardStatus;
use App\Domain\Cards\DisputeStatus;
use App\Domain\Fraud\FraudOperation;
use App\Domain\Fraud\FraudRule;
use App\Domain\Fraud\ReviewStatus;
use App\Domain\Money;
use App\Domain\Pix\MedStatus;
use App\Models\AuditEvent;
use App\Models\User;
use App\Models\Wallet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use JsonException;

final class AuditEventPresenter
{
    private const array LABELS = [
        'role' => 'Papel',
        'type' => 'Tipo',
        'status' => 'Estado',
        'reason_code' => 'Motivo que a pessoa lê',
        'amount_cents' => 'Valor bloqueado',
        'held_cents' => 'Separado',
        'last4' => 'Final do cartão',
        'limit_cents' => 'Limite',
        'operation' => 'Operação',
        'moved_cents' => 'Valor',
        'score' => 'Pontos',
        'rules' => 'Regras',
        'pix_payment_id' => 'Pix',
        'card_purchase_id' => 'Compra',
        'cancelled_by' => 'Quem cancelou',
        'requested_cents' => 'Valor contestado',
        'refunded_cents' => 'Devolvido',
    ];

    /**
     * @param  Collection<int, AuditEvent>  $events
     * @return list<array{id: int, when: string, who: string, what: string, account: string|null, reason: string|null, before: array<string, string>, after: array<string, string>, ip: string|null, requestId: string|null, hash: string}>
     *
     * @throws JsonException
     */
    public function rows(Collection $events): array
    {
        $names = User::query()->whereIn('id', $events->pluck('actor_id')->filter())->pluck('name', 'id');
        $accounts = Wallet::query()->whereIn('id', $events->pluck('wallet_id')->filter())->pluck('number', 'id');

        return array_values($events->map(fn (AuditEvent $event): array => [
            'id' => $event->id,
            'when' => CarbonImmutable::parse($event->occurred_at)->setTimezone(config('app.timezone'))->format('d/m/Y H:i:s'),
            'who' => is_null($event->actor_id) ? 'Sistema' : $names[$event->actor_id] ?? "Usuário {$event->actor_id}",
            'what' => $event->label(),
            'account' => is_null($event->wallet_id) ? null : $accounts[$event->wallet_id] ?? null,
            'reason' => $event->reason,
            'before' => $this->lines($event->before),
            'after' => $this->lines($event->after),
            'ip' => $event->ip,
            'requestId' => $event->request_id,
            'hash' => $event->hash,
        ])->all());
    }

    /**
     * @return array<string, string>
     *
     * @throws JsonException
     */
    private function lines(string $json): array
    {
        $lines = [];

        foreach (json_decode($json, true, flags: JSON_THROW_ON_ERROR) as $field => $value) {
            if (is_null($value)) {
                continue;
            }

            $lines[self::LABELS[$field] ?? $field] = match (true) {
                str_ends_with($field, '_cents') => Money::label((int) $value),
                $field === 'role' => UserRole::tryFrom((string) $value)?->label() ?? (string) $value,
                $field === 'type' => BlockType::tryFrom((string) $value)?->label() ?? (string) $value,
                $field === 'status' => $this->status((string) $value),
                $field === 'reason_code' => (string) config("blocks.reasons.{$value}", $value),
                $field === 'operation' => FraudOperation::tryFrom((string) $value)?->label() ?? (string) $value,
                $field === 'cancelled_by' => $value === 'store' ? 'Loja' : 'Cliente',
                $field === 'rules' => implode(', ', array_map(fn (string $rule): string => FraudRule::tryFrom($rule)?->label() ?? $rule, explode(', ', (string) $value))),
                default => (string) $value,
            };
        }

        return $lines;
    }

    private function status(string $value): string
    {
        return BlockStatus::tryFrom($value)?->label()
            ?? CardStatus::tryFrom($value)?->label()
            ?? ReviewStatus::tryFrom($value)?->label()
            ?? MedStatus::tryFrom($value)?->label()
            ?? DisputeStatus::tryFrom($value)?->label()
            ?? $value;
    }
}
