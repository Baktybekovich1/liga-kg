<?php

namespace App\Service\Match;

use App\Entity\Competition;
use App\Entity\CompetitionTeam;
use App\Entity\Game;
use App\Entity\GameEvent;
use App\Entity\Player;
use App\Entity\Stage;
use App\Entity\Suspension;
use App\Enum\GameEventType;
use App\Enum\SuspensionKind;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Automatic suspensions, no confirmation needed:
 * - yellow threshold reached → misses the next game, then the yellow counter starts from zero;
 * - red card → misses N games (regulation), never burns, carries over into the final;
 * - "reset yellows before this stage" restarts the yellow counter.
 * Everything resets between competitions (suspensions are per competition).
 */
final readonly class SuspensionService
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** @return list<Suspension> */
    public function active(Competition $competition): array
    {
        $all = $this->em->getRepository(Suspension::class)->findBy(['competition' => $competition]);

        return array_values(array_filter($all, static fn (Suspension $s) => $s->isActive()));
    }

    public function isPlayerSuspended(Competition $competition, Player $player, CompetitionTeam $team): bool
    {
        foreach ($this->active($competition) as $s) {
            if ($s->getPlayer() === $player || (null === $s->getPlayer() && $s->getCompetitionTeam() === $team)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Applies a played game: earlier suspensions of both teams' players are served, new ones are created from its cards.
     */
    public function processPlayedGame(Game $game): void
    {
        $competition = $game->getCompetition();
        $teams = array_filter([$game->getTeam1(), $game->getTeam2()]);

        foreach ($this->active($competition) as $s) {
            if ($s->getSourceGame() !== $game && in_array($s->getCompetitionTeam(), $teams, true) && null !== $s->getPlayer()) {
                $s->serveGame();
            }
        }

        $reg = $competition->getRegulation();
        if (!$reg->trackCards) {
            return;
        }
        /** @var list<GameEvent> $cards */
        $cards = $this->em->getRepository(GameEvent::class)->findBy(['game' => $game, 'type' => [GameEventType::YellowCard, GameEventType::RedCard]]);

        foreach ($cards as $card) {
            $player = $card->getPlayer();
            if (!$player) {
                continue;
            }
            if (GameEventType::RedCard === $card->getType() && $reg->redCardSuspensionMatches > 0) {
                $this->create($competition, $card->getCompetitionTeam(), SuspensionKind::RedCard, $reg->redCardSuspensionMatches, $player, $game);
            }
        }

        if (null === $reg->yellowCardsThreshold) {
            return;
        }
        $players = [];
        foreach ($cards as $card) {
            if (GameEventType::YellowCard === $card->getType() && $card->getPlayer()) {
                $players[$card->getPlayer()->getId()] = [$card->getPlayer(), $card->getCompetitionTeam()];
            }
        }
        foreach ($players as [$player, $team]) {
            if ($this->yellowsSinceLastSuspension($competition, $player, $game) >= $reg->yellowCardsThreshold) {
                $this->create($competition, $team, SuspensionKind::YellowCards, 1, $player, $game);
            }
        }
    }

    /**
     * Yellow cards counted from the latest reset point: stage with "reset yellows" or the last yellow-card suspension.
     */
    public function yellowsSinceLastSuspension(Competition $competition, Player $player, ?Game $upTo = null): int
    {
        $resetStageOrder = 0;
        foreach ($competition->getStages() as $stage) {
            if ($stage->isResetYellowCards() && (!$upTo || $stage->getSortOrder() <= $upTo->getStage()->getSortOrder())) {
                $resetStageOrder = max($resetStageOrder, $stage->getSortOrder());
            }
        }

        $qb = $this->em->createQueryBuilder()
            ->select('e', 'g')
            ->from(GameEvent::class, 'e')
            ->join('e.game', 'g')
            ->join('g.stage', 's')
            ->where('s.competition = :c AND e.player = :p AND e.type = :yellow AND s.sortOrder >= :reset')
            ->setParameter('c', $competition)
            ->setParameter('p', $player)
            ->setParameter('yellow', GameEventType::YellowCard)
            ->setParameter('reset', $resetStageOrder)
            ->orderBy('g.id');
        /** @var list<GameEvent> $yellows */
        $yellows = $qb->getQuery()->getResult();

        // Yellows already "spent" on an earlier suspension don't count again
        $last = $this->em->createQueryBuilder()
            ->select('IDENTITY(s.sourceGame)')
            ->from(Suspension::class, 's')
            ->join('s.sourceGame', 'g')
            ->join('g.stage', 'st')
            ->where('s.competition = :c AND s.player = :p AND s.kind = :kind AND st.sortOrder >= :reset')
            ->setParameter('c', $competition)
            ->setParameter('p', $player)
            ->setParameter('kind', SuspensionKind::YellowCards)
            ->setParameter('reset', $resetStageOrder)
            ->orderBy('s.id', 'DESC')
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult(\Doctrine\ORM\Query::HYDRATE_SINGLE_SCALAR);

        return count(array_filter($yellows, static fn (GameEvent $e) => null === $last || $e->getGame()->getId() > (int) $last));
    }

    private function create(Competition $competition, CompetitionTeam $team, SuspensionKind $kind, int $games, Player $player, Game $source): void
    {
        $suspension = (new Suspension($competition, $team, $kind, $games, $player))->setSourceGame($source);
        $this->em->persist($suspension);
    }
}
