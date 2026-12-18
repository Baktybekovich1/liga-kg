<?php

namespace App\Dto\Standings;

use Symfony\Component\Serializer\Attribute\Groups;

final class CompetitionStandings
{
    /** @param list<StageStandings> $stages tables of non-playoff stages, in stage order */
    public function __construct(
        #[Groups(['standings'])] public int $competitionId,
        #[Groups(['standings'])] public array $stages,
    ) {
    }
}
