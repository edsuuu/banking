<?php

declare(strict_types=1);

namespace Tests\Corrida;

use App\Domain\Fraud\ReviewStatus;
use App\Domain\Pix\MedStatus;
use App\Domain\Pix\PixKeyType;
use App\Models\AuditEvent;
use App\Models\FraudReview;
use App\Models\LedgerTransaction;
use App\Models\PixMedCase;
use App\Models\PixPayment;
use App\Models\User;
use App\Services\Pix\PixKeyService;
use Tests\Concerns\WithBankInvariants;
use Tests\Concerns\WithHolders;
use Tests\Concerns\WithOperators;
use Tests\Corrida\Scenarios\Fraud\DecideReview;
use Tests\Corrida\Scenarios\Fraud\ScreenedSend;
use Tests\Corrida\Scenarios\Pix\ContestPix;
use Tests\Corrida\Scenarios\Pix\DecideContest;
use Tests\Corrida\Scenarios\Pix\SendPix;

final class FraudTest extends RaceTestCase
{
    use WithBankInvariants;
    use WithHolders;
    use WithOperators;

    private const int PROCESSES = 40;

    /**
     * Cada destino é novo, 20 pontos. Da quinta saída em diante são 70, e segura. Com nove contando, a próxima é a décima, e
     * recusa: a recusada não conta.
     */
    public function test_forty_sends_of_the_same_account_end_released_held_and_denied(): void
    {
        $marina = $this->holderWithAccount('Marina Costa', 1_000_000);
        $destinations = [];

        foreach (range(1, self::PROCESSES) as $number) {
            $wallet = $this->walletOf($this->holderWithAccount("Destino {$number}"));
            $key = $number % 2 === 0 ? app(PixKeyService::class)->register($wallet, PixKeyType::Random)->key : null;
            $destinations[] = ['wallet' => $wallet->id, 'key' => $key, 'request' => "envio-{$number}"];
        }

        $outcomes = $this->outcomes($this->race(ScreenedSend::class, self::PROCESSES, ['from' => $this->walletOf($marina)->id, 'cents' => 1000, 'destinations' => $destinations]));

        $this->assertEquals(['liberado' => 4, 'segurado' => 5, 'recusado' => 31], $outcomes);
        $this->assertSame([1_000_000 - 9000, 5000], [$this->cents($marina), $this->cents($marina, 'held')]);
        $this->assertSame(4, LedgerTransaction::query()->whereIn('kind', ['transfer', 'pix'])->count());
        $this->assertEquals([5, 31], [FraudReview::query()->where('status', ReviewStatus::Pending)->count(), FraudReview::query()->where('status', ReviewStatus::Denied)->count()]);
        $this->assertSame(36, AuditEvent::query()->count());
        $this->assertBankInvariants();
    }

    public function test_the_same_held_request_in_forty_processes_is_held_once(): void
    {
        [$marina, , $walletId] = $this->pair(1_000_000);

        $outcomes = $this->outcomes($this->race(ScreenedSend::class, self::PROCESSES, [
            'from' => $this->walletOf($marina)->id,
            'cents' => 250000,
            'destinations' => array_fill(0, self::PROCESSES, ['wallet' => $walletId, 'key' => null, 'request' => 'mesmo']),
        ]));

        $this->assertEquals(['segurado' => self::PROCESSES], $outcomes);
        $this->assertSame([750000, 250000, 1], [$this->cents($marina), $this->cents($marina, 'held'), FraudReview::query()->count()]);
        $this->assertBankInvariants();
    }

    public function test_operators_and_the_routine_deciding_together_decide_once(): void
    {
        [$marina, $bruno, $walletId] = $this->pair(1_000_000);
        $this->race(ScreenedSend::class, 1, ['from' => $this->walletOf($marina)->id, 'cents' => 250000, 'destinations' => [['wallet' => $walletId, 'key' => null, 'request' => 'segurado']]]);
        $review = FraudReview::query()->sole();

        $outcomes = $this->outcomes($this->race(DecideReview::class, 21, ['review' => $review->id, 'operator' => $this->operator()->id]));

        $this->assertEquals(['decidiu' => 1, 'Este caso já foi decidido.' => 20], $outcomes);
        $wasApproved = $review->refresh()->status === ReviewStatus::Approved;
        $this->assertSame([$wasApproved ? 750000 : 1_000_000, 0, $wasApproved ? 250000 : 0], [$this->cents($marina), $this->cents($marina, 'held'), $this->cents($bruno)]);
        $this->assertBankInvariants();
    }

    public function test_the_contest_and_the_refunds_of_who_received_never_give_back_more_than_the_pix(): void
    {
        [$marina, $bruno, $payment] = $this->paidPix();

        $outcomes = $this->outcomes($this->race(ContestPix::class, 20, ['payment' => $payment->id, 'payer' => $marina->id, 'contesting' => 5, 'cents' => 500]));

        $refunded = $outcomes['devolveu'] ?? 0;
        $this->assertSame([1, 4, 15 - $refunded], [$outcomes['contestou'], $outcomes['já contestado'], $outcomes['devolução parada'] ?? 0]);
        $case = PixMedCase::query()->sole();
        $this->assertSame([10000 - 500 * $refunded, 500 * $refunded], [$case->requested_cents, $payment->refresh()->refunded_cents]);
        $this->assertSame($case->requested_cents, $this->cents($bruno, 'held'));
        $this->assertBankInvariants();
    }

    public function test_a_contest_decided_by_everyone_at_once_ends_once(): void
    {
        [$marina, $bruno, $payment] = $this->paidPix();
        $this->race(ContestPix::class, 1, ['payment' => $payment->id, 'payer' => $marina->id, 'contesting' => 1, 'cents' => 0]);
        $case = PixMedCase::query()->sole();

        $outcomes = $this->outcomes($this->race(DecideContest::class, 20, ['case' => $case->id, 'operator' => $this->operator()->id, 'payer' => $marina->id]));

        $this->assertEquals(['decidiu' => 1, 'Este caso já foi decidido.' => 19], $outcomes);
        $wasAccepted = $case->refresh()->status === MedStatus::Refunded;
        $this->assertSame([$wasAccepted ? 100000 : 90000, $wasAccepted ? 50000 : 60000, 0], [$this->cents($marina), $this->cents($bruno), $this->cents($bruno, 'held')]);
        $this->assertBankInvariants();
    }

    /**
     * @return array{User, User, int}
     */
    private function pair(int $cents, int $receiverCents = 0): array
    {
        $bruno = $this->holderWithAccount('Bruno Dias', $receiverCents);

        return [$this->holderWithAccount('Marina Costa', $cents), $bruno, $this->walletOf($bruno)->id];
    }

    /**
     * Quem recebeu tem saldo de sobra: o que para a devolução é a contestação, e não a falta de dinheiro.
     *
     * @return array{User, User, PixPayment}
     */
    private function paidPix(): array
    {
        [$marina, $bruno] = $this->pair(100000, 50000);
        $key = app(PixKeyService::class)->register($this->walletOf($bruno), PixKeyType::Random)->key;
        $this->race(SendPix::class, 1, ['wallet_id' => $this->walletOf($marina)->id, 'key' => $key, 'cents' => 10000, 'keys' => ['golpe']]);

        return [$marina, $bruno, PixPayment::query()->sole()];
    }
}
