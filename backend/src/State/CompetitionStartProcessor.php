<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Competition;
use App\Entity\CompetitionTeam;
use App\Enum\ParticipationStatus;
use App\Enum\StageStatus;
use App\Service\Tournament\TournamentException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Starts a competition: regulation, stages and rosters become frozen.
 *
 * @implements ProcessorInterface<Competition, Competition>
 */
final readonly class CompetitionStartProcessor implements ProcessorInterface
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Competition
    {
        \assert($data instanceof Competition);

        $stages = array_values(array_filter($data->getStages()->toArray(), static fn ($s) => !$s->isArchived()));
        if ([] === $stages) {
            throw new TournamentException('Add at least one stage before starting.');
        }
        $approved = $this->em->getRepository(CompetitionTeam::class)->count([
            'competition' => $data, 'status' => ParticipationStatus::Approved, 'archivedAt' => null,
        ]);
        if ($approved < 2) {
            throw new TournamentException('At least 2 approved teams are required.');
        }

        try {
            $data->start();
        } catch (\DomainException $e) {
            throw new TournamentException($e->getMessage(), 0, $e);
        }
        $stages[0]->setStatus(StageStatus::Active);
        $this->em->flush();

        return $data;
    }
}
