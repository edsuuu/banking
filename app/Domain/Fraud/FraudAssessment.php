<?php

declare(strict_types=1);

namespace App\Domain\Fraud;

use App\Domain\Money;

final readonly class FraudAssessment
{
    /**
     * @param  array<string, string>  $hits  regra e o que foi medido
     */
    private function __construct(public int $score, public array $hits, public FraudDecision $decision) {}

    /**
     * @param  array{hold_at: int, deny_at: int, points: array<string, int>, unusual_amount: array{times: int, days: int, minimum_cents: int, without_history_cents: int}, velocity: array{minutes: int, outflows: int, burst_outflows: int}, credential_change_hours: int}  $config  config/fraud.php
     */
    public static function of(FraudSignals $signals, array $config): self
    {
        $velocity = $config['velocity'];
        $outflows = "{$signals->recentOutflows} saídas em {$velocity['minutes']} minutos";

        $hits = array_filter([
            FraudRule::UnusualAmount->value => self::unusualAmount($signals, $config['unusual_amount']),
            FraudRule::Velocity->value => $signals->recentOutflows >= $velocity['outflows'] ? $outflows : null,
            FraudRule::VelocityBurst->value => $signals->recentOutflows >= $velocity['burst_outflows'] ? $outflows : null,
            FraudRule::NewDestination->value => $signals->isNewDestination ? 'primeiro envio para este destino' : null,
            FraudRule::Night->value => $signals->isNight ? 'feita no período noturno' : null,
            FraudRule::RecentCredentialChange->value => $signals->hasRecentCredentialChange ? "senha ou duas etapas mudou nas últimas {$config['credential_change_hours']} horas" : null,
            FraudRule::FlaggedDestination->value => $signals->isFlaggedDestination ? 'destino com Pix contestado aceito' : null,
        ]);
        $score = array_sum(array_intersect_key($config['points'], $hits));

        return new self($score, $hits, match (true) {
            $score >= $config['deny_at'] => FraudDecision::Deny,
            $score >= $config['hold_at'] => FraudDecision::Hold,
            default => FraudDecision::Release,
        });
    }

    /**
     * A média é arredondada para baixo só no texto: a comparação usa a soma e a contagem.
     *
     * @param  array{times: int, days: int, minimum_cents: int, without_history_cents: int}  $config
     */
    private static function unusualAmount(FraudSignals $signals, array $config): ?string
    {
        if ($signals->habitCount === 0) {
            return $signals->amountCents > $config['without_history_cents'] ? "valor sem nenhuma saída em {$config['days']} dias para comparar" : null;
        }

        $ceiling = intdiv($config['times'] * $signals->habitCents, $signals->habitCount);

        if ($signals->amountCents <= max($ceiling, $config['minimum_cents'])) {
            return null;
        }

        $average = max(1, intdiv($signals->habitCents, $signals->habitCount));
        $tenths = intdiv($signals->amountCents * 10, $average);

        return 'valor '.intdiv($tenths, 10).','.$tenths % 10 .' vezes a média de '.Money::label($average)." em {$config['days']} dias";
    }
}
