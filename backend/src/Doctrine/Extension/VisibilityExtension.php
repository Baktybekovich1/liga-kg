<?php

namespace App\Doctrine\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Award;
use App\Entity\AuditLog;
use App\Entity\Competition;
use App\Entity\CompetitionTeam;
use App\Entity\CompetitionTemplate;
use App\Entity\Division;
use App\Entity\Game;
use App\Entity\GameEvent;
use App\Entity\GroupTeam;
use App\Entity\GalleryPhoto;
use App\Entity\League;
use App\Entity\NewsPost;
use App\Entity\RosterEntry;
use App\Entity\Round;
use App\Entity\Stage;
use App\Entity\StageGroup;
use App\Entity\User;
use App\Entity\Venue;
use App\Enum\CompetitionStatus;
use App\Enum\LeagueStatus;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Hides drafts from the public: unpublished leagues, draft competitions, unpublished rounds/games.
 * League admins additionally see drafts of their own leagues; the super admin sees everything.
 */
final readonly class VisibilityExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    /**
     * Association path from the root entity to its competition (null = entity has no competition).
     * "published" marks entities with their own publish flag.
     */
    private const PATHS = [
        League::class => ['competition' => null, 'league' => '', 'published' => false],
        Division::class => ['competition' => null, 'league' => 'league', 'published' => false],
        Venue::class => ['competition' => null, 'league' => 'league', 'published' => false],
        Competition::class => ['competition' => '', 'published' => false],
        Stage::class => ['competition' => 'competition', 'published' => false],
        StageGroup::class => ['competition' => 'stage.competition', 'published' => false],
        GroupTeam::class => ['competition' => 'group.stage.competition', 'published' => false],
        CompetitionTeam::class => ['competition' => 'competition', 'published' => false],
        RosterEntry::class => ['competition' => 'competition', 'published' => false],
        Award::class => ['competition' => 'competition', 'published' => false],
        Round::class => ['competition' => 'stage.competition', 'published' => true],
        Game::class => ['competition' => 'stage.competition', 'published' => true],
        GameEvent::class => ['competition' => 'game.stage.competition', 'published' => false, 'via' => 'game'],
        GalleryPhoto::class => ['competition' => null, 'league' => 'league', 'published' => false],
        NewsPost::class => ['competition' => null, 'league' => 'league', 'published' => false, 'notHidden' => true],
    ];

    public function __construct(private Security $security)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->apply($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->apply($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    private function apply(QueryBuilder $qb, QueryNameGeneratorInterface $names, string $resourceClass): void
    {
        $user = $this->security->getUser();
        if ($user instanceof User && $user->isSuperAdmin()) {
            return;
        }
        $root = $qb->getRootAliases()[0];
        $myLeagues = $user instanceof User ? $user->getLeagues()->map(static fn (League $l) => $l->getId())->toArray() : [];

        if (AuditLog::class === $resourceClass) {
            $p = $names->generateParameterName('leagues');
            $qb->andWhere(sprintf('%s.league IN (:%s)', $root, $p))->setParameter($p, $myLeagues ?: [0]);

            return;
        }
        if (CompetitionTemplate::class === $resourceClass) {
            $p = $names->generateParameterName('leagues');
            $qb->andWhere(sprintf('%s.league IS NULL OR %s.league IN (:%s)', $root, $root, $p))->setParameter($p, $myLeagues ?: [0]);

            return;
        }

        $config = self::PATHS[$resourceClass] ?? null;
        if (null === $config) {
            return;
        }

        $publicConditions = [];
        if (null === $config['competition']) {
            $leagueAlias = $this->joinPath($qb, $names, $root, $config['league']);
        } else {
            $competitionAlias = $this->joinPath($qb, $names, $root, $config['competition']);
            $leagueAlias = $this->joinPath($qb, $names, $competitionAlias, 'league');
            $p = $names->generateParameterName('draft');
            $publicConditions[] = sprintf('%s.status <> :%s', $competitionAlias, $p);
            $qb->setParameter($p, CompetitionStatus::Draft);
        }
        $p = $names->generateParameterName('published');
        $publicConditions[] = sprintf('%s.status = :%s', $leagueAlias, $p);
        $qb->setParameter($p, LeagueStatus::Published);

        if ($config['notHidden'] ?? false) {
            $publicConditions[] = sprintf('%s.hidden = false', $root);
        }
        if ($config['published']) {
            $publicConditions[] = sprintf('%s.published = true', $root);
        }
        if (isset($config['via'])) {
            $gameAlias = $this->joinPath($qb, $names, $root, $config['via']);
            $publicConditions[] = sprintf('%s.published = true', $gameAlias);
        }

        $condition = '('.implode(' AND ', $publicConditions).')';
        if ([] !== $myLeagues) {
            $p = $names->generateParameterName('my');
            $condition = sprintf('(%s OR %s.id IN (:%s))', $condition, $leagueAlias, $p);
            $qb->setParameter($p, $myLeagues);
        }
        $qb->andWhere($condition);
    }

    /**
     * Joins a dotted association path and returns the alias of its last element ('' = root itself).
     */
    private function joinPath(QueryBuilder $qb, QueryNameGeneratorInterface $names, string $alias, string $path): string
    {
        if ('' === $path) {
            return $alias;
        }
        foreach (explode('.', $path) as $association) {
            $next = $names->generateJoinAlias($association);
            $qb->innerJoin(sprintf('%s.%s', $alias, $association), $next);
            $alias = $next;
        }

        return $alias;
    }
}
