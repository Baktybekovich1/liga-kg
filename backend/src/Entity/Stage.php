<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Dto\GenerateScheduleInput;
use App\Dto\PlayoffDrawInput;
use App\Dto\Standings\StageStandings;
use App\Entity\Traits\ArchivableTrait;
use App\Entity\Traits\TimestampableTrait;
use App\Enum\PlayoffDrawResolution;
use App\Enum\PlayoffSeeding;
use App\Enum\StageStatus;
use App\Enum\StageType;
use App\State\ArchiveProcessor;
use App\State\StageGenerateScheduleProcessor;
use App\State\StagePlayoffDrawProcessor;
use App\State\StageStandingsProvider;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Stage of a competition with its own format: round robin, groups or playoff.
 * E.g. "groups → playoff" or "round robin of 8 → top-4 playoff".
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(securityPostDenormalize: "is_granted('COMPETITION_STRUCTURE_EDIT', object)"),
        new Patch(security: "is_granted('COMPETITION_STRUCTURE_EDIT', object)"),
        new Delete(security: "is_granted('COMPETITION_STRUCTURE_EDIT', object)", processor: ArchiveProcessor::class),
        // Draft rounds and games for round robin / groups; admin then edits dates and publishes
        new Post(
            uriTemplate: '/stages/{id}/generate-schedule',
            security: "is_granted('ROLE_LEAGUE_ADMIN')",
            read: false,
            input: GenerateScheduleInput::class,
            processor: StageGenerateScheduleProcessor::class,
            denormalizationContext: [],
            name: 'stage_generate_schedule',
        ),
        // Builds the playoff bracket from qualifiers of the previous stage (classic seeding) or manual pairs
        new Post(
            uriTemplate: '/stages/{id}/playoff-draw',
            security: "is_granted('ROLE_LEAGUE_ADMIN')",
            read: false,
            input: PlayoffDrawInput::class,
            processor: StagePlayoffDrawProcessor::class,
            denormalizationContext: [],
            name: 'stage_playoff_draw',
        ),
        new Get(
            uriTemplate: '/stages/{id}/standings',
            output: StageStandings::class,
            provider: StageStandingsProvider::class,
            normalizationContext: ['groups' => ['standings']],
            name: 'stage_standings',
        ),
    ],
    normalizationContext: ['groups' => ['stage:read']],
    denormalizationContext: ['groups' => ['stage:write']],
    order: ['sortOrder' => 'ASC'],
)]
#[ApiFilter(SearchFilter::class, properties: ['competition' => 'exact'])]
class Stage implements ArchivableInterface, CompetitionOwnedInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['stage:read', 'competition:read', 'stage:ref'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Competition::class, inversedBy: 'stages')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['stage:read', 'stage:write'])]
    private ?Competition $competition = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Groups(['stage:read', 'stage:write', 'competition:read', 'stage:ref'])]
    private string $name = '';

    #[ORM\Column(length: 16, enumType: StageType::class)]
    #[Groups(['stage:read', 'stage:write', 'competition:read', 'stage:ref'])]
    private StageType $type = StageType::RoundRobin;

    #[ORM\Column(type: 'smallint')]
    #[Groups(['stage:read', 'stage:write', 'competition:read'])]
    private int $sortOrder = 0;

    #[ORM\Column(length: 16, enumType: StageStatus::class)]
    #[Groups(['stage:read', 'competition:read'])]
    private StageStatus $status = StageStatus::Pending;

    // Round robin / groups: how many times everyone meets everyone (1 or 2 legs)
    #[ORM\Column(type: 'smallint')]
    #[Assert\Range(min: 1, max: 4)]
    #[Groups(['stage:read', 'stage:write', 'competition:read'])]
    private int $roundRobinCycles = 1;

    // Groups only
    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 1, max: 32)]
    #[Groups(['stage:read', 'stage:write', 'competition:read'])]
    private ?int $groupsCount = null;

    // How many teams advance from each group/table to the next stage. Null = nobody (final stage)
    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 1, max: 64)]
    #[Groups(['stage:read', 'stage:write', 'competition:read'])]
    private ?int $qualifiersPerGroup = null;

    // Playoff only
    #[ORM\Column(length: 16, enumType: PlayoffSeeding::class)]
    #[Groups(['stage:read', 'stage:write', 'competition:read'])]
    private PlayoffSeeding $playoffSeeding = PlayoffSeeding::Classic;

    // 1 = single game (default), 2 = home and away
    #[ORM\Column(type: 'smallint')]
    #[Assert\Choice(choices: [1, 2])]
    #[Groups(['stage:read', 'stage:write', 'competition:read'])]
    private int $playoffLegs = 1;

    #[ORM\Column(length: 24, enumType: PlayoffDrawResolution::class)]
    #[Groups(['stage:read', 'stage:write', 'competition:read'])]
    private PlayoffDrawResolution $drawResolution = PlayoffDrawResolution::Penalties;

    #[ORM\Column]
    #[Groups(['stage:read', 'stage:write', 'competition:read'])]
    private bool $thirdPlaceGame = false;

    // "Reset yellow cards before this stage"
    #[ORM\Column]
    #[Groups(['stage:read', 'stage:write', 'competition:read'])]
    private bool $resetYellowCards = false;

    /** @var Collection<int, StageGroup> */
    #[ORM\OneToMany(targetEntity: StageGroup::class, mappedBy: 'stage')]
    #[ORM\OrderBy(['sortOrder' => 'ASC'])]
    #[Groups(['stage:read'])]
    private Collection $groups;

    /** @var Collection<int, Round> */
    #[ORM\OneToMany(targetEntity: Round::class, mappedBy: 'stage')]
    #[ORM\OrderBy(['number' => 'ASC'])]
    private Collection $rounds;

    public function __construct()
    {
        $this->groups = new ArrayCollection();
        $this->rounds = new ArrayCollection();
    }

    #[Assert\Callback]
    public function validateFormat(ExecutionContextInterface $context): void
    {
        if (StageType::Groups === $this->type && (null === $this->groupsCount || $this->groupsCount < 2)) {
            $context->buildViolation('Group stage needs at least 2 groups.')->atPath('groupsCount')->addViolation();
        }
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCompetition(): ?Competition
    {
        return $this->competition;
    }

    public function setCompetition(?Competition $competition): static
    {
        $this->competition = $competition;

        return $this;
    }

    public function getLeague(): ?League
    {
        return $this->competition?->getLeague();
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

    public function getType(): StageType
    {
        return $this->type;
    }

    public function setType(StageType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->sortOrder = $sortOrder;

        return $this;
    }

    public function getStatus(): StageStatus
    {
        return $this->status;
    }

    public function setStatus(StageStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getRoundRobinCycles(): int
    {
        return $this->roundRobinCycles;
    }

    public function setRoundRobinCycles(int $cycles): static
    {
        $this->roundRobinCycles = $cycles;

        return $this;
    }

    public function getGroupsCount(): ?int
    {
        return $this->groupsCount;
    }

    public function setGroupsCount(?int $groupsCount): static
    {
        $this->groupsCount = $groupsCount;

        return $this;
    }

    public function getQualifiersPerGroup(): ?int
    {
        return $this->qualifiersPerGroup;
    }

    public function setQualifiersPerGroup(?int $qualifiersPerGroup): static
    {
        $this->qualifiersPerGroup = $qualifiersPerGroup;

        return $this;
    }

    public function getPlayoffSeeding(): PlayoffSeeding
    {
        return $this->playoffSeeding;
    }

    public function setPlayoffSeeding(PlayoffSeeding $playoffSeeding): static
    {
        $this->playoffSeeding = $playoffSeeding;

        return $this;
    }

    public function getPlayoffLegs(): int
    {
        return $this->playoffLegs;
    }

    public function setPlayoffLegs(int $playoffLegs): static
    {
        $this->playoffLegs = $playoffLegs;

        return $this;
    }

    public function getDrawResolution(): PlayoffDrawResolution
    {
        return $this->drawResolution;
    }

    public function setDrawResolution(PlayoffDrawResolution $drawResolution): static
    {
        $this->drawResolution = $drawResolution;

        return $this;
    }

    public function hasThirdPlaceGame(): bool
    {
        return $this->thirdPlaceGame;
    }

    public function setThirdPlaceGame(bool $thirdPlaceGame): static
    {
        $this->thirdPlaceGame = $thirdPlaceGame;

        return $this;
    }

    public function isResetYellowCards(): bool
    {
        return $this->resetYellowCards;
    }

    public function setResetYellowCards(bool $resetYellowCards): static
    {
        $this->resetYellowCards = $resetYellowCards;

        return $this;
    }

    /** @return Collection<int, StageGroup> */
    public function getGroups(): Collection
    {
        return $this->groups;
    }

    public function addGroup(StageGroup $group): static
    {
        if (!$this->groups->contains($group)) {
            $this->groups->add($group);
            $group->setStage($this);
        }

        return $this;
    }

    /** @return Collection<int, Round> */
    public function getRounds(): Collection
    {
        return $this->rounds;
    }
}
