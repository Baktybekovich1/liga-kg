<?php

namespace App\Service\Tournament;

use App\Entity\Embeddable\Regulation;
use App\Enum\GameStatus;
use App\Enum\Tiebreaker;
use App\Enum\WithdrawalPolicy;

/**
 * Computes a group table from games according to the competition regulation.
 * Pure function: no Doctrine, so it is cheap to unit test and to run on every live score update.
 */
final class StandingsCalculator
{
    /**
     * @param list<StandingsInputTeam> $teams
     * @param list<StandingsInputGame> $games games in chronological order
     *
     * @return list<StandingsRow>
     */
    public function calculate(array $teams, array $games, Regulation $regulation, ?int $qualifiers = null): array
    {
        $annulled = [];
        foreach ($teams as $team) {
            if ($team->withdrawn && WithdrawalPolicy::Annul === $regulation->withdrawalPolicy) {
                $annulled[$team->key] = true;
            }
        }

        /** @var array<int|string, StandingsRow> $rows */
        $rows = [];
        foreach ($teams as $team) {
            if (!isset($annulled[$team->key])) {
                $rows[$team->key] = new StandingsRow($team);
            }
        }

        $counted = [];
        foreach ($games as $game) {
            if (!isset($rows[$game->team1], $rows[$game->team2]) || !$game->status->countsInTable()) {
                continue;
            }
            $score = $this->effectiveScore($game, $regulation);
            if (null === $score) {
                continue;
            }
            $counted[] = [$game->team1, $game->team2, $score[0], $score[1]];
            $this->apply($rows[$game->team1], $score[0], $score[1], $regulation, GameStatus::Live === $game->status);
            $this->apply($rows[$game->team2], $score[1], $score[0], $regulation, GameStatus::Live === $game->status);
        }

        $ordered = $this->sortByPoints(array_values($rows), $counted, $regulation);

        foreach ($ordered as $i => $row) {
            $row->position = $i + 1;
            $row->qualified = $row->team->qualifiedOverride
                ?? (null !== $qualifiers && $i < $qualifiers && !$row->team->withdrawn);
        }

        return $ordered;
    }

    /**
     * Forfeits take the score from the regulation; unplayed games return null.
     *
     * @return array{0: int, 1: int}|null
     */
    public function effectiveScore(StandingsInputGame $game, Regulation $regulation): ?array
    {
        if (GameStatus::Forfeit === $game->status && null !== $game->forfeitLoserSide) {
            return 1 === $game->forfeitLoserSide
                ? [$regulation->forfeitGoalsLoser, $regulation->forfeitGoalsWinner]
                : [$regulation->forfeitGoalsWinner, $regulation->forfeitGoalsLoser];
        }
        if (null === $game->score1 || null === $game->score2) {
            // A live game without any score yet counts as 0:0
            return GameStatus::Live === $game->status ? [0, 0] : null;
        }

        return [$game->score1, $game->score2];
    }

    private function apply(StandingsRow $row, int $for, int $against, Regulation $regulation, bool $live): void
    {
        ++$row->played;
        $row->goalsFor += $for;
        $row->goalsAgainst += $against;
        $row->live = $row->live || $live;
        if ($for > $against) {
            ++$row->won;
            $row->points += $regulation->pointsWin;
            $row->form[] = 'W';
        } elseif ($for === $against) {
            ++$row->drawn;
            $row->points += $regulation->pointsDraw;
            $row->form[] = 'D';
        } else {
            ++$row->lost;
            $row->points += $regulation->pointsLoss;
            $row->form[] = 'L';
        }
        $row->form = array_slice($row->form, -5);
    }

    /**
     * @param list<StandingsRow>                     $rows
     * @param list<array{0: mixed, 1: mixed, 2: int, 3: int}> $games
     *
     * @return list<StandingsRow>
     */
    private function sortByPoints(array $rows, array $games, Regulation $regulation): array
    {
        // Bucket by points, best first
        $buckets = [];
        foreach ($rows as $row) {
            $buckets[$row->points][] = $row;
        }
        krsort($buckets);

        $result = [];
        foreach ($buckets as $tied) {
            array_push($result, ...$this->breakTie($tied, $regulation->getTiebreakerEnums(), $games, $regulation));
        }

        return $result;
    }

    /**
     * Applies criteria in the configured order; each criterion splits the tied set into sub-buckets
     * and the remaining criteria are applied to each sub-bucket recursively.
     *
     * @param list<StandingsRow> $tied
     * @param list<Tiebreaker>   $criteria
     * @param list<array{0: mixed, 1: mixed, 2: int, 3: int}> $games
     *
     * @return list<StandingsRow>
     */
    private function breakTie(array $tied, array $criteria, array $games, Regulation $regulation): array
    {
        if (count($tied) < 2) {
            return $tied;
        }
        if ([] === $criteria) {
            // Unresolvable without lots: keep stable alphabetical order and flag it
            foreach ($tied as $row) {
                $row->needsLots = true;
            }
            usort($tied, static fn (StandingsRow $a, StandingsRow $b) => strcmp($a->team->name, $b->team->name));

            return $tied;
        }

        $criterion = array_shift($criteria);
        $keys = $this->criterionKeys($criterion, $tied, $games, $regulation);
        if (Tiebreaker::Lots === $criterion && in_array(null, $keys, true)) {
            foreach ($tied as $row) {
                $row->needsLots = true;
            }
        }

        $groups = [];
        foreach ($tied as $i => $row) {
            $groups[serialize($keys[$i])][] = $row;
        }
        // Higher key = better place. Keys are arrays compared element-wise.
        uksort($groups, static fn (string $a, string $b) => unserialize($b) <=> unserialize($a));

        $result = [];
        foreach ($groups as $group) {
            array_push($result, ...$this->breakTie($group, $criteria, $games, $regulation));
        }

        return $result;
    }

    /**
     * @param list<StandingsRow>                     $tied
     * @param list<array{0: mixed, 1: mixed, 2: int, 3: int}> $games
     *
     * @return list<array<int>|null>
     */
    private function criterionKeys(Tiebreaker $criterion, array $tied, array $games, Regulation $regulation): array
    {
        return match ($criterion) {
            Tiebreaker::HeadToHead => $this->headToHeadKeys($tied, $games, $regulation),
            Tiebreaker::GoalDifference => array_map(static fn (StandingsRow $r) => [$r->goalDifference()], $tied),
            Tiebreaker::GoalsScored => array_map(static fn (StandingsRow $r) => [$r->goalsFor], $tied),
            Tiebreaker::Wins => array_map(static fn (StandingsRow $r) => [$r->won], $tied),
            Tiebreaker::FewerGoalsConceded => array_map(static fn (StandingsRow $r) => [-$r->goalsAgainst], $tied),
            // Lower lots rank = better, so negate; null stays null (not drawn yet)
            Tiebreaker::Lots => array_map(
                static fn (StandingsRow $r) => null === $r->team->lotsRank ? null : [-$r->team->lotsRank],
                $tied,
            ),
        };
    }

    /**
     * Mini-table among the tied teams only: points, then goal difference, then goals scored.
     *
     * @param list<StandingsRow>                     $tied
     * @param list<array{0: mixed, 1: mixed, 2: int, 3: int}> $games
     *
     * @return list<array<int>>
     */
    private function headToHeadKeys(array $tied, array $games, Regulation $regulation): array
    {
        $index = [];
        foreach ($tied as $i => $row) {
            $index[$row->team->key] = $i;
        }
        $stats = array_fill(0, count($tied), ['p' => 0, 'gd' => 0, 'gf' => 0]);

        foreach ($games as [$t1, $t2, $s1, $s2]) {
            if (!isset($index[$t1], $index[$t2])) {
                continue;
            }
            foreach ([[$index[$t1], $s1, $s2], [$index[$t2], $s2, $s1]] as [$i, $for, $against]) {
                $stats[$i]['gf'] += $for;
                $stats[$i]['gd'] += $for - $against;
                $stats[$i]['p'] += match ($for <=> $against) {
                    1 => $regulation->pointsWin,
                    0 => $regulation->pointsDraw,
                    -1 => $regulation->pointsLoss,
                };
            }
        }

        return array_map(static fn (array $s) => [$s['p'], $s['gd'], $s['gf']], $stats);
    }
}
