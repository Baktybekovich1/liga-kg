<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Entity\Traits\TimestampableTrait;
use App\State\RoundPublishProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Matchday ("тур"). In a playoff stage a round is a bracket level ("1/4", "1/2", "Финал").
 * Games keep their round when postponed ("game in reserve").
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(columns: ['stage_id', 'number'])]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(securityPostDenormalize: "is_granted('COMPETITION_EDIT', object)"),
        new Patch(security: "is_granted('COMPETITION_EDIT', object)"),
        // Publishes the round and all its games
        new Post(
            uriTemplate: '/rounds/{id}/publish',
            security: "is_granted('COMPETITION_EDIT', object)",
            read: true,
            deserialize: false,
            input: false,
            processor: RoundPublishProcessor::class,
            name: 'round_publish',
        ),
    ],
    normalizationContext: ['groups' => ['round:read', 'venue:ref']],
    denormalizationContext: ['groups' => ['round:write']],
    order: ['number' => 'ASC'],
)]
#[ApiFilter(SearchFilter::class, properties: ['stage' => 'exact', 'stage.competition' => 'exact'])]
class Round implements CompetitionOwnedInterface
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['round:read', 'game:read', 'round:ref'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Stage::class, inversedBy: 'rounds')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['round:read', 'round:write'])]
    private ?Stage $stage = null;

    #[ORM\Column(type: 'smallint')]
    #[Assert\Positive]
    #[Groups(['round:read', 'round:write', 'game:read', 'round:ref'])]
    private int $number = 1;

    // Optional label, e.g. "1/4 финала"; defaults to "Тур N" on the frontend
    #[ORM\Column(length: 60, nullable: true)]
    #[Groups(['round:read', 'round:write', 'game:read', 'round:ref'])]
    private ?string $name = null;

    // Planned day of the round; each game has its own date anyway
    #[ORM\Column(type: 'date_immutable', nullable: true)]
    #[Groups(['round:read', 'round:write'])]
    private ?\DateTimeImmutable $date = null;

    // Default venue for the round's games (a game can override it)
    #[ORM\ManyToOne(targetEntity: Venue::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['round:read', 'round:write'])]
    private ?Venue $defaultVenue = null;

    // Unpublished rounds (generated drafts) are hidden from the public
    #[ORM\Column]
    #[Groups(['round:read'])]
    private bool $published = false;

    /** @var Collection<int, Game> */
    #[ORM\OneToMany(targetEntity: Game::class, mappedBy: 'round')]
    private Collection $games;

    public function __construct()
    {
        $this->games = new ArrayCollection();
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

    public function getNumber(): int
    {
        return $this->number;
    }

    public function setNumber(int $number): static
    {
        $this->number = $number;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): static
    {
        $this->name = $name;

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

    public function getDefaultVenue(): ?Venue
    {
        return $this->defaultVenue;
    }

    public function setDefaultVenue(?Venue $defaultVenue): static
    {
        $this->defaultVenue = $defaultVenue;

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

    /** @return Collection<int, Game> */
    public function getGames(): Collection
    {
        return $this->games;
    }
}
