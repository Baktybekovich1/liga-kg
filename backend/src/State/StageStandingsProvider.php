<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Dto\Standings\StageStandings;
use App\Entity\Stage;
use App\Security\AccessGuard;
use App\Service\Tournament\StandingsService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProviderInterface<StageStandings>
 */
final readonly class StageStandingsProvider implements ProviderInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private StandingsService $standings,
        private AccessGuard $guard,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): StageStandings
    {
        $stage = $this->em->find(Stage::class, $uriVariables['id'] ?? 0);
        if (!$stage || !$stage->getType()->hasTable()) {
            throw new NotFoundHttpException('Stage not found or has no table.');
        }
        $this->guard->assertCanView($stage->getCompetition());

        // Admins see the table including unpublished (draft) games, the public only published ones
        return $this->standings->forStage($stage, !$this->guard->isLeagueAdminOf($stage->getCompetition()));
    }
}
