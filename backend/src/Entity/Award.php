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
use App\Entity\Traits\ArchivableTrait;
use App\Entity\Traits\TimestampableTrait;
use App\Enum\AwardKind;
use App\State\ArchiveProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Competition award with any admin-defined name. Statistical ones are suggested by the system
 * at the end of the competition; the admin may change the winner. Player awards show up in the player card.
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(securityPostDenormalize: "is_granted('COMPETITION_EDIT', object)"),
        new Patch(security: "is_granted('COMPETITION_EDIT', object)"),
        new Delete(security: "is_granted('COMPETITION_EDIT', object)", processor: ArchiveProcessor::class),
    ],
    normalizationContext: ['groups' => ['award:read', 'player:ref', 'participant:ref', 'team:ref']],
    denormalizationContext: ['groups' => ['award:write']],
    order: ['sortOrder' => 'ASC'],
)]
#[ApiFilter(SearchFilter::class, properties: ['competition' => 'exact', 'player' => 'exact'])]
class Award implements ArchivableInterface, CompetitionOwnedInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['award:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Competition::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['award:read', 'award:write'])]
    private ?Competition $competition = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Groups(['award:read', 'award:write'])]
    private string $name = '';

    #[ORM\Column(length: 16, enumType: AwardKind::class)]
    #[Groups(['award:read', 'award:write'])]
    private AwardKind $kind = AwardKind::Custom;

    #[ORM\ManyToOne(targetEntity: Player::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['award:read', 'award:write'])]
    private ?Player $player = null;

    // Team awards are possible but not highlighted in the UI
    #[ORM\ManyToOne(targetEntity: CompetitionTeam::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['award:read', 'award:write'])]
    private ?CompetitionTeam $competitionTeam = null;

    // True while the winner is only the system's suggestion
    #[ORM\Column]
    #[Groups(['award:read'])]
    private bool $suggested = false;

    #[ORM\Column(type: 'smallint')]
    #[Groups(['award:read', 'award:write'])]
    private int $sortOrder = 0;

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

    public function getKind(): AwardKind
    {
        return $this->kind;
    }

    public function setKind(AwardKind $kind): static
    {
        $this->kind = $kind;

        return $this;
    }

    public function getPlayer(): ?Player
    {
        return $this->player;
    }

    public function setPlayer(?Player $player): static
    {
        $this->player = $player;
        $this->suggested = false;

        return $this;
    }

    public function getCompetitionTeam(): ?CompetitionTeam
    {
        return $this->competitionTeam;
    }

    public function setCompetitionTeam(?CompetitionTeam $competitionTeam): static
    {
        $this->competitionTeam = $competitionTeam;

        return $this;
    }

    public function isSuggested(): bool
    {
        return $this->suggested;
    }

    public function suggest(?Player $player, ?CompetitionTeam $team): void
    {
        $this->player = $player;
        $this->competitionTeam = $team;
        $this->suggested = true;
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
}
