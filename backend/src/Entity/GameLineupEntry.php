<?php

namespace App\Entity;

use App\Entity\Traits\ArchivableTrait;
use Doctrine\ORM\Mapping as ORM;

/**
 * Player declared for a specific game (match sheet). No positions, no substitutions.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['game_id', 'player_id'])]
class GameLineupEntry implements ArchivableInterface
{
    use ArchivableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Game::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Game $game;

    #[ORM\ManyToOne(targetEntity: CompetitionTeam::class)]
    #[ORM\JoinColumn(nullable: false)]
    private CompetitionTeam $competitionTeam;

    #[ORM\ManyToOne(targetEntity: Player::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Player $player;

    #[ORM\Column(type: 'smallint', nullable: true)]
    private ?int $shirtNumber;

    public function __construct(Game $game, CompetitionTeam $team, Player $player, ?int $shirtNumber)
    {
        $this->game = $game;
        $this->competitionTeam = $team;
        $this->player = $player;
        $this->shirtNumber = $shirtNumber;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGame(): Game
    {
        return $this->game;
    }

    public function getCompetitionTeam(): CompetitionTeam
    {
        return $this->competitionTeam;
    }

    public function getPlayer(): Player
    {
        return $this->player;
    }

    public function getShirtNumber(): ?int
    {
        return $this->shirtNumber;
    }
}
