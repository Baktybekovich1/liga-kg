<?php

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/**
 * Regulation of a started competition cannot change (only super admin may fix archives).
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class FrozenRegulation extends Constraint
{
    public string $message = 'Regulation is frozen after the competition has started.';

    public function getTargets(): string
    {
        return self::CLASS_CONSTRAINT;
    }
}
