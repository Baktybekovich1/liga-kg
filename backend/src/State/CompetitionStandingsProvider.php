<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Dto\Standings\CompetitionStandings;
use App\Entity\Competition;
use App\Security\AccessGuard;
use App\Service\Tournament\StandingsService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<CompetitionStandings>
 */
final readonly class CompetitionStandingsProvider implements ProviderInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private StandingsService $standings,
        private AccessGuard $guard,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): CompetitionStandings
    {
        $competition = $this->em->find(Competition::class, $uriVariables['id'] ?? 0);
        if (!$competition) {
            throw new NotFoundHttpException();
        }
        $this->guard->assertCanView($competition);
        $publicOnly = !$this->guard->isLeagueAdminOf($competition);

        $stages = [];
        foreach ($competition->getStages() as $stage) {
            if ($stage->getType()->hasTable() && !$stage->isArchived()) {
                $stages[] = $this->standings->forStage($stage, $publicOnly);
            }
        }

        return new CompetitionStandings((int) $competition->getId(), $stages);
    }
}
