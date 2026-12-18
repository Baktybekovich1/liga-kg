<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * One-time referee access to a single game's protocol. There is no referee directory:
 * the admin generates a link and sends it to the referee personally.
 * Valid from the game day until the end of the next day. Only the token hash is stored.
 */
#[ORM\Entity]
class RefereeLink
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Game::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Game $game;

    // sha256 of the random token from the URL
    #[ORM\Column(length: 64, unique: true)]
    private string $tokenHash;

    // Optional label so the log shows who used the link ("Asan, referee")
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $label;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $validFrom;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $validUntil;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $createdBy;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    public function __construct(Game $game, string $tokenHash, \DateTimeImmutable $validFrom, \DateTimeImmutable $validUntil, User $createdBy, ?string $label = null)
    {
        $this->game = $game;
        $this->tokenHash = $tokenHash;
        $this->validFrom = $validFrom;
        $this->validUntil = $validUntil;
        $this->createdBy = $createdBy;
        $this->label = $label;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGame(): Game
    {
        return $this->game;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function isValidAt(\DateTimeImmutable $now): bool
    {
        return null === $this->revokedAt && $now >= $this->validFrom && $now <= $this->validUntil;
    }

    public function revoke(): void
    {
        $this->revokedAt ??= new \DateTimeImmutable();
    }

    public function getValidUntil(): \DateTimeImmutable
    {
        return $this->validUntil;
    }
}
