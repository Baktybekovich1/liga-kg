<?php

namespace App\Service\Match;

use App\Audit\AuditContext;
use App\Entity\CompetitionTeam;
use App\Entity\Game;
use App\Entity\GameEvent;
use App\Entity\GameLineupEntry;
use App\Entity\Player;
use App\Entity\RefereeLink;
use App\Entity\RosterEntry;
use App\Entity\User;
use App\Enum\GameEventType;
use App\Enum\GameStatus;
use App\Enum\ScoreSource;
use App\Service\Tournament\TournamentException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Match protocol shared by the referee app and the admin: lineup, events, status, closing.
 * The score is always derived from goal events, so the table and the protocol never disagree.
 */
final readonly class ProtocolService
{
    public function __construct(
        private EntityManagerInterface $em,
        private SuspensionService $suspensions,
        private GameLifecycle $lifecycle,
        private AuditContext $audit,
    ) {
    }

    /**
     * Full protocol snapshot for the referee/admin UI.
     *
     * @return array<string, mixed>
     */
    public function snapshot(Game $game): array
    {
        $competition = $game->getCompetition();
        $reg = $competition->getRegulation();
        $lineup = $this->em->getRepository(GameLineupEntry::class)->findBy(['game' => $game]);
        $inLineup = [];
        foreach ($lineup as $entry) {
            $inLineup[$entry->getPlayer()->getId()] = true;
        }
        $teams = [];
        foreach ([1, 2] as $side) {
            $team = $game->getTeam($side);
            if (!$team) {
                continue;
            }
            $players = [];
            foreach ($this->roster($team) as $entry) {
                $player = $entry->getPlayer();
                $players[] = [
                    'id' => $player->getId(),
                    'name' => $player->getDisplayName(),
                    'number' => $entry->getShirtNumber(),
                    'suspended' => $this->suspensions->isPlayerSuspended($competition, $player, $team),
                    'inLineup' => isset($inLineup[$player->getId()]),
                ];
            }
            usort($players, static fn ($a, $b) => ($a['number'] ?? 999) <=> ($b['number'] ?? 999));
            $teams[] = [
                'side' => $side,
                'id' => $team->getId(),
                'name' => $team->getName(),
                'logoUrl' => $team->getTeam()?->getLogoUrl(),
                'color' => $team->getTeam()?->getKitColor(),
                'altColor' => $team->getTeam()?->getAltKitColor(),
                'players' => $players,
            ];
        }
        // Same kit color: second team is highlighted with its alternative color
        if (2 === count($teams) && strtolower((string) $teams[0]['color']) === strtolower((string) $teams[1]['color'])) {
            $teams[1]['color'] = $teams[1]['altColor'];
        }

        $events = array_map(fn (GameEvent $e) => [
            'id' => $e->getClientUuid()->toRfc4122(),
            'type' => $e->getType()->value,
            'side' => $game->sideOf($e->getCompetitionTeam()),
            'playerId' => $e->getPlayer()?->getId(),
            'playerName' => $e->getPlayer()?->getDisplayName(),
            'relatedTo' => $e->getRelatedEvent()?->getClientUuid()->toRfc4122(),
            'source' => $e->getSource()->value,
            'createdAt' => $e->getCreatedAt()->format(\DATE_ATOM),
        ], $this->events($game));

        return [
            'game' => [
                'id' => $game->getId(),
                'status' => $game->getStatus()->value,
                'score1' => $game->getScore1(),
                'score2' => $game->getScore2(),
                'penalties1' => $game->getPenalties1(),
                'penalties2' => $game->getPenalties2(),
                'date' => $game->getDate()?->format('Y-m-d'),
                'time' => $game->getTime()?->format('H:i'),
                'venue' => $game->getEffectiveVenue()?->getName(),
                'closed' => null !== $game->getClosedAt(),
                'playoff' => null !== $game->getBracketSlot(),
                'competition' => $competition->getName(),
                'scoreSource' => $game->getScoreSource()?->value,
            ],
            'rules' => [
                'trackGoals' => $reg->trackGoals,
                'trackAssists' => $reg->trackAssists,
                'trackCards' => $reg->trackCards,
            ],
            'teams' => $teams,
            'events' => $events,
        ];
    }

    /**
     * @param list<int> $playerIds
     */
    public function setLineup(Game $game, int $side, array $playerIds): void
    {
        $this->assertOpen($game);
        $team = $game->getTeam($side) ?? throw new TournamentException('No team on this side yet.');
        $allowed = [];
        foreach ($this->roster($team) as $entry) {
            $allowed[$entry->getPlayer()->getId()] = $entry;
        }
        foreach ($this->em->getRepository(GameLineupEntry::class)->findBy(['game' => $game, 'competitionTeam' => $team]) as $old) {
            $this->em->remove($old);
        }
        $this->em->flush();
        foreach (array_unique($playerIds) as $id) {
            $entry = $allowed[$id] ?? throw new TournamentException(sprintf('Player %d is not in the roster.', $id));
            if ($this->suspensions->isPlayerSuspended($game->getCompetition(), $entry->getPlayer(), $team)) {
                throw new TournamentException(sprintf('%s is suspended and cannot be declared.', $entry->getPlayer()->getDisplayName()));
            }
            $this->em->persist(new GameLineupEntry($game, $team, $entry->getPlayer(), $entry->getShirtNumber()));
        }
        $this->em->flush();
    }

    /**
     * Adds a goal (optionally with assist) or a card. Idempotent by clientUuid (safe retries, future offline mode).
     *
     * @param array{id?: string, type: string, side: int, playerId?: int|null, assistPlayerId?: int|null} $data
     */
    public function addEvent(Game $game, array $data, ScoreSource $source, ?User $user, ?RefereeLink $link): void
    {
        $this->assertOpen($game, $source);
        $uuid = isset($data['id']) ? Uuid::fromString($data['id']) : Uuid::v7();
        // Check bypassing the soft-delete filter: an event that was sent and then undone must not come back on retry
        if (false !== $this->em->getConnection()->fetchOne('SELECT 1 FROM game_event WHERE client_uuid = ?', [$uuid->toRfc4122()])) {
            return;
        }
        $type = GameEventType::tryFrom($data['type'] ?? '') ?? throw new TournamentException('Unknown event type.');
        if (GameEventType::Assist === $type) {
            throw new TournamentException('Send the assist together with its goal.');
        }
        $reg = $game->getCompetition()->getRegulation();
        if (in_array($type, [GameEventType::YellowCard, GameEventType::RedCard], true) && !$reg->trackCards) {
            throw new TournamentException('Cards are not tracked in this competition.');
        }
        $team = $game->getTeam((int) ($data['side'] ?? 0)) ?? throw new TournamentException('Unknown side.');
        $player = $this->rosterPlayer($team, $data['playerId'] ?? null);
        if (!$player && GameEventType::Goal !== $type) {
            throw new TournamentException('A card needs a player.');
        }

        if (GameStatus::Scheduled === $game->getStatus()) {
            $game->setStatus(GameStatus::Live);
        }
        $event = (new GameEvent($game, $team, $type, $source, $uuid))->setPlayer($reg->trackGoals || GameEventType::Goal !== $type ? $player : null);
        $event->setAuthor($user, $link);
        $this->em->persist($event);

        $assistant = $this->rosterPlayer($team, $data['assistPlayerId'] ?? null);
        if (GameEventType::Goal === $type && $assistant && $reg->trackAssists && $assistant !== $player) {
            $assist = (new GameEvent($game, $team, GameEventType::Assist, $source))->setPlayer($assistant)->setRelatedEvent($event);
            $assist->setAuthor($user, $link);
            $this->em->persist($assist);
        }
        $this->em->flush();
        $this->recalculateScore($game, $source);
    }

    public function removeEvent(Game $game, string $id, ScoreSource $source): void
    {
        $this->assertOpen($game, $source);
        $event = $this->em->getRepository(GameEvent::class)->findOneBy(['game' => $game, 'clientUuid' => Uuid::fromString($id)]);
        if (!$event) {
            return;
        }
        foreach ($this->em->getRepository(GameEvent::class)->findBy(['relatedEvent' => $event]) as $assist) {
            $assist->archive();
        }
        $event->archive();
        $this->em->flush();
        $this->recalculateScore($game, $source);
    }

    public function setPenalties(Game $game, ?int $p1, ?int $p2, ScoreSource $source): void
    {
        $this->assertOpen($game, $source);
        $game->setPenalties1($p1)->setPenalties2($p2);
        $this->lifecycle->afterChange($game);
    }

    public function start(Game $game): void
    {
        $this->assertOpen($game);
        if (GameStatus::Scheduled === $game->getStatus()) {
            $game->setStatus(GameStatus::Live);
            $game->setScore($game->getScore1() ?? 0, $game->getScore2() ?? 0, ScoreSource::Referee);
        }
        $this->lifecycle->afterChange($game);
    }

    /**
     * Final whistle + review → close. After closing only admins edit the protocol (with the journal).
     */
    public function close(Game $game, ScoreSource $source): void
    {
        $this->assertOpen($game, $source);
        $this->recalculateScore($game, $source, false);
        $game->setStatus(GameStatus::Finished);
        $game->close();
        $this->lifecycle->afterChange($game);
    }

    private function recalculateScore(Game $game, ScoreSource $source, bool $notify = true): void
    {
        $goals = [1 => 0, 2 => 0];
        foreach ($this->events($game) as $e) {
            if (GameEventType::Goal === $e->getType()) {
                ++$goals[$game->sideOf($e->getCompetitionTeam()) ?? 1];
            }
        }
        $game->setScore($goals[1], $goals[2], $source);
        if ($notify) {
            $this->lifecycle->afterChange($game);
        }
    }

    /** @return list<GameEvent> */
    private function events(Game $game): array
    {
        return $this->em->getRepository(GameEvent::class)->findBy(['game' => $game], ['id' => 'ASC']);
    }

    /** @return list<RosterEntry> */
    private function roster(CompetitionTeam $team): array
    {
        return $this->em->getRepository(RosterEntry::class)->findBy(['competitionTeam' => $team]);
    }

    private function rosterPlayer(CompetitionTeam $team, mixed $playerId): ?Player
    {
        if (null === $playerId) {
            return null;
        }
        foreach ($this->roster($team) as $entry) {
            if ($entry->getPlayer()->getId() === (int) $playerId) {
                return $entry->getPlayer();
            }
        }
        throw new TournamentException('Player is not in this team\'s roster.');
    }

    private function assertOpen(Game $game, ScoreSource $source = ScoreSource::Referee): void
    {
        if (!$game->getTeam1() || !$game->getTeam2()) {
            throw new TournamentException('Both teams must be known.');
        }
        if (in_array($game->getStatus(), [GameStatus::Cancelled, GameStatus::Forfeit], true)) {
            throw new TournamentException('Game is cancelled or forfeited.');
        }
        if (null !== $game->getClosedAt() && ScoreSource::Admin !== $source) {
            throw new TournamentException('Protocol is closed. Only an admin can change it now.');
        }
        if (null !== $game->getClosedAt() && null === $this->audit->getReason()) {
            throw new TournamentException('Changing a closed protocol requires a reason (X-Audit-Reason header).');
        }
    }
}
