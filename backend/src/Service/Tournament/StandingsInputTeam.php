<?php

namespace App\Service\Tournament;

final readonly class StandingsInputTeam
{
    public function __construct(
        public int|string $key,
        public string $name,
        // Result of drawing lots (lower = higher place); null = lots not drawn yet
        public ?int $lotsRank = null,
        public int $pointsAdjustment = 0,
        public bool $withdrawn = false,
        // Manual advance override; null = follow the table
        public ?bool $qualifiedOverride = null,
    ) {
    }
}
