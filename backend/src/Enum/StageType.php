<?php

namespace App\Enum;

enum StageType: string
{
    // Single table, everybody plays everybody
    case RoundRobin = 'round_robin';
    // Several round-robin groups
    case Groups = 'groups';
    // Knockout bracket
    case Playoff = 'playoff';

    public function hasTable(): bool
    {
        return self::Playoff !== $this;
    }
}
