<?php

namespace App\Entity;

use App\Entity\Traits\ArchivableTrait;
use App\Entity\Traits\TimestampableTrait;
use App\Enum\SuspensionKind;
use Doctrine\ORM\Mapping as ORM;

/**
 * Suspension of a player (yellow threshold, red card, manual) or of a whole team (manual only).
 * Automatic ones need no confirmation. Publicly only "disqualified" is shown, the reason is admin-only.
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(columns: ['competition_id', 'player_id'])]
class Suspension implements ArchivableInterface, CompetitionOwnedInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Competition::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Competition $competition;

    #[ORM\Column(length: 16, enumType: SuspensionKind::class)]
    private SuspensionKind $kind;

    #[ORM\ManyToOne(targetEntity: Player::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Player $player = null;

    // Team the player belongs to in this competition, or the suspended team itself
    #[ORM\ManyToOne(targetEntity: CompetitionTeam::class)]
    #[ORM\JoinColumn(nullable: false)]
    private CompetitionTeam $competitionTeam;

    // Null together with untilEndOfCompetition = true
    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $gamesCount;

    #[ORM\Column]
    private bool $untilEndOfCompetition = false;

    #[ORM\Column(type: 'smallint')]
    private int $gamesServed = 0;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $reason = null;

    // Game where the card was received
    #[ORM\ManyToOne(targetEntity: Game::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Game $sourceGame = null;

    public function __construct(Competition $competition, CompetitionTeam $team, SuspensionKind $kind, ?int $gamesCount, ?Player $player = null)
    {
        $this->competition = $competition;
        $this->competitionTeam = $team;
        $this->kind = $kind;
        $this->gamesCount = $gamesCount;
        $this->player = $player;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCompetition(): ?Competition
    {
        return $this->competition;
    }

    public function getLeague(): ?League
    {
        return $this->competition->getLeague();
    }

    public function getKind(): SuspensionKind
    {
        return $this->kind;
    }

    public function getPlayer(): ?Player
    {
        return $this->player;
    }

    public function getCompetitionTeam(): CompetitionTeam
    {
        return $this->competitionTeam;
    }

    public function getGamesCount(): ?int
    {
        return $this->gamesCount;
    }

    public function isUntilEndOfCompetition(): bool
    {
        return $this->untilEndOfCompetition;
    }

    public function setUntilEndOfCompetition(bool $value): static
    {
        $this->untilEndOfCompetition = $value;

        return $this;
    }

    public function getGamesServed(): int
    {
        return $this->gamesServed;
    }

    public function serveGame(): void
    {
        ++$this->gamesServed;
    }

    public function isActive(): bool
    {
        if ($this->isArchived()) {
            return false;
        }

        return $this->untilEndOfCompetition || $this->gamesServed < (int) $this->gamesCount;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function setReason(?string $reason): static
    {
        $this->reason = $reason;

        return $this;
    }

    public function getSourceGame(): ?Game
    {
        return $this->sourceGame;
    }

    public function setSourceGame(?Game $sourceGame): static
    {
        $this->sourceGame = $sourceGame;

        return $this;
    }
}
