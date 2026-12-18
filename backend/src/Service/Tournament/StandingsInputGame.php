<?php

namespace App\Service\Tournament;

use App\Enum\GameStatus;

/**
 * Minimal game snapshot for the standings calculator (decoupled from Doctrine).
 */
final readonly class StandingsInputGame
{
    public function __construct(
        public int|string $team1,
        public int|string $team2,
        public ?int $score1,
        public ?int $score2,
        public GameStatus $status,
        public ?int $forfeitLoserSide = null,
    ) {
    }
}
