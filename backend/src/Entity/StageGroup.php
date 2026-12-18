<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Table inside a stage. A round-robin stage has exactly one group, a group stage has N ("A", "B"...).
 * Playoff stages have none. Standings are always computed per group.
 */
#[ORM\Entity]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Patch(security: "is_granted('COMPETITION_STRUCTURE_EDIT', object)"),
    ],
    normalizationContext: ['groups' => ['group:read']],
    denormalizationContext: ['groups' => ['group:write']],
)]
#[ApiFilter(SearchFilter::class, properties: ['stage' => 'exact'])]
class StageGroup implements CompetitionOwnedInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['group:read', 'stage:read', 'group:ref'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Stage::class, inversedBy: 'groups')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['group:read'])]
    private ?Stage $stage = null;

    #[ORM\Column(length: 60)]
    #[Assert\NotBlank]
    #[Groups(['group:read', 'group:write', 'stage:read', 'group:ref'])]
    private string $name = '';

    #[ORM\Column(type: 'smallint')]
    #[Groups(['group:read', 'stage:read'])]
    private int $sortOrder = 0;

    /** @var Collection<int, GroupTeam> */
    #[ORM\OneToMany(targetEntity: GroupTeam::class, mappedBy: 'group')]
    #[ORM\OrderBy(['seed' => 'ASC'])]
    #[Groups(['group:read', 'stage:read'])]
    private Collection $teams;

    public function __construct()
    {
        $this->teams = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStage(): ?Stage
    {
        return $this->stage;
    }

    public function setStage(?Stage $stage): static
    {
        $this->stage = $stage;

        return $this;
    }

    public function getCompetition(): ?Competition
    {
        return $this->stage?->getCompetition();
    }

    public function getLeague(): ?League
    {
        return $this->stage?->getLeague();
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

    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->sortOrder = $sortOrder;

        return $this;
    }

    /** @return Collection<int, GroupTeam> */
    public function getTeams(): Collection
    {
        return $this->teams;
    }
}
