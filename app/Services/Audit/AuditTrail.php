<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Domain\Audit\AuditAction;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;

final class AuditTrail
{
    public const string ORIGIN = '0000000000000000000000000000000000000000000000000000000000000000';

    private const int JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    // O que entra no hash, nesta ordem. Mudar a lista ou a ordem invalida toda trilha já gravada.
    private const array HASHED = ['occurred_at', 'actor_type', 'actor_id', 'actor_role', 'event', 'subject_type', 'subject_id', 'wallet_id', 'reason', 'before', 'after', 'ip', 'request_id'];

    /**
     * Sempre o último passo da transação de quem chama: a trava da cabeça põe em fila todos os que gravam, e quem ainda
     * fosse travar uma conta depois dela daria impasse. Se a transação de fora desfaz, o evento some junto.
     *
     * O motivo é texto de quem decidiu: fica só na trilha, fora do log, e sem documento ou número de cartão inteiro.
     * $before e $after são montados campo a campo, nunca com toArray(): senha, token, documento inteiro e nota interna
     * não entram aqui.
     *
     * @param  User|null  $actor  nulo quando foi o sistema
     * @param  array<string, scalar|null>  $before
     * @param  array<string, scalar|null>  $after
     *
     * @throws JsonException
     */
    public function record(AuditAction $action, ?User $actor, ?Model $subject = null, ?int $walletId = null, ?string $reason = null, array $before = [], array $after = []): AuditEvent
    {
        ksort($before);
        ksort($after);

        $row = [
            'occurred_at' => now('UTC')->format('Y-m-d\TH:i:s.u\Z'),
            'actor_type' => is_null($actor) ? 'system' : 'user',
            'actor_id' => $actor?->id,
            'actor_role' => $actor?->role->value,
            'event' => $action->value,
            'subject_type' => is_null($subject) ? null : Str::snake(class_basename($subject)),
            'subject_id' => $subject?->getKey(),
            'wallet_id' => $walletId,
            'reason' => is_null($reason) ? null : $this->withoutLongNumbers($reason),
            'before' => json_encode((object) $before, self::JSON),
            'after' => json_encode((object) $after, self::JSON),
            // Sem rota é comando ou fila, e ali o pedido é de mentira.
            'ip' => is_null(request()->route()) ? null : request()->ip(),
            'request_id' => Context::get('request_id') ?? Context::get('run_id'),
        ];

        $event = DB::transaction(function () use ($row): AuditEvent {
            $previousHash = DB::table('audit_head')->lockForUpdate()->value('last_hash') ?? throw new RuntimeException('A cabeça da trilha de auditoria sumiu.');
            $event = AuditEvent::query()->create([...$row, 'previous_hash' => $previousHash, 'hash' => $this->hash($previousHash, $row)]);
            DB::table('audit_head')->update(['last_event_id' => $event->id, 'last_hash' => $event->hash]);

            return $event;
        });

        DB::afterCommit(fn () => Log::channel('audit')->info('[INFO] evento de auditoria gravado', [
            'audit_event_id' => $event->id,
            ...array_diff_key($row, ['reason' => true]),
            'previous_hash' => $event->previous_hash,
            'hash' => $event->hash,
        ]));

        return $event;
    }

    /**
     * Refaz a corrente inteira com a cabeça travada, para nenhum evento entrar no meio da conferência.
     *
     * ponytail: lê a trilha toda e segura quem grava enquanto lê. Se ela passar de alguns milhões de linhas, guardar até
     * onde já foi conferido.
     *
     * @return array{count: int, last_hash: string, violations: list<string>}
     *
     * @throws JsonException
     */
    public function check(): array
    {
        return DB::transaction(function (): array {
            $head = DB::table('audit_head')->lockForUpdate()->first();
            $previousHash = self::ORIGIN;
            $previousId = null;
            $violations = [];
            $count = 0;

            foreach (AuditEvent::query()->lazyById() as $event) {
                if ($event->previous_hash !== $previousHash) {
                    $violations[] = "evento de auditoria {$event->id} não continua ".(is_null($previousId) ? 'a origem da trilha' : "o evento {$previousId}").': algum foi apagado ou trocado antes dele';
                }

                if ($event->hash !== $this->hash($event->previous_hash, $event->only(self::HASHED))) {
                    $violations[] = "evento de auditoria {$event->id} foi alterado depois de gravado";
                }

                $previousHash = $event->hash;
                $previousId = $event->id;
                $count++;
            }

            if (is_null($head)) {
                $violations[] = 'a cabeça da trilha de auditoria sumiu';
            }

            if (! is_null($head) && $head->last_hash !== $previousHash) {
                $violations[] = 'o último evento de auditoria deveria ser o '.($head->last_event_id ?? 'da origem').' e é '.(is_null($previousId) ? 'nenhum' : "o {$previousId}").': o fim da trilha foi mexido';
            }

            return ['count' => $count, 'last_hash' => $previousHash, 'violations' => $violations];
        });
    }

    /**
     * A marca nunca é maior que o número mais curto que ela encobre, de 11 algarismos: a nota de quem decidiu já vem no
     * tamanho da coluna.
     */
    private function withoutLongNumbers(string $text): string
    {
        return (string) preg_replace('~\d(?:[ ./-]?\d){10,}~', '[removido]', $text);
    }

    /**
     * @param  array<string, mixed>  $row
     *
     * @throws JsonException
     */
    private function hash(string $previousHash, array $row): string
    {
        return hash('sha256', $previousHash.json_encode(array_map(fn (string $field): mixed => $row[$field], self::HASHED), self::JSON));
    }
}
