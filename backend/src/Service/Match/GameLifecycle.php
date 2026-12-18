<?php

namespace App\Service\Match;

use App\Entity\Game;
use App\Enum\GameStatus;
use App\Enum\WithdrawalPolicy;
use App\Message\LiveUpdate;
use App\Service\Tournament\PlayoffService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Side effects of a game result, shared by the admin API and the referee protocol.
 */
final readonly class GameLifecycle
{
    public function __construct(
        private EntityManagerInterface $em,
        private SuspensionService $suspensions,
        private PlayoffService $playoff,
        private MessageBusInterface $bus,
        private \App\Service\NewsGenerator $news,
    ) {
    }

    /**
     * Call after any score/status change (flushes).
     */
    public function afterChange(Game $game): void
    {
        if ($game->isPlayed() && null === $game->getProcessedAt()) {
            $this->suspensions->processPlayedGame($game);
            if (GameStatus::Forfeit === $game->getStatus()) {
                $this->registerNoShow($game);
            }
            $game->markProcessed();
        }
        $this->playoff->advance($game);
        $this->news->forGame($game);
        $this->em->flush();

        if ($game->getId() && $game->getCompetition()?->getId()) {
            $this->bus->dispatch(new LiveUpdate((int) $game->getId(), (int) $game->getCompetition()->getId()));
        }
    }

    /**
     * No-show counter; at the regulation limit the team is withdrawn and its remaining games
     * become forfeits (or the whole record is annulled by the standings calculator).
     */
    private function registerNoShow(Game $game): void
    {
        $side = $game->getForfeitLoserSide();
        $team = $side ? $game->getTeam($side) : null;
        if (!$team) {
            return;
        }
        $reg = $game->getCompetition()->getRegulation();
        $count = $team->registerNoShow();
        if (null === $reg->noShowsBeforeWithdrawal || $count < $reg->noShowsBeforeWithdrawal || $team->isWithdrawn()) {
            return;
        }
        $team->withdraw();
        if (WithdrawalPolicy::KeepForfeits !== $reg->withdrawalPolicy) {
            return;
        }
        $remaining = $this->em->createQueryBuilder()
            ->select('g')->from(Game::class, 'g')
            ->join('g.stage', 's')
            ->where('s.competition = :c AND (g.team1 = :t OR g.team2 = :t) AND g.status IN (:open)')
            ->setParameter('c', $game->getCompetition())
            ->setParameter('t', $team)
            ->setParameter('open', [GameStatus::Scheduled, GameStatus::Postponed])
            ->getQuery()->getResult();
        $forfeit = [$reg->forfeitGoalsWinner, $reg->forfeitGoalsLoser];
        foreach ($remaining as $g) {
            $loser = $g->sideOf($team);
            $g->setStatus(GameStatus::Forfeit)->setForfeitLoserSide($loser);
            $g->setScore(1 === $loser ? $forfeit[1] : $forfeit[0], 1 === $loser ? $forfeit[0] : $forfeit[1], \App\Enum\ScoreSource::Admin);
            // Automatic forfeits must not count as further no-shows
            $g->markProcessed();
        }
    }
}
