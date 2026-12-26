<?php

declare(strict_types=1);

namespace Tests\Unit\Pix;

use App\Domain\Pix\EndToEndId;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class EndToEndIdTest extends TestCase
{
    public function test_it_has_the_issuer_and_the_minute_in_utc(): void
    {
        $moment = new DateTimeImmutable('2026-12-23 21:30:59', new DateTimeZone('America/Sao_Paulo'));

        $this->assertMatchesRegularExpression('/^E99999999202612240030[A-Za-z0-9]{11}$/D', EndToEndId::payment('99999999', $moment));
        $this->assertMatchesRegularExpression('/^D99999999202612240030[A-Za-z0-9]{11}$/D', EndToEndId::refund('99999999', $moment));
    }

    public function test_it_does_not_repeat_within_the_same_minute(): void
    {
        $moment = new DateTimeImmutable;
        $identifiers = array_map(fn (): string => EndToEndId::payment('99999999', $moment), range(1, 5000));

        $this->assertCount(5000, array_unique($identifiers));
    }
}
