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
use App\State\RosterEntryWriteProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Player registered for a team in a competition (squad). Frozen after the competition starts:
 * only typo fixes by admin, with audit log.
 * One team per player per competition, unique number per team: partial unique indexes
 * (archived rows are excluded).
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\UniqueConstraint(name: 'uniq_roster_competition_player', columns: ['competition_id', 'player_id'], options: ['where' => '(archived_at IS NULL)'])]
#[ORM\UniqueConstraint(name: 'uniq_roster_team_number', columns: ['competition_team_id', 'shirt_number'], options: ['where' => '((archived_at IS NULL) AND (shirt_number IS NOT NULL))'])]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(securityPostDenormalize: "is_granted('COMPETITION_STRUCTURE_EDIT', object)"),
        new Patch(security: "is_granted('COMPETITION_EDIT', object)", processor: RosterEntryWriteProcessor::class),
        new Delete(security: "is_granted('COMPETITION_STRUCTURE_EDIT', object)", processor: ArchiveProcessor::class),
    ],
    normalizationContext: ['groups' => ['roster:read', 'player:ref']],
    denormalizationContext: ['groups' => ['roster:write']],
    order: ['shirtNumber' => 'ASC'],
)]
#[ApiFilter(SearchFilter::class, properties: ['competition' => 'exact', 'competitionTeam' => 'exact', 'player' => 'exact'])]
class RosterEntry implements ArchivableInterface, CompetitionOwnedInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['roster:read'])]
    private ?int $id = null;

    // Denormalized from competitionTeam for the "one team per competition" unique index
    #[ORM\ManyToOne(targetEntity: Competition::class)]
    #[ORM\JoinColumn(nullable: false)]
    private ?Competition $competition = null;

    #[ORM\ManyToOne(targetEntity: CompetitionTeam::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['roster:read', 'roster:write'])]
    private ?CompetitionTeam $competitionTeam = null;

    #[ORM\ManyToOne(targetEntity: Player::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['roster:read', 'roster:write'])]
    private ?Player $player = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 0, max: 999)]
    #[Groups(['roster:read', 'roster:write'])]
    private ?int $shirtNumber = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCompetition(): ?Competition
    {
        return $this->competition ?? $this->competitionTeam?->getCompetition();
    }

    public function getLeague(): ?League
    {
        return $this->getCompetition()?->getLeague();
    }

    public function getCompetitionTeam(): ?CompetitionTeam
    {
        return $this->competitionTeam;
    }

    public function setCompetitionTeam(?CompetitionTeam $competitionTeam): static
    {
        $this->competitionTeam = $competitionTeam;
        $this->competition = $competitionTeam?->getCompetition();

        return $this;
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
