<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use App\Entity\Traits\ArchivableTrait;
use App\Entity\Traits\TimestampableTrait;
use App\State\ArchiveProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Photo of a game or a round. No limit; the match page shows a few, the rest behind "All photos".
 * Uploaded in bulk via /api/games/{id}/photos or /api/rounds/{id}/photos.
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(columns: ['game_id'])]
#[ORM\Index(columns: ['round_id'])]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Patch(security: "is_granted('NEWS_EDIT', object)"),
        new Delete(security: "is_granted('NEWS_EDIT', object)", processor: ArchiveProcessor::class),
    ],
    normalizationContext: ['groups' => ['photo:read']],
    denormalizationContext: ['groups' => ['photo:write']],
    order: ['sortOrder' => 'ASC', 'id' => 'ASC'],
    paginationItemsPerPage: 60,
)]
#[ApiFilter(SearchFilter::class, properties: ['game' => 'exact', 'round' => 'exact', 'league.slug' => 'exact'])]
class GalleryPhoto implements ArchivableInterface, LeagueOwnedInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['photo:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: League::class)]
    #[ORM\JoinColumn(nullable: false)]
    private League $league;

    #[ORM\ManyToOne(targetEntity: Game::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['photo:read'])]
    private ?Game $game;

    #[ORM\ManyToOne(targetEntity: Round::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['photo:read'])]
    private ?Round $round;

    #[ORM\Column(length: 500)]
    #[Groups(['photo:read'])]
    private string $url;

    #[ORM\Column(length: 300, nullable: true)]
    #[Groups(['photo:read', 'photo:write'])]
    private ?string $caption = null;

    #[ORM\Column(type: 'integer')]
    #[Groups(['photo:read', 'photo:write'])]
    private int $sortOrder = 0;

    public function __construct(League $league, string $url, ?Game $game = null, ?Round $round = null)
    {
        $this->league = $league;
        $this->url = $url;
        $this->game = $game;
        $this->round = $round;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLeague(): ?League
    {
        return $this->league;
    }

    public function getGame(): ?Game
    {
        return $this->game;
    }

    public function getRound(): ?Round
    {
        return $this->round;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function getCaption(): ?string
    {
        return $this->caption;
    }

    public function setCaption(?string $caption): static
    {
        $this->caption = $caption;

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
