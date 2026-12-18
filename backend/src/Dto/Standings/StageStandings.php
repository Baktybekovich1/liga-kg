<?php

namespace App\Dto\Standings;

use Symfony\Component\Serializer\Attribute\Groups;

final class StageStandings
{
    /** @param list<GroupStandings> $groups */
    public function __construct(
        #[Groups(['standings'])] public int $stageId,
        #[Groups(['standings'])] public string $stageName,
        #[Groups(['standings'])] public string $type,
        #[Groups(['standings'])] public array $groups,
    ) {
    }
}
