<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\DateFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Entity\Traits\ArchivableTrait;
use App\Entity\Traits\TimestampableTrait;
use App\Enum\GameStatus;
use App\Enum\ScoreSource;
use App\State\ArchiveProcessor;
use App\State\GameWriteProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A match. Named Game because "match" is a reserved word in PHP.
 * Teams are equal: there is no home/away, team1/team2 is only display order.
 * Date, time and venue are optional ("date to be announced").
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(columns: ['stage_id', 'status'])]
#[ORM\Index(columns: ['venue_id', 'date', 'time'])]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        // Manual games: postponements, replays
        new Post(
            securityPostDenormalize: "is_granted('COMPETITION_EDIT', object)",
            processor: GameWriteProcessor::class,
        ),
        // Tap on a game in the admin schedule → date / time / venue sheet
        new Patch(security: "is_granted('COMPETITION_EDIT', object)", processor: GameWriteProcessor::class),
        new Delete(security: "is_granted('COMPETITION_EDIT', object)", processor: ArchiveProcessor::class),
    ],
    normalizationContext: ['groups' => ['game:read', 'participant:ref', 'team:ref', 'venue:ref']],
    denormalizationContext: ['groups' => ['game:write']],
    order: ['date' => 'ASC', 'time' => 'ASC', 'id' => 'ASC'],
    paginationItemsPerPage: 100,
)]
#[ApiFilter(SearchFilter::class, properties: [
    'stage' => 'exact', 'round' => 'exact', 'group' => 'exact', 'status' => 'exact',
    'stage.competition' => 'exact', 'venue' => 'exact',
])]
#[ApiFilter(DateFilter::class, properties: ['date'])]
#[ApiFilter(OrderFilter::class, properties: ['date', 'time', 'id'])]
class Game implements ArchivableInterface, CompetitionOwnedInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['game:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Round::class, inversedBy: 'games')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['game:read', 'game:write'])]
    private ?Round $round = null;

    // Denormalized from round for cheap filtering
    #[ORM\ManyToOne(targetEntity: Stage::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['game:read'])]
    private ?Stage $stage = null;

    // Group / table the game counts in (null in playoff)
    #[ORM\ManyToOne(targetEntity: StageGroup::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['game:read', 'game:write'])]
    private ?StageGroup $group = null;

    // Null in a playoff slot that waits for the previous round winner
    #[ORM\ManyToOne(targetEntity: CompetitionTeam::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['game:read', 'game:write'])]
    private ?CompetitionTeam $team1 = null;

    #[ORM\ManyToOne(targetEntity: CompetitionTeam::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['game:read', 'game:write'])]
    private ?CompetitionTeam $team2 = null;

    // Text shown while a slot is undecided, e.g. "1A" or "Winner of QF 2"
    #[ORM\Column(length: 60, nullable: true)]
    #[Groups(['game:read'])]
    private ?string $placeholder1 = null;

    #[ORM\Column(length: 60, nullable: true)]
    #[Groups(['game:read'])]
    private ?string $placeholder2 = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    #[Groups(['game:read', 'game:write'])]
    private ?\DateTimeImmutable $date = null;

    #[ORM\Column(type: 'time_immutable', nullable: true)]
    #[Groups(['game:read', 'game:write'])]
    private ?\DateTimeImmutable $time = null;

    #[ORM\ManyToOne(targetEntity: Venue::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['game:read', 'game:write'])]
    private ?Venue $venue = null;

    #[ORM\Column(length: 16, enumType: GameStatus::class)]
    #[Groups(['game:read', 'game:write'])]
    private GameStatus $status = GameStatus::Scheduled;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\PositiveOrZero]
    #[Groups(['game:read', 'game:write'])]
    private ?int $score1 = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\PositiveOrZero]
    #[Groups(['game:read', 'game:write'])]
    private ?int $score2 = null;

    // Penalty shoot-out score, kept apart from the main score
    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\PositiveOrZero]
    #[Groups(['game:read', 'game:write'])]
    private ?int $penalties1 = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\PositiveOrZero]
    #[Groups(['game:read', 'game:write'])]
    private ?int $penalties2 = null;

    #[ORM\Column]
    #[Groups(['game:read', 'game:write'])]
    private bool $extraTime = false;

    // Side (1 or 2) that lost by forfeit; the score is then taken from the regulation
    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Choice(choices: [1, 2])]
    #[Groups(['game:read', 'game:write'])]
    private ?int $forfeitLoserSide = null;

    // Playoff: position inside the bracket round (0-based) and leg number for two-legged ties
    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Groups(['game:read'])]
    private ?int $bracketSlot = null;

    #[ORM\Column(type: 'smallint')]
    #[Groups(['game:read'])]
    private int $leg = 1;

    #[ORM\Column]
    #[Groups(['game:read'])]
    private bool $published = false;

    // YouTube is embedded, anything else is shown as a link
    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Url(requireTld: true)]
    #[Groups(['game:read', 'game:write'])]
    private ?string $videoUrl = null;

    // Who entered the latest score version (shown in the log)
    #[ORM\Column(length: 16, nullable: true, enumType: ScoreSource::class)]
    #[Groups(['game:read'])]
    private ?ScoreSource $scoreSource = null;

    // Referee closed the protocol; after that only admins edit it
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    #[Groups(['game:read'])]
    private ?\DateTimeImmutable $closedAt = null;

    // Suspensions / no-shows already applied for this result (idempotency of GameLifecycle)
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $processedAt = null;

    /**
     * Non-persisted: soft warnings returned after save (venue double-booked, etc.). Saving is still allowed.
     *
     * @var list<string>
     */
    #[Groups(['game:read'])]
    public array $warnings = [];

    #[Assert\Callback]
    public function validateTeams(ExecutionContextInterface $context): void
    {
        if ($this->team1 && $this->team1 === $this->team2) {
            $context->buildViolation('A team cannot play itself.')->atPath('team2')->addViolation();
        }
        foreach ([$this->team1, $this->team2] as $team) {
            if ($team && $team->getCompetition() !== $this->getCompetition()) {
                $context->buildViolation('Team is not registered in this competition.')->addViolation();
            }
        }
        if ($this->venue && $this->venue->getLeague() !== $this->getLeague()) {
            $context->buildViolation('Venue belongs to another league.')->atPath('venue')->addViolation();
        }
    }

    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function syncStage(): void
    {
        $this->stage = $this->round?->getStage();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getRound(): ?Round
    {
        return $this->round;
    }

    public function setRound(?Round $round): static
    {
        $this->round = $round;
        $this->stage = $round?->getStage();

        return $this;
    }

    public function getStage(): ?Stage
    {
        return $this->stage ?? $this->round?->getStage();
    }

    public function getCompetition(): ?Competition
    {
        return $this->getStage()?->getCompetition();
    }

    public function getLeague(): ?League
    {
        return $this->getStage()?->getLeague();
    }

    public function getGroup(): ?StageGroup
    {
        return $this->group;
    }

    public function setGroup(?StageGroup $group): static
    {
        $this->group = $group;

        return $this;
    }

    public function getTeam1(): ?CompetitionTeam
    {
        return $this->team1;
    }

    public function setTeam1(?CompetitionTeam $team1): static
    {
        $this->team1 = $team1;

        return $this;
    }

    public function getTeam2(): ?CompetitionTeam
    {
        return $this->team2;
    }

    public function setTeam2(?CompetitionTeam $team2): static
    {
        $this->team2 = $team2;

        return $this;
    }

    public function getTeam(int $side): ?CompetitionTeam
    {
        return 1 === $side ? $this->team1 : $this->team2;
    }

    public function setTeam(int $side, ?CompetitionTeam $team): static
    {
        return 1 === $side ? $this->setTeam1($team) : $this->setTeam2($team);
    }

    public function hasTeam(CompetitionTeam $team): bool
    {
        return $this->team1 === $team || $this->team2 === $team;
    }

    public function getPlaceholder1(): ?string
    {
        return $this->placeholder1;
    }

    public function getPlaceholder2(): ?string
    {
        return $this->placeholder2;
    }

    public function setPlaceholders(?string $placeholder1, ?string $placeholder2): static
    {
        $this->placeholder1 = $placeholder1;
        $this->placeholder2 = $placeholder2;

        return $this;
    }

    public function getDate(): ?\DateTimeImmutable
    {
        return $this->date;
    }

    public function setDate(?\DateTimeImmutable $date): static
    {
        $this->date = $date;

        return $this;
    }

    public function getTime(): ?\DateTimeImmutable
    {
        return $this->time;
    }

    public function setTime(?\DateTimeImmutable $time): static
    {
        $this->time = $time;

        return $this;
    }

    public function getVenue(): ?Venue
    {
        return $this->venue;
    }

    public function setVenue(?Venue $venue): static
    {
        $this->venue = $venue;

        return $this;
    }

    // Game venue or the round's default one
    #[Groups(['game:read'])]
    public function getEffectiveVenue(): ?Venue
    {
        return $this->venue ?? $this->round?->getDefaultVenue();
    }

    public function getStatus(): GameStatus
    {
        return $this->status;
    }

    public function setStatus(GameStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getScore1(): ?int
    {
        return $this->score1;
    }

    public function setScore1(?int $score1): static
    {
        $this->score1 = $score1;

        return $this;
    }

    public function getScore2(): ?int
    {
        return $this->score2;
    }

    public function setScore2(?int $score2): static
    {
        $this->score2 = $score2;

        return $this;
    }

    public function getScore(int $side): ?int
    {
        return 1 === $side ? $this->score1 : $this->score2;
    }

    public function setScore(?int $score1, ?int $score2, ScoreSource $source): static
    {
        $this->score1 = $score1;
        $this->score2 = $score2;
        $this->scoreSource = $source;

        return $this;
    }

    public function getPenalties1(): ?int
    {
        return $this->penalties1;
    }

    public function setPenalties1(?int $penalties1): static
    {
        $this->penalties1 = $penalties1;

        return $this;
    }

    public function getPenalties2(): ?int
    {
        return $this->penalties2;
    }

    public function setPenalties2(?int $penalties2): static
    {
        $this->penalties2 = $penalties2;

        return $this;
    }

    public function isExtraTime(): bool
    {
        return $this->extraTime;
    }

    public function setExtraTime(bool $extraTime): static
    {
        $this->extraTime = $extraTime;

        return $this;
    }

    public function getForfeitLoserSide(): ?int
    {
        return $this->forfeitLoserSide;
    }

    public function setForfeitLoserSide(?int $side): static
    {
        $this->forfeitLoserSide = $side;

        return $this;
    }

    public function getBracketSlot(): ?int
    {
        return $this->bracketSlot;
    }

    public function setBracketSlot(?int $bracketSlot): static
    {
        $this->bracketSlot = $bracketSlot;

        return $this;
    }

    public function getLeg(): int
    {
        return $this->leg;
    }

    public function setLeg(int $leg): static
    {
        $this->leg = $leg;

        return $this;
    }

    public function isPublished(): bool
    {
        return $this->published;
    }

    public function setPublished(bool $published): static
    {
        $this->published = $published;

        return $this;
    }

    public function getVideoUrl(): ?string
    {
        return $this->videoUrl;
    }

    public function setVideoUrl(?string $videoUrl): static
    {
        $this->videoUrl = $videoUrl;

        return $this;
    }

    public function getScoreSource(): ?ScoreSource
    {
        return $this->scoreSource;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function close(): void
    {
        $this->closedAt ??= new \DateTimeImmutable();
    }

    public function getProcessedAt(): ?\DateTimeImmutable
    {
        return $this->processedAt;
    }

    public function markProcessed(): void
    {
        $this->processedAt = new \DateTimeImmutable();
    }

    public function reopen(): void
    {
        $this->closedAt = null;
    }

    public function isPlayed(): bool
    {
        return in_array($this->status, [GameStatus::Finished, GameStatus::Forfeit], true);
    }

    // Side (1/2) of a team in this game, null if it does not play here
    public function sideOf(CompetitionTeam $team): ?int
    {
        return match ($team) {
            $this->team1 => 1,
            $this->team2 => 2,
            default => null,
        };
    }

    public function hasResult(): bool
    {
        return null !== $this->score1 && null !== $this->score2;
    }
}
