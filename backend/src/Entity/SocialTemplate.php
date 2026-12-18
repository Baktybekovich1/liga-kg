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
 * Instagram image template (Twig markup + CSS), uploaded by the super admin only; leagues pick from them.
 * Rendered in a Twig sandbox, then screenshotted by headless Chrome (Gotenberg).
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ApiResource(
    operations: [
        new GetCollection(security: "is_granted('ROLE_LEAGUE_ADMIN')"),
        new Get(security: "is_granted('ROLE_LEAGUE_ADMIN')"),
        new Post(security: "is_granted('ROLE_SUPER_ADMIN')"),
        new Patch(security: "is_granted('ROLE_SUPER_ADMIN')"),
        new Delete(security: "is_granted('ROLE_SUPER_ADMIN')", processor: ArchiveProcessor::class),
    ],
    normalizationContext: ['groups' => ['social:read']],
    denormalizationContext: ['groups' => ['social:write']],
    order: ['type' => 'ASC', 'name' => 'ASC'],
)]
#[ApiFilter(SearchFilter::class, properties: ['type' => 'exact'])]
class SocialTemplate implements ArchivableInterface
{
    use ArchivableTrait;
    use TimestampableTrait;

    public const TYPES = ['announcement', 'result', 'playoff_stage', 'champion'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['social:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank]
    #[Groups(['social:read', 'social:write'])]
    private string $name = '';

    #[ORM\Column(length: 20)]
    #[Assert\Choice(choices: self::TYPES)]
    #[Groups(['social:read', 'social:write'])]
    private string $type = 'result';

    // Twig markup; variables: league, teams, score1, score2, round, date, time, venue, scorers, pairs, champion, background, format
    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank]
    #[Groups(['social:read', 'social:write'])]
    private string $markup = '';

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['social:read', 'social:write'])]
    private ?string $css = null;

    public function getId(): ?int
    {
        return $this->id;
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

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getMarkup(): string
    {
        return $this->markup;
    }

    public function setMarkup(string $markup): static
    {
        $this->markup = $markup;

        return $this;
    }

    public function getCss(): ?string
    {
        return $this->css;
    }

    public function setCss(?string $css): static
    {
        $this->css = $css;

        return $this;
    }
}
