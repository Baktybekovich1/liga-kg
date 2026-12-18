<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class GenerateScheduleInput
{
    // Groups stage: distribute approved teams into groups (snake by registration order) if groups are empty
    public bool $autoDistribute = true;

    // Optional: prefill round dates starting from this day
    public ?\DateTimeImmutable $firstRoundDate = null;

    #[Assert\Range(min: 1, max: 60)]
    public int $daysBetweenRounds = 7;

    // Replace an existing unpublished draft
    public bool $replaceDraft = false;
}
