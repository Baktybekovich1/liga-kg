<?php

namespace App\Validator;

use App\Entity\Competition;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

final class FrozenRegulationValidator extends ConstraintValidator
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$value instanceof Competition || !$constraint instanceof FrozenRegulation || null === $value->getId()) {
            return;
        }
        $user = $this->security->getUser();
        if ($value->isDraft() || ($user instanceof User && $user->isSuperAdmin())) {
            return;
        }

        $uow = $this->em->getUnitOfWork();
        $original = $uow->getOriginalEntityData($value);
        $current = (array) $value->getRegulation();
        foreach ($current as $field => $newValue) {
            $key = 'regulation.'.$field;
            if (array_key_exists($key, $original) && $original[$key] != $newValue) {
                $this->context->buildViolation($constraint->message)->atPath('regulation.'.$field)->addViolation();

                return;
            }
        }
    }
}
