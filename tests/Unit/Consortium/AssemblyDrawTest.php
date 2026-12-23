<?php

declare(strict_types=1);

namespace Tests\Unit\Consortium;

use App\Domain\Consortium\AssemblyDraw;
use App\Domain\Consortium\BidRanking;
use PHPUnit\Framework\TestCase;

final class AssemblyDrawTest extends TestCase
{
    public function test_the_same_seed_gives_the_same_order_whatever_the_list_order(): void
    {
        $order = AssemblyDraw::order('semente', range(1, 48));

        $this->assertSame($order, AssemblyDraw::order('semente', array_reverse(range(1, 48))));
        $this->assertEqualsCanonicalizing(range(1, 48), $order);
        $this->assertNotSame($order, AssemblyDraw::order('outra', range(1, 48)));
    }

    /**
     * Conferido no terminal: printf 'semente:1' | shasum -a 256, e assim com cada cota.
     */
    public function test_the_order_is_the_one_anyone_gets_with_sha256(): void
    {
        $this->assertSame([3, 4, 5, 1, 2], AssemblyDraw::order('semente', [1, 2, 3, 4, 5]));
    }

    public function test_every_quota_has_a_fair_chance_of_coming_first(): void
    {
        $firsts = array_fill(1, 8, 0);

        foreach (range(1, 8000) as $seed) {
            $firsts[AssemblyDraw::order((string) $seed, range(1, 8))[0]]++;
        }

        foreach ($firsts as $count) {
            $this->assertEqualsWithDelta(1000, $count, 150);
        }
    }

    public function test_the_highest_bid_wins_and_a_tie_goes_to_who_was_drawn_first(): void
    {
        $order = [5, 2, 9, 1];

        $this->assertSame(9, BidRanking::best([2 => 100, 9 => 300, 1 => 200], $order));
        $this->assertSame(2, BidRanking::best([1 => 300, 9 => 300, 2 => 300], $order));
        $this->assertSame(1, BidRanking::best([7 => 900, 1 => 100], $order));
        $this->assertNull(BidRanking::best([7 => 900], $order));
        $this->assertNull(BidRanking::best([], $order));
    }
}
