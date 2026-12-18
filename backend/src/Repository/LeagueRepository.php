<?php

namespace App\Repository;

use App\Entity\League;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<League>
 */
class LeagueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, League::class);
    }

    /**
     * Single place that maps a request to a league. Today: path slug (/kemin); later also subdomains.
     */
    public function findOneBySlug(string $slug): ?League
    {
        return $this->findOneBy(['slug' => mb_strtolower($slug)]);
    }
}
