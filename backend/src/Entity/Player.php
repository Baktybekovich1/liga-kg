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
 * Global player profile shared by all leagues. Only the first name is required.
 * Position is not stored on purpose. Statistics live on match events.
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(columns: ['last_name', 'first_name'])]
#[ApiResource(
    operations: [
        // Raw cards are for admins; the public uses /api/players/{id}/profile (respects privacy flags)
        new GetCollection(security: "is_granted('ROLE_LEAGUE_ADMIN')"),
        new Get(security: "is_granted('ROLE_LEAGUE_ADMIN')"),
        new Post(security: "is_granted('ROLE_LEAGUE_ADMIN')"),
        new Patch(security: "is_granted('PLAYER_EDIT', object)"),
        new Delete(security: "is_granted('PLAYER_EDIT', object)", processor: ArchiveProcessor::class),
    ],
    normalizationContext: ['groups' => ['player:read', 'player:admin']],
    denormalizationContext: ['groups' => ['player:write']],
    order: ['lastName' => 'ASC', 'firstName' => 'ASC'],
)]
#[ApiFilter(SearchFilter::class, properties: ['lastName' => 'ipartial', 'firstName' => 'ipartial'])]
class Player implements ArchivableInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['player:read', 'player:ref'])]
    private ?int $id = null;

    // Nullable only after a legal erasure request (anonymizedAt is set then)
    #[ORM\Column(length: 80, nullable: true)]
    #[Assert\NotBlank(groups: ['Default'])]
    #[Groups(['player:admin', 'player:write'])]
    private ?string $firstName = null;

    #[ORM\Column(length: 80, nullable: true)]
    #[Groups(['player:admin', 'player:write'])]
    private ?string $lastName = null;

    #[ORM\Column(length: 80, nullable: true)]
    #[Groups(['player:admin', 'player:write'])]
    private ?string $middleName = null;

    #[ORM\Column(length: 500, nullable: true)]
    #[Groups(['player:admin', 'player:write'])]
    private ?string $photoUrl = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    #[Groups(['player:admin', 'player:write'])]
    private ?\DateTimeImmutable $birthDate = null;

    #[ORM\Column(type: 'smallint', nullable: true)]
    #[Assert\Range(min: 1950, max: 2100)]
    #[Groups(['player:read', 'player:write'])]
    private ?int $schoolGraduationYear = null;

    // Privacy flags set by admin on player's request
    #[ORM\Column]
    #[Groups(['player:read', 'player:write'])]
    private bool $photoHidden = false;

    #[ORM\Column]
    #[Groups(['player:read', 'player:write'])]
    private bool $lastNameHidden = false;

    // "Delete my data" request: profile hidden, stats stay; reversible
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $profileHiddenAt = null;

    // Legal erasure by super admin: names wiped irreversibly, stats kept anonymously
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $anonymizedAt = null;

    // Set when this duplicate was merged into another card
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true)]
    private ?Player $mergedInto = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $firstName): static
    {
        $this->firstName = null !== $firstName ? trim($firstName) : null;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $lastName): static
    {
        $this->lastName = null !== $lastName && '' !== trim($lastName) ? trim($lastName) : null;

        return $this;
    }

    public function getMiddleName(): ?string
    {
        return $this->middleName;
    }

    public function setMiddleName(?string $middleName): static
    {
        $this->middleName = $middleName;

        return $this;
    }

    // Public name respecting privacy flags
    #[Groups(['player:read', 'player:ref'])]
    public function getDisplayName(): string
    {
        if (null !== $this->anonymizedAt) {
            return '—';
        }
        $parts = [$this->firstName];
        if (!$this->lastNameHidden && $this->lastName) {
            array_unshift($parts, $this->lastName);
        }

        return trim(implode(' ', array_filter($parts)));
    }

    public function getPhotoUrl(): ?string
    {
        return $this->photoUrl;
    }

    public function setPhotoUrl(?string $photoUrl): static
    {
        $this->photoUrl = $photoUrl;

        return $this;
    }

    #[Groups(['player:read', 'player:ref'])]
    public function getPublicPhotoUrl(): ?string
    {
        return $this->photoHidden || $this->isProfileHidden() ? null : $this->photoUrl;
    }

    public function getBirthDate(): ?\DateTimeImmutable
    {
        return $this->birthDate;
    }

    public function setBirthDate(?\DateTimeImmutable $birthDate): static
    {
        $this->birthDate = $birthDate;

        return $this;
    }

    // Shown publicly only when the birth date is known
    #[Groups(['player:read'])]
    public function getAge(): ?int
    {
        return $this->birthDate?->diff(new \DateTimeImmutable('today'))->y;
    }

    #[Groups(['player:read'])]
    public function getPublicBirthDate(): ?string
    {
        return $this->isProfileHidden() ? null : $this->birthDate?->format('Y-m-d');
    }

    public function getSchoolGraduationYear(): ?int
    {
        return $this->schoolGraduationYear;
    }

    public function setSchoolGraduationYear(?int $year): static
    {
        $this->schoolGraduationYear = $year;

        return $this;
    }

    public function isPhotoHidden(): bool
    {
        return $this->photoHidden;
    }

    public function setPhotoHidden(bool $photoHidden): static
    {
        $this->photoHidden = $photoHidden;

        return $this;
    }

    public function isLastNameHidden(): bool
    {
        return $this->lastNameHidden;
    }

    public function setLastNameHidden(bool $lastNameHidden): static
    {
        $this->lastNameHidden = $lastNameHidden;

        return $this;
    }

    public function isProfileHidden(): bool
    {
        return null !== $this->profileHiddenAt || null !== $this->anonymizedAt;
    }

    public function hideProfile(): void
    {
        $this->profileHiddenAt ??= new \DateTimeImmutable();
    }

    public function restoreProfile(): void
    {
        $this->profileHiddenAt = null;
    }

    // Irreversible: wipes personal data, keeps the row (and so all statistics)
    public function anonymize(): void
    {
        $this->firstName = null;
        $this->lastName = null;
        $this->middleName = null;
        $this->photoUrl = null;
        $this->birthDate = null;
        $this->anonymizedAt = new \DateTimeImmutable();
    }

    public function getAnonymizedAt(): ?\DateTimeImmutable
    {
        return $this->anonymizedAt;
    }

    public function getMergedInto(): ?Player
    {
        return $this->mergedInto;
    }

    public function markMergedInto(Player $target): void
    {
        $this->mergedInto = $target;
        $this->archive();
    }
}
