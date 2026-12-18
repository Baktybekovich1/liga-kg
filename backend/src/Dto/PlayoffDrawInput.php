<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class PlayoffDrawInput
{
    /**
     * Manual seeding only: first-round pairs as CompetitionTeam ids, e.g. [[3, 8], [5, 6]].
     * Null with manual seeding → error; ignored with classic seeding.
     *
     * @var list<array{0: int, 1: int|null}>|null
     */
    #[Assert\All([new Assert\Count(exactly: 2)])]
    public ?array $pairs = null;

    // Replace an existing bracket that has no results yet
    public bool $replaceDraft = false;
}
