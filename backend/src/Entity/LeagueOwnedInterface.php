<?php

namespace App\Entity;

/**
 * Entity that belongs to exactly one league. Used by LeagueVoter and the audit log.
 */
interface LeagueOwnedInterface
{
    public function getLeague(): ?League;
}
