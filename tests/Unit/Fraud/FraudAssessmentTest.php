<?php

declare(strict_types=1);

namespace Tests\Unit\Fraud;

use App\Domain\Fraud\FraudAssessment;
use App\Domain\Fraud\FraudDecision;
use App\Domain\Fraud\FraudRule;
use App\Domain\Fraud\FraudSignals;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class FraudAssessmentTest extends TestCase
{
    #[DataProvider('thresholds')]
    public function test_each_rule_fires_exactly_at_its_threshold(FraudRule $rule, FraudSignals $fires, FraudSignals $doesNot): void
    {
        $this->assertArrayHasKey($rule->value, $this->assess($fires)->hits);
        $this->assertArrayNotHasKey($rule->value, $this->assess($doesNot)->hits);
    }

    /**
     * @return array<string, array{FraudRule, FraudSignals, FraudSignals}>
     */
    public static function thresholds(): array
    {
        return [
            'mais de 3 vezes a média de R$ 600,00' => [FraudRule::UnusualAmount, new FraudSignals(180001, 2, 120000), new FraudSignals(180000, 2, 120000)],
            'média quebrada: 3 vezes R$ 666,67 menos um terço' => [FraudRule::UnusualAmount, new FraudSignals(200001, 3, 200000), new FraudSignals(200000, 3, 200000)],
            'muito acima da média, mas só depois de R$ 1.500,00' => [FraudRule::UnusualAmount, new FraudSignals(150001, 1, 1000), new FraudSignals(150000, 1, 1000)],
            'sem saída nenhuma, acima de R$ 2.000,00' => [FraudRule::UnusualAmount, new FraudSignals(200001), new FraudSignals(200000)],
            'cinco saídas' => [FraudRule::Velocity, new FraudSignals(100, recentOutflows: 5), new FraudSignals(100, recentOutflows: 4)],
            'dez saídas' => [FraudRule::VelocityBurst, new FraudSignals(100, recentOutflows: 10), new FraudSignals(100, recentOutflows: 9)],
            'destino novo' => [FraudRule::NewDestination, new FraudSignals(100, isNewDestination: true), new FraudSignals(100)],
            'à noite' => [FraudRule::Night, new FraudSignals(100, isNight: true), new FraudSignals(100)],
            'acesso mudou' => [FraudRule::RecentCredentialChange, new FraudSignals(100, hasRecentCredentialChange: true), new FraudSignals(100)],
            'destino marcado' => [FraudRule::FlaggedDestination, new FraudSignals(100, isFlaggedDestination: true), new FraudSignals(100)],
        ];
    }

    #[DataProvider('examplesOfThePlan')]
    public function test_the_examples_of_the_plan_give_the_written_decision(FraudSignals $signals, int $score, FraudDecision $decision): void
    {
        $assessment = $this->assess($signals);

        $this->assertSame([$score, $decision], [$assessment->score, $assessment->decision]);
    }

    /**
     * @return array<string, array{FraudSignals, int, FraudDecision}>
     */
    public static function examplesOfThePlan(): array
    {
        return [
            'nada dispara' => [new FraudSignals(100), 0, FraudDecision::Release],
            'destino novo à noite' => [new FraudSignals(100, isNewDestination: true, isNight: true), 40, FraudDecision::Release],
            'valor fora do hábito para destino novo' => [new FraudSignals(250000, isNewDestination: true), 60, FraudDecision::Hold],
            'senha trocada hoje e destino novo' => [new FraudSignals(100, isNewDestination: true, hasRecentCredentialChange: true), 70, FraudDecision::Hold],
            'senha trocada, valor fora do hábito e destino novo' => [new FraudSignals(250000, isNewDestination: true, hasRecentCredentialChange: true), 110, FraudDecision::Deny],
            'dez envios em dez minutos' => [new FraudSignals(100, recentOutflows: 10), 150, FraudDecision::Deny],
            'destino com golpe aceito' => [new FraudSignals(100, isFlaggedDestination: true), 100, FraudDecision::Deny],
        ];
    }

    public function test_the_limits_between_the_decisions_are_exact(): void
    {
        $signals = new FraudSignals(100, isNight: true);

        foreach ([59 => FraudDecision::Release, 60 => FraudDecision::Hold, 99 => FraudDecision::Hold, 100 => FraudDecision::Deny] as $points => $decision) {
            config(['fraud.points.night' => $points]);
            $this->assertSame($decision, $this->assess($signals)->decision, "{$points} pontos");
        }
    }

    public function test_each_hit_says_what_was_measured(): void
    {
        $hits = $this->assess(new FraudSignals(252000, 3, 180000, 6))->hits;

        $this->assertStringStartsWith('valor 4,2 vezes a média de R$', $hits['unusual_amount']);
        $this->assertStringContainsString('600,00', $hits['unusual_amount']);
        $this->assertStringEndsWith(' em 30 dias', $hits['unusual_amount']);
        $this->assertSame('6 saídas em 10 minutos', $hits['velocity']);
        $this->assertSame('sem envios nos últimos 30 dias para comparar', $this->assess(new FraudSignals(252000))->hits['unusual_amount']);
    }

    private function assess(FraudSignals $signals): FraudAssessment
    {
        return FraudAssessment::of($signals, config('fraud'));
    }
}
