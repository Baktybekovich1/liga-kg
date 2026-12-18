<?php

namespace App\Controller;

use App\Entity\Award;
use App\Entity\Competition;
use App\Entity\CompetitionTeam;
use App\Entity\GameEvent;
use App\Entity\Player;
use App\Entity\Suspension;
use App\Enum\AwardKind;
use App\Enum\GameEventType;
use App\Enum\GameStatus;
use App\Enum\SuspensionKind;
use App\Security\AccessGuard;
use App\Security\Voter\LeagueAccessVoter;
use App\Service\Match\SuspensionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Disqualifications, statistics leaders, finishing a competition (with suggested awards), archiving a season.
 */
#[Route('/api/competitions/{id}', requirements: ['id' => '\d+'])]
final class CompetitionActionsController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SuspensionService $suspensions,
        private readonly AccessGuard $guard,
        private readonly \App\Service\NewsGenerator $news,
        private readonly \App\Service\Tournament\PlayoffService $playoff,
        private readonly \App\Service\Tournament\StandingsService $standings,
    ) {
    }

    /**
     * Active suspensions. Publicly only the status; the reason is for admins.
     */
    #[Route('/suspensions', methods: ['GET'])]
    public function list(Competition $competition): JsonResponse
    {
        $this->guard->assertCanView($competition);
        $admin = $this->guard->isLeagueAdminOf($competition);

        return $this->json(array_map(static fn (Suspension $s) => [
            'id' => $s->getId(),
            'kind' => $s->getKind()->value,
            'playerId' => $s->getPlayer()?->getId(),
            'playerName' => $s->getPlayer()?->getDisplayName(),
            'teamId' => $s->getCompetitionTeam()->getId(),
            'teamName' => $s->getCompetitionTeam()->getName(),
            'gamesLeft' => $s->isUntilEndOfCompetition() ? null : (int) $s->getGamesCount() - $s->getGamesServed(),
            'untilEnd' => $s->isUntilEndOfCompetition(),
        ] + ($admin ? ['reason' => $s->getReason()] : []), $this->suspensions->active($competition)));
    }

    // Manual disqualification of a player or a whole team: N games or until the end, with a reason
    #[Route('/suspensions', methods: ['POST'])]
    public function create(Competition $competition, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(LeagueAccessVoter::COMPETITION_EDIT, $competition);
        $d = $request->toArray();
        $team = $this->em->find(CompetitionTeam::class, (int) ($d['competitionTeamId'] ?? 0));
        if (!$team || $team->getCompetition() !== $competition || empty($d['reason'])) {
            return $this->json(['detail' => 'Нужны команда и причина.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $player = isset($d['playerId']) ? $this->em->find(Player::class, (int) $d['playerId']) : null;
        $untilEnd = (bool) ($d['untilEnd'] ?? false);
        $games = $untilEnd ? null : max(1, (int) ($d['games'] ?? 1));
        $s = (new Suspension($competition, $team, SuspensionKind::Manual, $games, $player))
            ->setUntilEndOfCompetition($untilEnd)->setReason((string) $d['reason']);
        $this->em->persist($s);
        $this->em->flush();

        return $this->json(['id' => $s->getId()], Response::HTTP_CREATED);
    }

    #[Route('/suspensions/{suspensionId}', methods: ['DELETE'])]
    public function cancel(Competition $competition, int $suspensionId): JsonResponse
    {
        $this->denyAccessUnlessGranted(LeagueAccessVoter::COMPETITION_EDIT, $competition);
        $s = $this->em->find(Suspension::class, $suspensionId);
        if ($s && $s->getCompetition() === $competition) {
            $s->archive();
            $this->em->flush();
        }

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    // Top scorers / assistants (only when tracked)
    #[Route('/leaders', methods: ['GET'])]
    public function leaders(Competition $competition): JsonResponse
    {
        $this->guard->assertCanView($competition);

        return $this->json([
            'goals' => $competition->getRegulation()->trackGoals ? $this->leaderboard($competition, GameEventType::Goal) : [],
            'assists' => $competition->getRegulation()->trackAssists ? $this->leaderboard($competition, GameEventType::Assist) : [],
        ]);
    }

    /**
     * Finishes the competition and suggests statistical awards (admin may change the winners).
     */
    #[Route('/finish', methods: ['POST'])]
    public function finish(Competition $competition): JsonResponse
    {
        $this->denyAccessUnlessGranted(LeagueAccessVoter::COMPETITION_EDIT, $competition);
        try {
            $competition->finish();
        } catch (\DomainException $e) {
            return $this->json(['detail' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $reg = $competition->getRegulation();
        foreach ([[AwardKind::TopScorer, 'Лучший бомбардир', GameEventType::Goal, $reg->trackGoals], [AwardKind::TopAssistant, 'Лучший ассистент', GameEventType::Assist, $reg->trackAssists]] as [$kind, $name, $type, $tracked]) {
            if (!$tracked) {
                continue;
            }
            $leader = $this->leaderboard($competition, $type)[0] ?? null;
            if (!$leader) {
                continue;
            }
            $award = $this->em->getRepository(Award::class)->findOneBy(['competition' => $competition, 'kind' => $kind])
                ?? (new Award())->setCompetition($competition)->setKind($kind)->setName($name);
            $award->suggest($this->em->find(Player::class, $leader['playerId']), $this->em->find(CompetitionTeam::class, $leader['teamId']));
            $this->em->persist($award);
        }
        if ($champion = $this->champion($competition)) {
            $this->news->champion($competition, $champion);
        }
        $this->em->flush();

        return $this->json(['status' => $competition->getStatus()->value, 'champion' => $champion]);
    }

    private function champion(Competition $competition): ?string
    {
        $stages = array_values(array_filter($competition->getStages()->toArray(), static fn ($s) => !$s->isArchived()));
        $last = end($stages);
        if (!$last) {
            return null;
        }
        if (\App\Enum\StageType::Playoff === $last->getType()) {
            $final = null;
            foreach ($last->getRounds() as $round) {
                $final = $round;
            }
            $games = array_values(array_filter($final?->getGames()->toArray() ?? [], static fn ($g) => 0 === $g->getBracketSlot()));
            usort($games, static fn ($a, $b) => $a->getLeg() <=> $b->getLeg());

            return $games ? $this->playoff->tieWinner($games, $last->getPlayoffLegs())?->getName() : null;
        }
        $group = $last->getGroups()->first();
        $rows = $group ? $this->standings->rowsForGroup($group, true) : [];

        return 1 === $last->getGroups()->count() && $rows ? $rows[0]->team->name : null;
    }

    // Closed season → read-only archive (only the super admin edits it afterwards)
    #[Route('/archive', methods: ['POST'])]
    public function archiveSeason(Competition $competition): JsonResponse
    {
        $this->denyAccessUnlessGranted(LeagueAccessVoter::COMPETITION_EDIT, $competition);
        $competition->moveToArchive();
        $this->em->flush();

        return $this->json(['status' => $competition->getStatus()->value]);
    }

    /** @return list<array{playerId: int, name: string, teamId: int, team: string, count: int}> */
    private function leaderboard(Competition $competition, GameEventType $type): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select('IDENTITY(e.player) AS playerId', 'IDENTITY(e.competitionTeam) AS teamId', 'COUNT(e.id) AS cnt')
            ->from(GameEvent::class, 'e')
            ->join('e.game', 'g')
            ->join('g.stage', 's')
            ->where('s.competition = :c AND e.type = :t AND e.player IS NOT NULL AND g.published = true AND g.status <> :forfeit')
            ->setParameter('c', $competition)->setParameter('t', $type)->setParameter('forfeit', GameStatus::Forfeit)
            ->groupBy('e.player', 'e.competitionTeam')
            ->orderBy('cnt', 'DESC')
            ->setMaxResults(20)
            ->getQuery()->getArrayResult();

        return array_map(function (array $r) {
            $player = $this->em->find(Player::class, $r['playerId']);
            $team = $this->em->find(CompetitionTeam::class, $r['teamId']);

            return ['playerId' => (int) $r['playerId'], 'name' => $player->getDisplayName(), 'teamId' => (int) $r['teamId'], 'team' => $team->getName(), 'count' => (int) $r['cnt']];
        }, $rows);
    }
}
