<?php

namespace App\Tests\Unit\Tournament;

use App\Service\Tournament\PlayoffBracket;
use PHPUnit\Framework\TestCase;

final class PlayoffBracketTest extends TestCase
{
    private PlayoffBracket $bracket;

    protected function setUp(): void
    {
        $this->bracket = new PlayoffBracket();
    }

    public function testSeedOrder(): void
    {
        self::assertSame([1, 4, 2, 3], $this->bracket->seedOrder(4));
        self::assertSame([1, 8, 4, 5, 2, 7, 3, 6], $this->bracket->seedOrder(8));
    }

    public function testClassicTop4(): void
    {
        self::assertSame([['1', '4'], ['2', '3']], $this->bracket->firstRoundPairs(['1', '2', '3', '4']));
    }

    public function testByesGoToTopSeeds(): void
    {
        $pairs = $this->bracket->firstRoundPairs(['1', '2', '3', '4', '5', '6']);
        self::assertSame([['1', null], ['4', '5'], ['2', null], ['3', '6']], $pairs);
    }

    public function testCrossGroupSeedingKeepsGroupsApart(): void
    {
        $seeded = $this->bracket->seedFromGroups([['A1', 'A2'], ['B1', 'B2']]);
        self::assertSame([['A1', 'B2'], ['B1', 'A2']], $this->bracket->firstRoundPairs($seeded));

        $seeded = $this->bracket->seedFromGroups([['A1', 'A2'], ['B1', 'B2'], ['C1', 'C2'], ['D1', 'D2']]);
        foreach ($this->bracket->firstRoundPairs($seeded) as [$x, $y]) {
            self::assertNotSame($x[0], $y[0], "$x vs $y are from the same group");
        }
    }

    public function testRoundNames(): void
    {
        self::assertSame('Финал', $this->bracket->roundName(1));
        self::assertSame('1/2 финала', $this->bracket->roundName(2));
        self::assertSame('1/4 финала', $this->bracket->roundName(4));
    }
}
