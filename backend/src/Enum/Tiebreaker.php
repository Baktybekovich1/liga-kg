<?php

namespace App\Enum;

enum Tiebreaker: string
{
    // Head-to-head points (then h2h goal difference, then h2h goals scored)
    case HeadToHead = 'head_to_head';
    case GoalDifference = 'goal_difference';
    case GoalsScored = 'goals_scored';
    case Wins = 'wins';
    case FewerGoalsConceded = 'fewer_goals_conceded';
    // Drawing of lots: admin sets the order manually
    case Lots = 'lots';

    /** @return list<self> */
    public static function defaults(): array
    {
        return [self::HeadToHead, self::GoalDifference, self::GoalsScored, self::Lots];
    }
}
