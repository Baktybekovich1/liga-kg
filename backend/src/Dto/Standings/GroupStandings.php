<?php

namespace App\Dto\Standings;

use Symfony\Component\Serializer\Attribute\Groups;

final class GroupStandings
{
    /** @param list<StandingsRowView> $rows */
    public function __construct(
        #[Groups(['standings'])] public int $groupId,
        #[Groups(['standings'])] public string $name,
        #[Groups(['standings'])] public array $rows,
    ) {
    }
}
