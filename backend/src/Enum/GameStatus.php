<?php

namespace App\Enum;

enum GameStatus: string
{
    case Scheduled = 'scheduled';
    case Live = 'live';
    case Finished = 'finished';
    case Postponed = 'postponed';
    case Cancelled = 'cancelled';
    // Technical defeat (no-show etc.)
    case Forfeit = 'forfeit';

    // Counts in the standings table
    public function countsInTable(): bool
    {
        return in_array($this, [self::Live, self::Finished, self::Forfeit], true);
    }
}
