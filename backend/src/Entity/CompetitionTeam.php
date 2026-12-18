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
use App\Enum\ParticipationStatus;
use App\State\ArchiveProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Participation of a global Team in a Competition. Keeps the team name as it was in that competition.
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(columns: ['competition_id', 'team_id'])]
#[UniqueEntity(['competition', 'team'])]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(securityPostDenormalize: "is_granted('COMPETITION_STRUCTURE_EDIT', object)"),
        new Patch(security: "is_granted('COMPETITION_EDIT', object)"),
        new Delete(security: "is_granted('COMPETITION_STRUCTURE_EDIT', object)", processor: ArchiveProcessor::class),
    ],
    normalizationContext: ['groups' => ['participant:read', 'participant:ref', 'team:ref']],
    denormalizationContext: ['groups' => ['participant:write']],
    order: ['name' => 'ASC'],
)]
#[ApiFilter(SearchFilter::class, properties: ['competition' => 'exact', 'team' => 'exact', 'status' => 'exact'])]
class CompetitionTeam implements ArchivableInterface, CompetitionOwnedInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['participant:read', 'participant:ref', 'standings'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Competition::class, inversedBy: 'teams')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['participant:read', 'participant:write'])]
    private ?Competition $competition = null;

    #[ORM\ManyToOne(targetEntity: Team::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['participant:read', 'participant:write', 'participant:ref'])]
    private ?Team $team = null;

    // Team name within this competition (snapshot; teams get renamed)
    #[ORM\Column(length: 120)]
    #[Groups(['participant:read', 'participant:write', 'participant:ref'])]
    private string $name = '';

    #[ORM\Column(length: 16, enumType: ParticipationStatus::class)]
    #[Groups(['participant:read', 'participant:write'])]
    private ParticipationStatus $status = ParticipationStatus::Approved;

    #[ORM\Column(type: 'smallint')]
    #[Groups(['participant:read'])]
    private int $noShows = 0;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    #[Groups(['participant:read'])]
    private ?\DateTimeImmutable $withdrawnAt = null;

    #[ORM\PrePersist]
    public function snapshotName(): void
    {
        if ('' === $this->name && $this->team) {
            $this->name = $this->team->getName();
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

    public function getTeam(): ?Team
    {
        return $this->team;
    }

    public function setTeam(?Team $team): static
    {
        $this->team = $team;

        return $this;
    }

    public function getName(): string
    {
        return '' !== $this->name ? $this->name : (string) $this->team?->getName();
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getStatus(): ParticipationStatus
    {
        return $this->status;
    }

    public function setStatus(ParticipationStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function isWithdrawn(): bool
    {
        return ParticipationStatus::Withdrawn === $this->status;
    }

    public function getNoShows(): int
    {
        return $this->noShows;
    }

    public function registerNoShow(): int
    {
        return ++$this->noShows;
    }

    public function withdraw(): void
    {
        $this->status = ParticipationStatus::Withdrawn;
        $this->withdrawnAt = new \DateTimeImmutable();
    }

    public function getWithdrawnAt(): ?\DateTimeImmutable
    {
        return $this->withdrawnAt;
    }
}
