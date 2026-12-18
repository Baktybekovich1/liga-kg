<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Append-only change journal written by AuditListener for every admin/referee change.
 * Super admin sees everything, league admins see their league only (AuditLogExtension).
 */
#[ORM\Entity]
#[ORM\Index(columns: ['league_id', 'created_at'])]
#[ORM\Index(columns: ['entity_class', 'entity_id'])]
#[ApiResource(
    operations: [new GetCollection(security: "is_granted('ROLE_LEAGUE_ADMIN')")],
    normalizationContext: ['groups' => ['audit:read']],
    order: ['id' => 'DESC'],
    paginationItemsPerPage: 50,
)]
#[ApiFilter(SearchFilter::class, properties: ['league' => 'exact', 'entityClass' => 'exact', 'entityId' => 'exact'])]
class AuditLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'bigint')]
    #[Groups(['audit:read'])]
    private ?string $id = null;

    // Null for global entities (teams, players) edited outside of a league context
    #[ORM\ManyToOne(targetEntity: League::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?League $league;

    // "user", "referee" or "system"
    #[ORM\Column(length: 16)]
    #[Groups(['audit:read'])]
    private string $actorType;

    #[ORM\Column(nullable: true)]
    #[Groups(['audit:read'])]
    private ?int $actorId;

    // Human readable snapshot: username or referee link label
    #[ORM\Column(length: 120, nullable: true)]
    #[Groups(['audit:read'])]
    private ?string $actorLabel;

    // Short class name, e.g. "Game"
    #[ORM\Column(length: 64)]
    #[Groups(['audit:read'])]
    private string $entityClass;

    #[ORM\Column(length: 64)]
    #[Groups(['audit:read'])]
    private string $entityId;

    // create | update | archive | restore | <custom action>
    #[ORM\Column(length: 32)]
    #[Groups(['audit:read'])]
    private string $action;

    /** @var array<string, array{0: mixed, 1: mixed}> field => [old, new] */
    #[ORM\Column(type: 'json')]
    #[Groups(['audit:read'])]
    private array $changes;

    // Required for manual score / qualification / roster fixes
    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['audit:read'])]
    private ?string $reason;

    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['audit:read'])]
    private \DateTimeImmutable $createdAt;

    /** @param array<string, array{0: mixed, 1: mixed}> $changes */
    public function __construct(
        ?League $league,
        string $actorType,
        ?int $actorId,
        ?string $actorLabel,
        string $entityClass,
        string $entityId,
        string $action,
        array $changes,
        ?string $reason,
    ) {
        $this->league = $league;
        $this->actorType = $actorType;
        $this->actorId = $actorId;
        $this->actorLabel = $actorLabel;
        $this->entityClass = $entityClass;
        $this->entityId = $entityId;
        $this->action = $action;
        $this->changes = $changes;
        $this->reason = $reason;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function getLeague(): ?League
    {
        return $this->league;
    }

    #[Groups(['audit:read'])]
    public function getLeagueSlug(): ?string
    {
        return $this->league?->getSlug();
    }

    public function getActorType(): string
    {
        return $this->actorType;
    }

    public function getActorId(): ?int
    {
        return $this->actorId;
    }

    public function getActorLabel(): ?string
    {
        return $this->actorLabel;
    }

    public function getEntityClass(): string
    {
        return $this->entityClass;
    }

    public function getEntityId(): string
    {
        return $this->entityId;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    /** @return array<string, array{0: mixed, 1: mixed}> */
    public function getChanges(): array
    {
        return $this->changes;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
