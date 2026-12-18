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
use App\Enum\ContractType;
use App\State\ArchiveProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Player ↔ team link over time (permanent or loan). The shirt number lives here, not on the player.
 * Uniqueness of an open contract's number within a team is enforced by a partial unique index.
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(columns: ['team_id', 'end_date'])]
#[ORM\UniqueConstraint(name: 'uniq_contract_team_number', columns: ['team_id', 'shirt_number'], options: ['where' => '((end_date IS NULL) AND (archived_at IS NULL) AND (shirt_number IS NOT NULL))'])]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(securityPostDenormalize: "is_granted('TEAM_EDIT', object.getTeam())"),
        new Patch(security: "is_granted('TEAM_EDIT', object.getTeam())"),
        new Delete(security: "is_granted('TEAM_EDIT', object.getTeam())", processor: ArchiveProcessor::class),
    ],
    normalizationContext: ['groups' => ['contract:read', 'team:ref', 'player:ref']],
    denormalizationContext: ['groups' => ['contract:write']],
)]
#[ApiFilter(SearchFilter::class, properties: ['team' => 'exact', 'player' => 'exact'])]
class PlayerContract implements ArchivableInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['contract:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Player::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['contract:read', 'contract:write'])]
    private ?Player $player = null;

    #[ORM\ManyToOne(targetEntity: Team::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['contract:read', 'contract:write'])]
    private ?Team $team = null;

    #[ORM\Column(type: 'date_immutable')]
    #[Groups(['contract:read', 'contract:write'])]
    private \DateTimeImmutable $startDate;

    // Null = still active
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    #[Assert\GreaterThanOrEqual(propertyPath: 'startDate')]
    #[Groups(['contract:read', 'contract:write'])]
    private ?\DateTimeImmutable $endDate = null;

    #[ORM\Column(length: 16, enumType: ContractType::class)]
    #[Groups(['contract:read', 'contract:write'])]
    private ContractType $type = ContractType::Permanent;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 0, max: 999)]
    #[Groups(['contract:read', 'contract:write'])]
    private ?int $shirtNumber = null;

    public function __construct()
    {
        $this->startDate = new \DateTimeImmutable('today');
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getTeam(): ?Team
    {
        return $this->team;
    }

    public function setTeam(?Team $team): static
    {
        $this->team = $team;

        return $this;
    }

    public function getStartDate(): \DateTimeImmutable
    {
        return $this->startDate;
    }

    public function setStartDate(\DateTimeImmutable $startDate): static
    {
        $this->startDate = $startDate;

        return $this;
    }

    public function getEndDate(): ?\DateTimeImmutable
    {
        return $this->endDate;
    }

    public function setEndDate(?\DateTimeImmutable $endDate): static
    {
        $this->endDate = $endDate;

        return $this;
    }

    public function getType(): ContractType
    {
        return $this->type;
    }

    public function setType(ContractType $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getShirtNumber(): ?int
    {
        return $this->shirtNumber;
    }

    public function setShirtNumber(?int $shirtNumber): static
    {
        $this->shirtNumber = $shirtNumber;

        return $this;
    }
}
