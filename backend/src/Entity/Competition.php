<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Dto\CompetitionFromSourceInput;
use App\Dto\Standings\CompetitionStandings;
use App\Entity\Embeddable\Regulation;
use App\Entity\Traits\ArchivableTrait;
use App\Entity\Traits\TimestampableTrait;
use App\Enum\CompetitionStatus;
use App\Enum\CompetitionType;
use App\State\ArchiveProcessor;
use App\State\CompetitionFromSourceProcessor;
use App\State\CompetitionStartProcessor;
use App\State\CompetitionStandingsProvider;
use App\Validator\FrozenRegulation;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A season or a stand-alone tournament of a league (optionally inside a division).
 * Hierarchy: league → division → competition → stages → rounds → games.
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(columns: ['league_id', 'slug'])]
#[ORM\Index(columns: ['league_id', 'status'])]
#[FrozenRegulation]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(securityPostDenormalize: "is_granted('LEAGUE_EDIT', object)"),
        new Patch(security: "is_granted('COMPETITION_EDIT', object)"),
        new Delete(security: "is_granted('COMPETITION_EDIT', object)", processor: ArchiveProcessor::class),
        // "Create based on": copies regulation + stages from a competition or a template
        new Post(
            uriTemplate: '/competitions/from-source',
            input: CompetitionFromSourceInput::class,
            processor: CompetitionFromSourceProcessor::class,
            // Input DTO has no serialization groups
            denormalizationContext: [],
            normalizationContext: ['groups' => ['competition:read', 'regulation', 'league:ref', 'timestamps']],
            security: "is_granted('ROLE_LEAGUE_ADMIN')",
            name: 'competition_from_source',
        ),
        // Freezes regulation and rosters
        new Post(
            uriTemplate: '/competitions/{id}/start',
            security: "is_granted('COMPETITION_EDIT', object)",
            read: true,
            deserialize: false,
            input: false,
            processor: CompetitionStartProcessor::class,
            name: 'competition_start',
        ),
        new Get(
            uriTemplate: '/competitions/{id}/standings',
            output: CompetitionStandings::class,
            provider: CompetitionStandingsProvider::class,
            normalizationContext: ['groups' => ['standings']],
            name: 'competition_standings',
        ),
    ],
    normalizationContext: ['groups' => ['competition:read', 'regulation', 'league:ref', 'timestamps']],
    denormalizationContext: ['groups' => ['competition:write', 'regulation']],
    order: ['createdAt' => 'DESC'],
)]
#[ApiFilter(SearchFilter::class, properties: [
    'league' => 'exact', 'league.slug' => 'exact', 'division' => 'exact', 'status' => 'exact', 'slug' => 'exact',
])]
#[ApiFilter(OrderFilter::class, properties: ['createdAt', 'startsOn'])]
class Competition implements ArchivableInterface, CompetitionOwnedInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['competition:read', 'competition:ref'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: League::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['competition:read', 'competition:write'])]
    private ?League $league = null;

    #[ORM\ManyToOne(targetEntity: Division::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['competition:read', 'competition:write'])]
    private ?Division $division = null;

    #[ORM\Column(length: 160)]
    #[Assert\NotBlank]
    #[Groups(['competition:read', 'competition:write', 'competition:ref'])]
    private string $name = '';

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[a-z0-9][a-z0-9-]*$/')]
    #[Groups(['competition:read', 'competition:write', 'competition:ref'])]
    private string $slug = '';

    // Season label for the public season switcher, e.g. "2026" or "2026/27"
    #[ORM\Column(length: 32, nullable: true)]
    #[Groups(['competition:read', 'competition:write', 'competition:ref'])]
    private ?string $seasonLabel = null;

    #[ORM\Column(length: 16, enumType: CompetitionType::class)]
    #[Groups(['competition:read', 'competition:write'])]
    private CompetitionType $type = CompetitionType::Season;

    // Changed only through dedicated actions (start/finish/archive)
    #[ORM\Column(length: 16, enumType: CompetitionStatus::class)]
    #[Groups(['competition:read'])]
    private CompetitionStatus $status = CompetitionStatus::Draft;

    #[ORM\Embedded(class: Regulation::class, columnPrefix: 'reg_')]
    #[Assert\Valid]
    #[Groups(['competition:read', 'competition:write'])]
    #[ApiProperty(readableLink: true, writableLink: true)]
    private Regulation $regulation;

    // Free text below the auto-generated regulation on the public page
    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['competition:read', 'competition:write'])]
    private ?string $rulesText = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['competition:read', 'competition:write'])]
    private ?string $rulesTextKy = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    #[Groups(['competition:read', 'competition:write'])]
    private ?\DateTimeImmutable $startsOn = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    #[Groups(['competition:read'])]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    #[Groups(['competition:read'])]
    private ?\DateTimeImmutable $finishedAt = null;

    // Provenance for "create based on"
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Competition $createdFrom = null;

    /** @var Collection<int, Stage> */
    #[ORM\OneToMany(targetEntity: Stage::class, mappedBy: 'competition')]
    #[ORM\OrderBy(['sortOrder' => 'ASC'])]
    #[Groups(['competition:read'])]
    private Collection $stages;

    /** @var Collection<int, CompetitionTeam> */
    #[ORM\OneToMany(targetEntity: CompetitionTeam::class, mappedBy: 'competition')]
    private Collection $teams;

    public function __construct()
    {
        $this->regulation = new Regulation();
        $this->stages = new ArrayCollection();
        $this->teams = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCompetition(): ?Competition
    {
        return $this;
    }

    public function getLeague(): ?League
    {
        return $this->league;
    }

    public function setLeague(?League $league): static
    {
        $this->league = $league;

        return $this;
    }

    public function getDivision(): ?Division
    {
        return $this->division;
    }

    public function setDivision(?Division $division): static
    {
        $this->division = $division;

        return $this;
    }

    #[Assert\Callback]
    public function validateDivision(\Symfony\Component\Validator\Context\ExecutionContextInterface $context): void
    {
        if ($this->division && $this->league && $this->division->getLeague() !== $this->league) {
            $context->buildViolation('Division belongs to another league.')->atPath('division')->addViolation();
        }
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;

        return $this;
    }

    public function getSeasonLabel(): ?string
    {
        return $this->seasonLabel;
    }

    public function setSeasonLabel(?string $seasonLabel): static
    {
        $this->seasonLabel = $seasonLabel;

        return $this;
    }

    public function getType(): CompetitionType
    {
        return $this->type;
    }

    public function setType(CompetitionType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getStatus(): CompetitionStatus
    {
        return $this->status;
    }

    public function isDraft(): bool
    {
        return CompetitionStatus::Draft === $this->status;
    }

    public function start(): void
    {
        if (!$this->isDraft()) {
            throw new \DomainException('Competition is already started.');
        }
        $this->status = CompetitionStatus::Active;
        $this->startedAt = new \DateTimeImmutable();
    }

    public function finish(): void
    {
        if (CompetitionStatus::Active !== $this->status) {
            throw new \DomainException('Only an active competition can be finished.');
        }
        $this->status = CompetitionStatus::Finished;
        $this->finishedAt = new \DateTimeImmutable();
    }

    // Closed season goes read-only; only super admin edits it after that
    public function moveToArchive(): void
    {
        $this->status = CompetitionStatus::Archived;
    }

    public function getRegulation(): Regulation
    {
        return $this->regulation;
    }

    public function setRegulation(Regulation $regulation): static
    {
        $this->regulation = $regulation;

        return $this;
    }

    public function getRulesText(): ?string
    {
        return $this->rulesText;
    }

    public function setRulesText(?string $rulesText): static
    {
        $this->rulesText = $rulesText;

        return $this;
    }

    public function getRulesTextKy(): ?string
    {
        return $this->rulesTextKy;
    }

    public function setRulesTextKy(?string $rulesTextKy): static
    {
        $this->rulesTextKy = $rulesTextKy;

        return $this;
    }

    public function getStartsOn(): ?\DateTimeImmutable
    {
        return $this->startsOn;
    }

    public function setStartsOn(?\DateTimeImmutable $startsOn): static
    {
        $this->startsOn = $startsOn;

        return $this;
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getFinishedAt(): ?\DateTimeImmutable
    {
        return $this->finishedAt;
    }

    public function getCreatedFrom(): ?Competition
    {
        return $this->createdFrom;
    }

    public function setCreatedFrom(?Competition $createdFrom): static
    {
        $this->createdFrom = $createdFrom;

        return $this;
    }

    /** @return Collection<int, Stage> */
    public function getStages(): Collection
    {
        return $this->stages;
    }

    /** @return Collection<int, CompetitionTeam> */
    public function getTeams(): Collection
    {
        return $this->teams;
    }
}
