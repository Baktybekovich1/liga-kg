<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Audit\AuditContext;
use App\Entity\Game;
use App\Enum\GameStatus;
use App\Enum\ScoreSource;
use App\Service\Match\GameLifecycle;
use App\Service\Tournament\ScheduleConflictChecker;
use App\Service\Tournament\TournamentException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Admin create/update of a game:
 * - forfeit → score from the regulation;
 * - changing an existing result requires a reason (X-Audit-Reason), written to the journal;
 * - venue/team double bookings are returned as warnings;
 * - playoff winners advance automatically.
 *
 * @implements ProcessorInterface<Game, Game>
 */
final readonly class GameWriteProcessor implements ProcessorInterface
{
    /** @param ProcessorInterface<Game, Game> $persist */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private ProcessorInterface $persist,
        private EntityManagerInterface $em,
        private AuditContext $audit,
        private ScheduleConflictChecker $conflicts,
        private GameLifecycle $lifecycle,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Game
    {
        \assert($data instanceof Game);
        $previous = $context['previous_data'] ?? null;

        if ($data->getGroup() && $data->getGroup()->getStage() !== $data->getRound()?->getStage()) {
            throw new TournamentException('Group belongs to another stage.');
        }

        if (GameStatus::Forfeit === $data->getStatus()) {
            $this->applyForfeit($data);
        }

        $scoreChanged = $previous instanceof Game && (
            $previous->getScore1() !== $data->getScore1() || $previous->getScore2() !== $data->getScore2()
            || $previous->getPenalties1() !== $data->getPenalties1() || $previous->getPenalties2() !== $data->getPenalties2()
        );
        if ($scoreChanged) {
            // Correcting an existing result (referee's or own) must be justified
            if ($previous->hasResult() && null === $this->audit->getReason()) {
                throw new TournamentException('Changing an existing result requires a reason (X-Audit-Reason header).');
            }
            $data->setScore($data->getScore1(), $data->getScore2(), ScoreSource::Admin);
        }

        $result = $this->persist->process($data, $operation, $uriVariables, $context);

        if ($scoreChanged || $previous?->getStatus() !== $data->getStatus()) {
            // Suspensions, no-shows, playoff progression, live push
            $this->lifecycle->afterChange($data);
        }

        $result->warnings = $this->conflicts->check($result);

        return $result;
    }

    private function applyForfeit(Game $game): void
    {
        $side = $game->getForfeitLoserSide();
        if (null === $side) {
            throw new TournamentException('Set forfeitLoserSide (1 or 2) for a technical defeat.');
        }
        $reg = $game->getCompetition()->getRegulation();
        [$s1, $s2] = 1 === $side
            ? [$reg->forfeitGoalsLoser, $reg->forfeitGoalsWinner]
            : [$reg->forfeitGoalsWinner, $reg->forfeitGoalsLoser];
        $game->setScore($s1, $s2, ScoreSource::Admin);
    }
}
