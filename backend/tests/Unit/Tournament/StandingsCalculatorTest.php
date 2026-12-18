<?php

namespace App\Tests\Unit\Tournament;

use App\Entity\Embeddable\Regulation;
use App\Enum\GameStatus;
use App\Enum\WithdrawalPolicy;
use App\Service\Tournament\StandingsCalculator;
use App\Service\Tournament\StandingsInputGame as G;
use App\Service\Tournament\StandingsInputTeam as T;
use App\Service\Tournament\StandingsRow;
use PHPUnit\Framework\TestCase;

final class StandingsCalculatorTest extends TestCase
{
    private StandingsCalculator $calc;

    protected function setUp(): void
    {
        $this->calc = new StandingsCalculator();
    }

    /** @param list<StandingsRow> $rows */
    private static function order(array $rows): array
    {
        return array_map(static fn (StandingsRow $r) => $r->team->key, $rows);
    }

    public function testPointsAndBasicCounters(): void
    {
        $rows = $this->calc->calculate(
            [new T('a', 'A'), new T('b', 'B'), new T('c', 'C')],
            [
                new G('a', 'b', 2, 0, GameStatus::Finished),
                new G('b', 'c', 1, 1, GameStatus::Finished),
                new G('c', 'a', 3, 1, GameStatus::Finished),
                // not played yet: ignored
                new G('a', 'c', null, null, GameStatus::Scheduled),
            ],
            new Regulation(),
        );

        self::assertSame(['c', 'a', 'b'], self::order($rows));
        [$c, $a, $b] = $rows;
        self::assertSame([4, 2, 1, 1, 0], [$c->points, $c->played, $c->won, $c->drawn, $c->lost]);
        self::assertSame([3, 3, 3, 0], [$a->points, $a->goalsFor, $a->goalsAgainst, $a->goalDifference()]);
        self::assertSame(1, $b->points);
    }

    public function testCustomPointsFromRegulation(): void
    {
        $reg = new Regulation();
        $reg->pointsWin = 2;
        $reg->pointsDraw = 1;
        $rows = $this->calc->calculate(
            [new T('a', 'A'), new T('b', 'B')],
            [new G('a', 'b', 1, 0, GameStatus::Finished)],
            $reg,
        );
        self::assertSame(2, $rows[0]->points);
    }

    public function testHeadToHeadBeatsGoalDifference(): void
    {
        // A and B both 3 pts; B has better GD, but A won the head-to-head
        $rows = $this->calc->calculate(
            [new T('a', 'A'), new T('b', 'B'), new T('c', 'C')],
            [
                new G('a', 'b', 1, 0, GameStatus::Finished),
                new G('b', 'c', 5, 0, GameStatus::Finished),
                new G('c', 'a', 1, 0, GameStatus::Finished),
            ],
            new Regulation(),
        );
        // All three on 3 points: h2h mini-table is the whole table → falls to GD: B +4, A 0, C -4
        self::assertSame(['b', 'a', 'c'], self::order($rows));

        $rows = $this->calc->calculate(
            [new T('a', 'A'), new T('b', 'B'), new T('c', 'C')],
            [
                new G('a', 'b', 1, 0, GameStatus::Finished),
                new G('b', 'c', 5, 0, GameStatus::Finished),
                new G('a', 'c', 0, 0, GameStatus::Finished),
                new G('b', 'c', 0, 0, GameStatus::Finished),
            ],
            new Regulation(),
        );
        // A 4 pts; B 4 pts with GD +4 vs A +1 → h2h (A beat B) puts A first
        self::assertSame(['a', 'b', 'c'], self::order($rows));
    }

    public function testCriteriaOrderIsConfigurable(): void
    {
        $reg = new Regulation();
        $reg->tiebreakers = ['goal_difference', 'head_to_head', 'lots'];
        $rows = $this->calc->calculate(
            [new T('a', 'A'), new T('b', 'B'), new T('c', 'C')],
            [
                new G('a', 'b', 1, 0, GameStatus::Finished),
                new G('b', 'c', 5, 0, GameStatus::Finished),
                new G('a', 'c', 0, 0, GameStatus::Finished),
                new G('b', 'c', 0, 0, GameStatus::Finished),
            ],
            $reg,
        );
        self::assertSame(['b', 'a', 'c'], self::order($rows));
    }

    public function testUnresolvedTieNeedsLotsUntilAdminSetsThem(): void
    {
        $games = [new G('a', 'b', 1, 1, GameStatus::Finished)];
        $rows = $this->calc->calculate([new T('a', 'Альфа'), new T('b', 'Бета')], $games, new Regulation());
        self::assertTrue($rows[0]->needsLots);
        self::assertTrue($rows[1]->needsLots);

        $rows = $this->calc->calculate([new T('a', 'Альфа', lotsRank: 2), new T('b', 'Бета', lotsRank: 1)], $games, new Regulation());
        self::assertSame(['b', 'a'], self::order($rows));
        self::assertFalse($rows[0]->needsLots);
    }

    public function testForfeitUsesRegulationScore(): void
    {
        $reg = new Regulation();
        $reg->forfeitGoalsWinner = 5;
        $reg->forfeitGoalsLoser = 0;
        $rows = $this->calc->calculate(
            [new T('a', 'A'), new T('b', 'B')],
            [new G('a', 'b', null, null, GameStatus::Forfeit, forfeitLoserSide: 1)],
            $reg,
        );
        self::assertSame('b', $rows[0]->team->key);
        self::assertSame([5, 0, 3], [$rows[0]->goalsFor, $rows[0]->goalsAgainst, $rows[0]->points]);
    }

    public function testLiveGameCountsAndFlagsTeams(): void
    {
        $rows = $this->calc->calculate(
            [new T('a', 'A'), new T('b', 'B'), new T('c', 'C')],
            [new G('a', 'b', 0, 1, GameStatus::Live)],
            new Regulation(),
        );
        $live = array_combine(self::order($rows), array_map(static fn (StandingsRow $r) => $r->live, $rows));
        self::assertSame(['b' => true, 'c' => false, 'a' => true], $live);
    }

    public function testWithdrawnTeamGamesAnnulledByPolicy(): void
    {
        $reg = new Regulation();
        $reg->withdrawalPolicy = WithdrawalPolicy::Annul;
        $teams = [new T('a', 'A'), new T('b', 'B'), new T('x', 'X', withdrawn: true)];
        $games = [new G('a', 'x', 3, 0, GameStatus::Finished), new G('a', 'b', 0, 1, GameStatus::Finished)];

        $rows = $this->calc->calculate($teams, $games, $reg);
        self::assertSame(['b', 'a'], self::order($rows));
        self::assertSame(0, $rows[1]->points);

        $reg->withdrawalPolicy = WithdrawalPolicy::KeepForfeits;
        $rows = $this->calc->calculate($teams, $games, $reg);
        self::assertCount(3, $rows);
        self::assertSame(3, $rows[0]->points);
    }

    public function testQualifiersAndManualOverride(): void
    {
        $teams = [new T('a', 'A'), new T('b', 'B', qualifiedOverride: false), new T('c', 'C', qualifiedOverride: true)];
        $games = [
            new G('a', 'b', 2, 0, GameStatus::Finished),
            new G('b', 'c', 2, 0, GameStatus::Finished),
            new G('a', 'c', 2, 0, GameStatus::Finished),
        ];
        $rows = $this->calc->calculate($teams, $games, new Regulation(), qualifiers: 2);
        $q = array_combine(self::order($rows), array_map(static fn (StandingsRow $r) => $r->qualified, $rows));
        self::assertSame(['a' => true, 'b' => false, 'c' => true], $q);
    }

    public function testPointsAdjustmentAndForm(): void
    {
        $rows = $this->calc->calculate(
            [new T('a', 'A', pointsAdjustment: -3), new T('b', 'B')],
            [new G('a', 'b', 1, 0, GameStatus::Finished), new G('a', 'b', 1, 1, GameStatus::Finished)],
            new Regulation(),
        );
        self::assertSame('a', $rows[0]->team->key);
        self::assertSame(1, $rows[0]->points);
        self::assertSame(['W', 'D'], $rows[0]->form);
    }
}
