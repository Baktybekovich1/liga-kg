<?php

namespace App\Service\Tournament;

final class StandingsRow
{
    public int $position = 0;
    public int $played = 0;
    public int $won = 0;
    public int $drawn = 0;
    public int $lost = 0;
    public int $goalsFor = 0;
    public int $goalsAgainst = 0;
    public int $points = 0;
    // Team is playing right now (live table)
    public bool $live = false;
    public bool $qualified = false;
    // Tie could only be broken by lots and the admin hasn't drawn them yet
    public bool $needsLots = false;
    /** @var list<string> last results, newest last: W / D / L */
    public array $form = [];

    public function __construct(public readonly StandingsInputTeam $team)
    {
        $this->points = $team->pointsAdjustment;
    }

    public function goalDifference(): int
    {
        return $this->goalsFor - $this->goalsAgainst;
    }
}
