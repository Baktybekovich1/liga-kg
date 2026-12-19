<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Audit\AuditContext;
use App\Entity\RosterEntry;
use App\Service\Tournament\TournamentException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * After the start rosters are frozen: an admin may only fix typos, and must say why (journal).
 *
 * @implements ProcessorInterface<RosterEntry, RosterEntry>
 */
final readonly class RosterEntryWriteProcessor implements ProcessorInterface
{
    /** @param ProcessorInterface<RosterEntry, RosterEntry> $persist */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persist,
        private AuditContext $audit,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): RosterEntry
    {
        \assert($data instanceof RosterEntry);
        $previous = $context['previous_data'] ?? null;
        if (!$data->getCompetition()->isDraft()) {
            if ($previous instanceof RosterEntry && ($previous->getPlayer() !== $data->getPlayer() || $previous->getCompetitionTeam() !== $data->getCompetitionTeam())) {
                throw new TournamentException('Rosters are frozen: no transfers after the start.');
            }
            if (null === $this->audit->getReason()) {
                throw new TournamentException('Fixing a frozen roster requires a reason (X-Audit-Reason header).');
            }
        }

        return $this->persist->process($data, $operation, $uriVariables, $context);
    }
}
