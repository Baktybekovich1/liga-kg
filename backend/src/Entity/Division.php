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
use App\State\ArchiveProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Independent division of a league (e.g. "30+"). No promotion/relegation between divisions.
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(columns: ['league_id', 'slug'])]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(securityPostDenormalize: "is_granted('LEAGUE_EDIT', object)"),
        new Patch(security: "is_granted('LEAGUE_EDIT', object)"),
        new Delete(security: "is_granted('LEAGUE_EDIT', object)", processor: ArchiveProcessor::class),
    ],
    normalizationContext: ['groups' => ['division:read']],
    denormalizationContext: ['groups' => ['division:write']],
    order: ['sortOrder' => 'ASC'],
)]
#[ApiFilter(SearchFilter::class, properties: ['league' => 'exact', 'league.slug' => 'exact'])]
class Division implements ArchivableInterface, LeagueOwnedInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['division:read', 'league:read', 'competition:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: League::class, inversedBy: 'divisions')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['division:read', 'division:write'])]
    private ?League $league = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Groups(['division:read', 'division:write', 'league:read', 'competition:read'])]
    private string $name = '';

    #[ORM\Column(length: 64)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[a-z0-9][a-z0-9-]*$/')]
    #[Groups(['division:read', 'division:write', 'league:read', 'competition:read'])]
    private string $slug = '';

    #[ORM\Column(type: 'smallint')]
    #[Groups(['division:read', 'division:write', 'league:read'])]
    private int $sortOrder = 0;

    public function getId(): ?int
    {
        return $this->id;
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
