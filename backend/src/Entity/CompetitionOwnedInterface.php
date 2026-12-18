<?php

namespace App\Entity;

/**
 * Entity whose editability depends on its competition state (frozen regulation, archive).
 */
interface CompetitionOwnedInterface extends LeagueOwnedInterface
{
    public function getCompetition(): ?Competition;
}
