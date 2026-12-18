<?php

namespace App\Security;

use App\Entity\Competition;
use App\Entity\User;
use App\Enum\CompetitionStatus;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Explicit checks for custom operations that load their subject themselves.
 */
final readonly class AccessGuard
{
    public function __construct(private Security $security)
    {
    }

    public function denyUnlessGranted(string $attribute, object $subject): void
    {
        if (!$this->security->isGranted($attribute, $subject)) {
            throw new AccessDeniedException();
        }
    }

    // Public read of a competition: published league and non-draft competition, or own league for admins
    public function assertCanView(Competition $competition): void
    {
        $user = $this->security->getUser();
        if ($user instanceof User && $user->managesLeague($competition->getLeague())) {
            return;
        }
        if (!$competition->getLeague()->isPublished() || CompetitionStatus::Draft === $competition->getStatus() || $competition->isArchived()) {
            throw new NotFoundHttpException();
        }
    }

    public function isLeagueAdminOf(Competition $competition): bool
    {
        $user = $this->security->getUser();

        return $user instanceof User && $user->managesLeague($competition->getLeague());
    }
}
