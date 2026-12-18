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
use App\Enum\TeamStatus;
use App\State\ArchiveProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Global, permanent team. It may move between leagues; participation in a competition is CompetitionTeam,
 * so history, places and trophies survive renames and league changes.
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(security: "is_granted('ROLE_LEAGUE_ADMIN')"),
        new Patch(security: "is_granted('TEAM_EDIT', object)"),
        new Delete(security: "is_granted('TEAM_EDIT', object)", processor: ArchiveProcessor::class),
    ],
    normalizationContext: ['groups' => ['team:read']],
    denormalizationContext: ['groups' => ['team:write']],
    order: ['name' => 'ASC'],
)]
#[ApiFilter(SearchFilter::class, properties: ['name' => 'ipartial'])]
class Team implements ArchivableInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['team:read', 'team:ref'])]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Groups(['team:read', 'team:write', 'team:ref'])]
    private string $name = '';

    #[ORM\Column(length: 500, nullable: true)]
    #[Groups(['team:read', 'team:write', 'team:ref'])]
    private ?string $logoUrl = null;

    // Kit color; the referee app paints team buttons with it
    #[ORM\Column(length: 7)]
    #[Assert\CssColor(formats: Assert\CssColor::HEX_LONG)]
    #[Groups(['team:read', 'team:write', 'team:ref'])]
    private string $kitColor = '#ffffff';

    // Used when both teams have the same kit color
    #[ORM\Column(length: 7)]
    #[Assert\CssColor(formats: Assert\CssColor::HEX_LONG)]
    #[Groups(['team:read', 'team:write', 'team:ref'])]
    private string $altKitColor = '#222222';

    #[ORM\Column(length: 16, enumType: TeamStatus::class)]
    #[Groups(['team:read'])]
    private TeamStatus $status = TeamStatus::Active;

    // Team admin (captain) is reserved in the model, no UI yet
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $manager = null;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getLogoUrl(): ?string
    {
        return $this->logoUrl;
    }

    public function setLogoUrl(?string $logoUrl): static
    {
        $this->logoUrl = $logoUrl;

        return $this;
    }

    public function getKitColor(): string
    {
        return $this->kitColor;
    }

    public function setKitColor(string $kitColor): static
    {
        $this->kitColor = strtolower($kitColor);

        return $this;
    }

    public function getAltKitColor(): string
    {
        return $this->altKitColor;
    }

    public function setAltKitColor(string $altKitColor): static
    {
        $this->altKitColor = strtolower($altKitColor);

        return $this;
    }

    public function getStatus(): TeamStatus
    {
        return $this->status;
    }

    public function setStatus(TeamStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getManager(): ?User
    {
        return $this->manager;
    }

    public function setManager(?User $manager): static
    {
        $this->manager = $manager;

        return $this;
    }
}
