<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Dto\PlayoffDrawInput;
use App\Entity\Stage;
use App\Security\AccessGuard;
use App\Security\Voter\LeagueAccessVoter;
use App\Service\Tournament\PlayoffService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<PlayoffDrawInput, Stage>
 */
final readonly class StagePlayoffDrawProcessor implements ProcessorInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private PlayoffService $playoff,
        private AccessGuard $guard,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Stage
    {
        \assert($data instanceof PlayoffDrawInput);
        $stage = $this->em->find(Stage::class, $uriVariables['id'] ?? 0) ?? throw new NotFoundHttpException();
        $this->guard->denyUnlessGranted(LeagueAccessVoter::COMPETITION_EDIT, $stage);

        $this->em->wrapInTransaction(fn () => $this->playoff->draw($stage, $data));

        return $stage;
    }
}
