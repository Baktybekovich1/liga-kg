<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * "Create based on": copies regulation and stages (no teams, games or cards)
 * from an existing competition or from a template.
 */
final class CompetitionFromSourceInput
{
    #[Assert\NotBlank]
    public string $league = '';

    public ?int $divisionId = null;

    public ?int $sourceCompetitionId = null;

    public ?int $templateId = null;

    #[Assert\NotBlank]
    public string $name = '';

    #[Assert\NotBlank]
    #[Assert\Regex('/^[a-z0-9][a-z0-9-]*$/')]
    public string $slug = '';

    public ?string $seasonLabel = null;

    #[Assert\Callback]
    public function validateSource(ExecutionContextInterface $context): void
    {
        if ((null === $this->sourceCompetitionId) === (null === $this->templateId)) {
            $context->buildViolation('Pass exactly one of sourceCompetitionId or templateId.')->addViolation();
        }
    }
}
