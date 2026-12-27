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
use App\Models\FraudReview;
use App\Models\PixMedCase;
use App\Models\User;
use App\Models\Wallet;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use JsonException;

final class AuditEventPresenter
{
    private const array HIDDEN = ['isHidden' => true, 'who' => 'Não mostrado', 'reason' => null, 'before' => [], 'after' => [], 'ip' => null, 'requestId' => null];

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
     * Do evento em que a conta de quem lê é parte sai só que ele aconteceu: quem decidiu, por quê e o que foi medido
     * ficam com os outros operadores.
     *
     * @param  Collection<int, AuditEvent>  $events
     * @return list<array{id: int, isHidden: bool, when: string, who: string, what: string, account: string|null, reason: string|null, before: array<string, string>, after: array<string, string>, ip: string|null, requestId: string|null, hash: string}>
     *
     * @throws JsonException
     */
    public function rows(Collection $events, User $reader): array
    {
        $hidden = $this->eventsAbout($reader, $events);
        $names = User::query()->whereIn('id', $events->pluck('actor_id')->filter())->pluck('name', 'id');
        $accounts = Wallet::query()->whereIn('id', $events->pluck('wallet_id')->filter())->pluck('number', 'id');

        return array_values($events->map(fn (AuditEvent $event): array => [
            'id' => $event->id,
            'isHidden' => false,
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
            ...in_array($event->id, $hidden, true) ? self::HIDDEN : [],
        ])->all());
    }

    /**
     * As mesmas partes que não decidem o caso: dono da conta, quem pagou ou recebeu o Pix, e quem receberia o envio.
     *
     * @param  Collection<int, AuditEvent>  $events
     * @return list<int>
     */
    private function eventsAbout(User $reader, Collection $events): array
    {
        $walletIds = Wallet::query()->where('business_id', $reader->business_id)->pluck('id')->all();
        $subjects = fn (string $type): Collection => $events->where('subject_type', $type)->pluck('subject_id');
        $cases = PixMedCase::query()->whereIn('id', $subjects('pix_med_case'))->whereIn('receiver_wallet_id', $walletIds)->pluck('id')->all();
        $reviews = FraudReview::query()->whereIn('id', $subjects('fraud_review'))->get()
            ->filter(fn (FraudReview $review): bool => in_array($review->payload['to_wallet_id'] ?? null, $walletIds, true))->modelKeys();

        return array_values($events->filter(fn (AuditEvent $event): bool => in_array($event->wallet_id, $walletIds, true)
            || ($event->subject_type === 'pix_med_case' && in_array($event->subject_id, $cases, true))
            || ($event->subject_type === 'fraud_review' && in_array($event->subject_id, $reviews, true)))->pluck('id')->all());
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
