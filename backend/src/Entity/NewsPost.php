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
 * League news: written by admins (photo + text) or generated from events (result, champion).
 * Auto cards can be edited or hidden by the admin. Kyrgyz text is optional (falls back to Russian).
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(columns: ['league_id', 'published_at'])]
#[ORM\UniqueConstraint(name: 'uniq_news_auto_game', columns: ['kind', 'game_id'])]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(securityPostDenormalize: "is_granted('NEWS_EDIT', object)"),
        new Patch(security: "is_granted('NEWS_EDIT', object)"),
        new Delete(security: "is_granted('NEWS_EDIT', object)", processor: ArchiveProcessor::class),
    ],
    normalizationContext: ['groups' => ['news:read']],
    denormalizationContext: ['groups' => ['news:write']],
    order: ['publishedAt' => 'DESC', 'id' => 'DESC'],
    paginationItemsPerPage: 20,
)]
#[ApiFilter(SearchFilter::class, properties: ['league' => 'exact', 'league.slug' => 'exact', 'kind' => 'exact', 'game' => 'exact'])]
class NewsPost implements ArchivableInterface, LeagueOwnedInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    public const KIND_MANUAL = 'manual';
    public const KIND_RESULT = 'result';
    public const KIND_CHAMPION = 'champion';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['news:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: League::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull]
    #[Groups(['news:read', 'news:write'])]
    private ?League $league = null;

    #[ORM\Column(length: 16)]
    #[Groups(['news:read'])]
    private string $kind = self::KIND_MANUAL;

    #[ORM\Column(length: 200)]
    #[Assert\NotBlank]
    #[Groups(['news:read', 'news:write'])]
    private string $title = '';

    #[ORM\Column(length: 200, nullable: true)]
    #[Groups(['news:read', 'news:write'])]
    private ?string $titleKy = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['news:read', 'news:write'])]
    private ?string $body = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['news:read', 'news:write'])]
    private ?string $bodyKy = null;

    #[ORM\Column(length: 500, nullable: true)]
    #[Groups(['news:read', 'news:write'])]
    private ?string $imageUrl = null;

    #[ORM\ManyToOne(targetEntity: Game::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['news:read'])]
    private ?Game $game = null;

    #[ORM\ManyToOne(targetEntity: Competition::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['news:read'])]
    private ?Competition $competition = null;

    // Hidden auto cards are kept (not regenerated) but not shown
    #[ORM\Column]
    #[Groups(['news:read', 'news:write'])]
    private bool $hidden = false;

    // Admin touched an auto card: don't overwrite it on later result changes
    #[ORM\Column]
    private bool $editedByAdmin = false;

    #[ORM\Column(type: 'datetime_immutable')]
    #[Groups(['news:read', 'news:write'])]
    private \DateTimeImmutable $publishedAt;

    public function __construct()
    {
        $this->publishedAt = new \DateTimeImmutable();
    }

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

    public function getKind(): string
    {
        return $this->kind;
    }

    public function setKind(string $kind): static
    {
        $this->kind = $kind;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): static
    {
        $this->title = $title;
        $this->markEdited();

        return $this;
    }

    public function getTitleKy(): ?string
    {
        return $this->titleKy;
    }

    public function setTitleKy(?string $titleKy): static
    {
        $this->titleKy = $titleKy;

        return $this;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function setBody(?string $body): static
    {
        $this->body = $body;
        $this->markEdited();

        return $this;
    }

    public function getBodyKy(): ?string
    {
        return $this->bodyKy;
    }

    public function setBodyKy(?string $bodyKy): static
    {
        $this->bodyKy = $bodyKy;

        return $this;
    }

    public function getImageUrl(): ?string
    {
        return $this->imageUrl;
    }

    public function setImageUrl(?string $imageUrl): static
    {
        $this->imageUrl = $imageUrl;

        return $this;
    }

    public function getGame(): ?Game
    {
        return $this->game;
    }

    public function setGame(?Game $game): static
    {
        $this->game = $game;

        return $this;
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

    public function isHidden(): bool
    {
        return $this->hidden;
    }

    public function setHidden(bool $hidden): static
    {
        $this->hidden = $hidden;

        return $this;
    }

    public function isEditedByAdmin(): bool
    {
        return $this->editedByAdmin;
    }

    // Generator writes through this to keep editedByAdmin false
    public function fill(string $title, ?string $body): void
    {
        $this->title = $title;
        $this->body = $body;
    }

    private function markEdited(): void
    {
        if (self::KIND_MANUAL !== $this->kind && null !== $this->id) {
            $this->editedByAdmin = true;
        }
    }

    public function getPublishedAt(): \DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function setPublishedAt(\DateTimeImmutable $publishedAt): static
    {
        $this->publishedAt = $publishedAt;

        return $this;
    }
}
