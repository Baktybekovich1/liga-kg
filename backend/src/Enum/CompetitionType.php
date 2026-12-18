<?php

namespace App\Enum;

enum CompetitionType: string
{
    // Regular season
    case Season = 'season';
    // One-off tournament, e.g. "generations game"
    case Tournament = 'tournament';
}
