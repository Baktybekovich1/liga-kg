<?php

namespace App\Service\Player;

use App\Entity\Player;
use App\Service\Tournament\TournamentException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Super admin merges a duplicate into the main card: the whole history moves, the duplicate is archived.
 */
final readonly class PlayerMergeService
{
    // table => player FK column
    private const REFERENCES = [
        'roster_entry' => 'player_id',
        'game_event' => 'player_id',
        'game_lineup_entry' => 'player_id',
        'player_contract' => 'player_id',
        'award' => 'player_id',
        'suspension' => 'player_id',
    ];

    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function merge(Player $duplicate, Player $target): void
    {
        if ($duplicate === $target) {
            throw new TournamentException('Нельзя объединить игрока с самим собой.');
        }
        $conn = $this->em->getConnection();
        $clash = $conn->fetchOne(
            'SELECT 1 FROM roster_entry a JOIN roster_entry b ON a.competition_id = b.competition_id
             WHERE a.player_id = ? AND b.player_id = ? AND a.archived_at IS NULL AND b.archived_at IS NULL',
            [$duplicate->getId(), $target->getId()],
        );
        if ($clash) {
            throw new TournamentException('Оба игрока заявлены в одном турнире — сначала уберите одну заявку.');
        }
        $this->em->wrapInTransaction(function () use ($conn, $duplicate, $target): void {
            foreach (self::REFERENCES as $table => $column) {
                $conn->executeStatement(sprintf('UPDATE %s SET %s = ? WHERE %s = ?', $table, $column, $column), [$target->getId(), $duplicate->getId()]);
            }
            // Fill gaps of the main card from the duplicate
            if (!$target->getBirthDate() && $duplicate->getBirthDate()) {
                $target->setBirthDate($duplicate->getBirthDate());
            }
            if (!$target->getPhotoUrl() && $duplicate->getPhotoUrl()) {
                $target->setPhotoUrl($duplicate->getPhotoUrl());
            }
            $duplicate->markMergedInto($target);
            $this->em->flush();
        });
    }

    /**
     * Similar players for "is this him?" hints when creating a player manually.
     *
     * @return list<Player>
     */
    public function similar(string $firstName, ?string $lastName): array
    {
        $qb = $this->em->createQueryBuilder()->select('p')->from(Player::class, 'p')
            ->where('LOWER(p.firstName) = :f')->setParameter('f', mb_strtolower(trim($firstName)))
            ->setMaxResults(10);
        if ($lastName) {
            $qb->andWhere('LOWER(p.lastName) LIKE :l')->setParameter('l', mb_strtolower(mb_substr(trim($lastName), 0, 4)).'%');
        }

        return $qb->getQuery()->getResult();
    }
}
