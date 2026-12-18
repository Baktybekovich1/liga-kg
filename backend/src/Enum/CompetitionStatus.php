<?php

namespace App\Enum;

enum CompetitionStatus: string
{
    // Being configured; regulation is editable, invisible to the public
    case Draft = 'draft';
    // Started: regulation and rosters are frozen
    case Active = 'active';
    // Finished: awards can be confirmed
    case Finished = 'finished';
    // Closed season: read-only, editable by super admin only
    case Archived = 'archived';

    public function isRegulationEditable(): bool
    {
        return self::Draft === $this;
    }
}
