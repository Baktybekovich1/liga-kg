<?php

namespace App\Audit;

use App\Entity\RefereeLink;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Who is changing data right now and why. The reason comes from the "X-Audit-Reason" header
 * (URL-encoded, so non-ASCII text survives) or is set explicitly by services.
 */
final class AuditContext
{
    public const REASON_HEADER = 'X-Audit-Reason';

    private ?string $reason = null;
    private ?RefereeLink $refereeLink = null;

    public function __construct(
        private readonly Security $security,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function getReason(): ?string
    {
        if (null !== $this->reason) {
            return $this->reason;
        }
        $header = $this->requestStack->getMainRequest()?->headers->get(self::REASON_HEADER);

        return null !== $header && '' !== trim($header) ? trim(rawurldecode($header)) : null;
    }

    public function setReason(?string $reason): void
    {
        $this->reason = $reason;
    }

    public function actAsReferee(?RefereeLink $link): void
    {
        $this->refereeLink = $link;
    }

    /** @return array{0: string, 1: ?int, 2: ?string} actor type, id, label */
    public function getActor(): array
    {
        if (null !== $this->refereeLink) {
            return ['referee', $this->refereeLink->getId(), $this->refereeLink->getLabel() ?? 'Судья'];
        }
        $user = $this->security->getUser();
        if ($user instanceof User) {
            return ['user', $user->getId(), $user->getDisplayName() ?? $user->getUsername()];
        }

        return ['system', null, null];
    }
}
