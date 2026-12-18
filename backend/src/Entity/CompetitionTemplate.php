<?php

namespace App\Entity;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Entity\Embeddable\Regulation;
use App\Entity\Traits\ArchivableTrait;
use App\Entity\Traits\TimestampableTrait;
use App\Enum\StageType;
use App\State\ArchiveProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ready-made competition format: regulation + stage definitions.
 * league = null → built-in template available to every league ("Круг", "Группы + плей-офф").
 * A league can save its own format as a template.
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ApiResource(
    operations: [
        new GetCollection(),
        new Get(),
        new Post(securityPostDenormalize: "is_granted('TEMPLATE_EDIT', object)"),
        new Patch(security: "is_granted('TEMPLATE_EDIT', object)"),
        new Delete(security: "is_granted('TEMPLATE_EDIT', object)", processor: ArchiveProcessor::class),
    ],
    normalizationContext: ['groups' => ['template:read', 'regulation']],
    denormalizationContext: ['groups' => ['template:write', 'regulation']],
    order: ['name' => 'ASC'],
)]
#[ApiFilter(SearchFilter::class, properties: ['league' => 'exact'])]
class CompetitionTemplate implements ArchivableInterface, LeagueOwnedInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['template:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: League::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['template:read', 'template:write'])]
    private ?League $league = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Groups(['template:read', 'template:write'])]
    private string $name = '';

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['template:read', 'template:write'])]
    private ?string $description = null;

    #[ORM\Embedded(class: Regulation::class, columnPrefix: 'reg_')]
    #[Assert\Valid]
    #[Groups(['template:read', 'template:write'])]
    #[ApiProperty(readableLink: true, writableLink: true)]
    private Regulation $regulation;

    /**
     * Stage definitions, same keys as Stage fields:
     * [{name, type, roundRobinCycles, groupsCount, qualifiersPerGroup, playoffSeeding, playoffLegs, drawResolution, thirdPlaceGame, resetYellowCards}].
     *
     * @var list<array<string, mixed>>
     */
    #[ORM\Column(type: 'json')]
    #[Assert\Count(min: 1)]
    #[Assert\All([new Assert\Collection(
        fields: [
            'name' => new Assert\NotBlank(),
            'type' => new Assert\Choice(callback: [self::class, 'stageTypes']),
        ],
        allowExtraFields: true,
    )])]
    #[Groups(['template:read', 'template:write'])]
    private array $stages = [];

    public function __construct()
    {
        $this->regulation = new Regulation();
    }

    /** @return list<string> */
    public static function stageTypes(): array
    {
        return array_map(static fn (StageType $t) => $t->value, StageType::cases());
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

    #[Groups(['template:read'])]
    public function isBuiltIn(): bool
    {
        return null === $this->league;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getRegulation(): Regulation
    {
        return $this->regulation;
    }

    public function setRegulation(Regulation $regulation): static
    {
        $this->regulation = $regulation;

        return $this;
    }

    /** @return list<array<string, mixed>> */
    public function getStages(): array
    {
        return $this->stages;
    }

    /** @param list<array<string, mixed>> $stages */
    public function setStages(array $stages): static
    {
        $this->stages = array_values($stages);

        return $this;
    }
}
