<?php

namespace App\Tests\Unit\Tournament;

use App\Service\Tournament\RoundRobinScheduler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RoundRobinSchedulerTest extends TestCase
{
    /** @return iterable<string, array{int, int}> */
    public static function sizes(): iterable
    {
        yield 'even 6, single' => [6, 1];
        yield 'odd 5, single' => [5, 1];
        yield 'even 8, double' => [8, 2];
        yield 'two teams' => [2, 1];
    }

    #[DataProvider('sizes')]
    public function testEveryPairMeetsExactlyCyclesTimesAndNobodyPlaysTwicePerRound(int $teams, int $cycles): void
    {
        $rounds = (new RoundRobinScheduler())->generate(range(1, $teams), $cycles);

        $expectedRounds = ($teams % 2 ? $teams : $teams - 1) * $cycles;
        self::assertCount($expectedRounds, $rounds);

        $meetings = [];
        foreach ($rounds as $pairs) {
            $seen = [];
            foreach ($pairs as [$a, $b]) {
                self::assertNotSame($a, $b);
                self::assertArrayNotHasKey($a, $seen, 'team plays twice in a round');
                self::assertArrayNotHasKey($b, $seen, 'team plays twice in a round');
                $seen[$a] = $seen[$b] = true;
                $key = min($a, $b).'-'.max($a, $b);
                $meetings[$key] = ($meetings[$key] ?? 0) + 1;
            }
        }
        self::assertCount($teams * ($teams - 1) / 2, $meetings);
        self::assertSame([$cycles], array_values(array_unique($meetings)));
    }

    public function testLessThanTwoTeamsProducesNothing(): void
    {
        self::assertSame([], (new RoundRobinScheduler())->generate([1]));
    }
}
