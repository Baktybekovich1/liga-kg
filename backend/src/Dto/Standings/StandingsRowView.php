<?php

namespace App\Dto\Standings;

use Symfony\Component\Serializer\Attribute\Groups;

final class StandingsRowView
{
    public function __construct(
        #[Groups(['standings'])] public int $position,
        #[Groups(['standings'])] public int $competitionTeamId,
        #[Groups(['standings'])] public string $teamName,
        #[Groups(['standings'])] public ?string $logoUrl,
        #[Groups(['standings'])] public int $played,
        #[Groups(['standings'])] public int $won,
        #[Groups(['standings'])] public int $drawn,
        #[Groups(['standings'])] public int $lost,
        #[Groups(['standings'])] public int $goalsFor,
        #[Groups(['standings'])] public int $goalsAgainst,
        #[Groups(['standings'])] public int $goalDifference,
        #[Groups(['standings'])] public int $points,
        #[Groups(['standings'])] public bool $live,
        #[Groups(['standings'])] public bool $qualified,
        #[Groups(['standings'])] public bool $needsLots,
        #[Groups(['standings'])] public bool $withdrawn,
        /** @var list<string> */
        #[Groups(['standings'])] public array $form,
    ) {
    }
}
