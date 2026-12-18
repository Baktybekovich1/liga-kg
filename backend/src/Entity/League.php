<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Entity\Traits\ArchivableTrait;
use App\Entity\Traits\TimestampableTrait;
use App\Enum\LeagueStatus;
use App\Repository\LeagueRepository;
use App\State\ArchiveProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: LeagueRepository::class)]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity('slug')]
#[ApiResource(
    operations: [
        new GetCollection(),
        // Public lookup goes by slug: /api/leagues/kemin
        new Get(),
        new Post(security: "is_granted('ROLE_SUPER_ADMIN')"),
        new Patch(security: "is_granted('LEAGUE_EDIT', object)"),
        new Delete(security: "is_granted('ROLE_SUPER_ADMIN')", processor: ArchiveProcessor::class),
    ],
    normalizationContext: ['groups' => ['league:read']],
    denormalizationContext: ['groups' => ['league:write']],
    order: ['name' => 'ASC'],
)]
#[ApiFilter(SearchFilter::class, properties: ['status' => 'exact'])]
class League implements ArchivableInterface, LeagueOwnedInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['league:read'])]
    #[ApiProperty(identifier: false)]
    private ?int $id = null;

    // Path segment of the league: /kemin. The resolver also allows subdomains later.
    #[ORM\Column(length: 64, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[a-z0-9][a-z0-9-]{1,62}$/')]
    // Path segments used by the frontend itself
    #[Assert\NotIdenticalTo('admin')]
    #[Assert\NotIdenticalTo('api')]
    #[Assert\NotIdenticalTo('platform')]
    #[Groups(['league:read', 'league:write', 'league:ref'])]
    #[ApiProperty(identifier: true)]
    private string $slug = '';

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Groups(['league:read', 'league:write', 'league:ref'])]
    private string $name = '';

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['league:read', 'league:write'])]
    private ?string $description = null;

    // Optional Kyrgyz translation; falls back to $description
    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['league:read', 'league:write'])]
    private ?string $descriptionKy = null;

    #[ORM\Column(length: 500, nullable: true)]
    #[Groups(['league:read', 'league:write', 'league:ref'])]
    private ?string $logoUrl = null;

    #[ORM\Column(length: 500, nullable: true)]
    #[Groups(['league:read', 'league:write'])]
    private ?string $coverUrl = null;

    // Main brand color, exposed to the frontend as a CSS variable
    #[ORM\Column(length: 7)]
    #[Assert\CssColor(formats: Assert\CssColor::HEX_LONG)]
    #[Groups(['league:read', 'league:write', 'league:ref'])]
    private string $primaryColor = '#1f7a3a';

    #[ORM\Column(length: 16, enumType: LeagueStatus::class)]
    #[Groups(['league:read', 'league:write'])]
    private LeagueStatus $status = LeagueStatus::Draft;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    #[Groups(['league:read'])]
    private ?\DateTimeImmutable $publishedAt = null;

    /** @var Collection<int, Division> */
    #[ORM\OneToMany(targetEntity: Division::class, mappedBy: 'league')]
    #[ORM\OrderBy(['sortOrder' => 'ASC'])]
    #[Groups(['league:read'])]
    private Collection $divisions;

    /** @var Collection<int, User> */
    #[ORM\ManyToMany(targetEntity: User::class, mappedBy: 'leagues')]
    private Collection $admins;

    public function __construct()
    {
        $this->divisions = new ArrayCollection();
        $this->admins = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLeague(): ?League
    {
        return $this;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = strtolower(trim($slug));

        return $this;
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getDescriptionKy(): ?string
    {
        return $this->descriptionKy;
    }

    public function setDescriptionKy(?string $descriptionKy): static
    {
        $this->descriptionKy = $descriptionKy;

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

    public function getCoverUrl(): ?string
    {
        return $this->coverUrl;
    }

    public function setCoverUrl(?string $coverUrl): static
    {
        $this->coverUrl = $coverUrl;

        return $this;
    }

    public function getPrimaryColor(): string
    {
        return $this->primaryColor;
    }

    public function setPrimaryColor(string $primaryColor): static
    {
        $this->primaryColor = strtolower($primaryColor);

        return $this;
    }

    public function getStatus(): LeagueStatus
    {
        return $this->status;
    }

    public function setStatus(LeagueStatus $status): static
    {
        if (LeagueStatus::Published === $status && LeagueStatus::Published !== $this->status) {
            $this->publishedAt = new \DateTimeImmutable();
        }
        $this->status = $status;

        return $this;
    }

    public function isPublished(): bool
    {
        return LeagueStatus::Published === $this->status;
    }

    public function getPublishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    /** @return Collection<int, Division> */
    public function getDivisions(): Collection
    {
        return $this->divisions;
    }

    /** @return Collection<int, User> */
    public function getAdmins(): Collection
    {
        return $this->admins;
    }
}
