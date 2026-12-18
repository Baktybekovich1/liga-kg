<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Entity\Traits\ArchivableTrait;
use App\Enum\GameEventType;
use App\Enum\ScoreSource;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

/**
 * Protocol event: goal, assist, yellow, red. No minutes by design.
 * Player stats are built from these rows, tied to the team the player was in at the time.
 * clientUuid lets the referee app (and its future offline mode) retry without duplicates.
 */
#[ORM\Entity]
#[ORM\Index(columns: ['game_id'])]
#[ORM\Index(columns: ['player_id', 'type'])]
#[ApiResource(
    operations: [new GetCollection(), new Get()],
    normalizationContext: ['groups' => ['event:read', 'player:ref']],
)]
#[ApiFilter(SearchFilter::class, properties: ['game' => 'exact', 'player' => 'exact', 'type' => 'exact'])]
class GameEvent implements ArchivableInterface, CompetitionOwnedInterface
{
    use ArchivableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['event:read'])]
    private ?int $id = null;

    #[ORM\Column(type: 'uuid', unique: true)]
    #[Groups(['event:read'])]
    private Uuid $clientUuid;

    #[ORM\ManyToOne(targetEntity: Game::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['event:read'])]
    private Game $game;

    #[ORM\ManyToOne(targetEntity: CompetitionTeam::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['event:read'])]
    private CompetitionTeam $competitionTeam;

    #[ORM\Column(length: 16, enumType: GameEventType::class)]
    #[Groups(['event:read'])]
    private GameEventType $type;

    // Nullable: a goal may be recorded without knowing the scorer
    #[ORM\ManyToOne(targetEntity: Player::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['event:read'])]
    private ?Player $player = null;

    // Assist → the goal it belongs to
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?GameEvent $relatedEvent = null;

    #[ORM\Column(length: 16, enumType: ScoreSource::class)]
    #[Groups(['event:read'])]
    private ScoreSource $source;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $createdBy = null;

    #[ORM\ManyToOne(targetEntity: RefereeLink::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?RefereeLink $refereeLink = null;

    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['event:read'])]
    private \DateTimeImmutable $createdAt;

    public function __construct(Game $game, CompetitionTeam $team, GameEventType $type, ScoreSource $source, ?Uuid $clientUuid = null)
    {
        $this->game = $game;
        $this->competitionTeam = $team;
        $this->type = $type;
        $this->source = $source;
        $this->clientUuid = $clientUuid ?? Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getClientUuid(): Uuid
    {
        return $this->clientUuid;
    }

    public function getGame(): Game
    {
        return $this->game;
    }

    public function getCompetition(): ?Competition
    {
        return $this->game->getCompetition();
    }

    public function getLeague(): ?League
    {
        return $this->game->getLeague();
    }

    public function getCompetitionTeam(): CompetitionTeam
    {
        return $this->competitionTeam;
    }

    public function getType(): GameEventType
    {
        return $this->type;
    }

    public function getPlayer(): ?Player
    {
        return $this->player;
    }

    public function setPlayer(?Player $player): static
    {
        $this->player = $player;

        return $this;
    }

    public function getRelatedEvent(): ?GameEvent
    {
        return $this->relatedEvent;
    }

    public function setRelatedEvent(?GameEvent $relatedEvent): static
    {
        $this->relatedEvent = $relatedEvent;

        return $this;
    }

    public function getSource(): ScoreSource
    {
        return $this->source;
    }

    public function setAuthor(?User $user, ?RefereeLink $link): static
    {
        $this->createdBy = $user;
        $this->refereeLink = $link;

        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function getRefereeLink(): ?RefereeLink
    {
        return $this->refereeLink;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
