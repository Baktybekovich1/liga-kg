<?php

namespace App\Service\Tournament;

use App\Entity\Game;
use App\Enum\GameStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Soft schedule checks: produce warnings, never block saving.
 */
final readonly class ScheduleConflictChecker
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** @return list<string> */
    public function check(Game $game): array
    {
        $warnings = [];
        $date = $game->getDate();
        if (null === $date) {
            return [];
        }
        $venue = $game->getEffectiveVenue();

        $qb = $this->em->createQueryBuilder()
            ->select('g')
            ->from(Game::class, 'g')
            ->leftJoin('g.round', 'r')
            ->where('g.date = :date')
            ->andWhere('g.archivedAt IS NULL')
            ->andWhere('g.status NOT IN (:inactive)')
            ->setParameter('date', $date, 'date_immutable')
            ->setParameter('inactive', [GameStatus::Cancelled, GameStatus::Postponed]);
        if (null !== $game->getId()) {
            $qb->andWhere('g.id <> :id')->setParameter('id', $game->getId());
        }
        /** @var list<Game> $sameDay */
        $sameDay = $qb->getQuery()->getResult();

        foreach ($sameDay as $other) {
            // Same venue, same date and time
            if (null !== $venue && null !== $game->getTime() && $other->getEffectiveVenue() === $venue
                && $other->getTime()?->format('H:i') === $game->getTime()->format('H:i')) {
                $warnings[] = sprintf('На площадке «%s» в это время уже стоит матч #%d.', $venue->getName(), $other->getId());
            }
            // Same team twice a day (open question in the spec: warning only, no hard ban)
            foreach ([$game->getTeam1(), $game->getTeam2()] as $team) {
                if (null !== $team && $other->hasTeam($team)) {
                    $warnings[] = sprintf('У команды «%s» в этот день уже есть матч #%d.', $team->getName(), $other->getId());
                }
            }
        }

        return array_values(array_unique($warnings));
    }
}
