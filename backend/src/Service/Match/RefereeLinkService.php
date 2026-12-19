<?php

namespace App\Service\Match;

use App\Entity\Game;
use App\Entity\RefereeLink;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * One-time referee links: valid from the game day until the end of the next day.
 * The raw token is shown once (in the URL); only its sha256 is stored.
 */
final readonly class RefereeLinkService
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** @return array{0: RefereeLink, 1: string} link and raw token */
    public function create(Game $game, User $admin, ?string $label, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $day = $game->getDate() ?? $now;
        $from = $day->setTime(0, 0);
        // A link created after the game day is still usable until the end of the next day from now
        $until = max($day, $now)->modify('+1 day')->setTime(23, 59, 59);

        $token = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        $link = new RefereeLink($game, hash('sha256', $token), $from, $until, $admin, $label);
        $this->em->persist($link);
        $this->em->flush();

        return [$link, $token];
    }

    public function resolve(string $token, ?\DateTimeImmutable $now = null): ?RefereeLink
    {
        $link = $this->em->getRepository(RefereeLink::class)->findOneBy(['tokenHash' => hash('sha256', $token)]);

        return $link && $link->isValidAt($now ?? new \DateTimeImmutable()) ? $link : null;
    }
}
