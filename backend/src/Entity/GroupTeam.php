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
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Team placed into a group/table, plus manual overrides of the computed standings:
 * - lotsRank: result of drawing lots (last tie-breaker, set by admin);
 * - qualifiedOverride: manual "advances / doesn't advance" (withdrawal, lots), always with a reason (audit log).
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['group_id', 'competition_team_id'])]
#[UniqueEntity(['group', 'competitionTeam'])]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(securityPostDenormalize: "is_granted('COMPETITION_STRUCTURE_EDIT', object)"),
        new Patch(security: "is_granted('COMPETITION_EDIT', object)"),
        // Hard delete is fine here: it is a placement, not a business record
        new Delete(security: "is_granted('COMPETITION_STRUCTURE_EDIT', object)"),
    ],
    normalizationContext: ['groups' => ['groupteam:read', 'participant:ref', 'team:ref']],
    denormalizationContext: ['groups' => ['groupteam:write']],
)]
#[ApiFilter(SearchFilter::class, properties: ['group' => 'exact', 'group.stage' => 'exact'])]
class GroupTeam implements CompetitionOwnedInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['groupteam:read', 'stage:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: StageGroup::class, inversedBy: 'teams')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['groupteam:read', 'groupteam:write'])]
    private ?StageGroup $group = null;

    #[ORM\ManyToOne(targetEntity: CompetitionTeam::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['groupteam:read', 'groupteam:write', 'stage:read'])]
    private ?CompetitionTeam $competitionTeam = null;

    // Position in the draw; also used as pot/seed for the schedule generator
    #[ORM\Column(type: 'smallint')]
    #[Groups(['groupteam:read', 'groupteam:write', 'stage:read'])]
    private int $seed = 0;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Groups(['groupteam:read', 'groupteam:write'])]
    private ?int $lotsRank = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['groupteam:read', 'groupteam:write'])]
    private ?bool $qualifiedOverride = null;

    #[ORM\Column(type: 'smallint')]
    #[Groups(['groupteam:read', 'groupteam:write'])]
    private int $pointsAdjustment = 0;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGroup(): ?StageGroup
    {
        return $this->group;
    }

    public function setGroup(?StageGroup $group): static
    {
        $this->group = $group;

        return $this;
    }

    public function getCompetition(): ?Competition
    {
        return $this->group?->getCompetition();
    }

    public function getLeague(): ?League
    {
        return $this->group?->getLeague();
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

    public function getSeed(): int
    {
        return $this->seed;
    }

    public function setSeed(int $seed): static
    {
        $this->seed = $seed;

        return $this;
    }

    public function getLotsRank(): ?int
    {
        return $this->lotsRank;
    }

    public function setLotsRank(?int $lotsRank): static
    {
        $this->lotsRank = $lotsRank;

        return $this;
    }

    public function getQualifiedOverride(): ?bool
    {
        return $this->qualifiedOverride;
    }

    public function setQualifiedOverride(?bool $qualifiedOverride): static
    {
        $this->qualifiedOverride = $qualifiedOverride;

        return $this;
    }

    public function getPointsAdjustment(): int
    {
        return $this->pointsAdjustment;
    }

    public function setPointsAdjustment(int $pointsAdjustment): static
    {
        $this->pointsAdjustment = $pointsAdjustment;

        return $this;
    }
}
