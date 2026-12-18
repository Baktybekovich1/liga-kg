<?php

namespace App\Audit;

use App\Entity\ArchivableInterface;
use App\Entity\AuditLog;
use App\Entity\LeagueOwnedInterface;
use App\Entity\RefreshToken;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;

/**
 * Journals every insert/update/archive of any entity: who, what, when (+ reason when given).
 * Runs in onFlush so the log rows are written in the same transaction as the change.
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class AuditListener
{
    // Never journal the journal itself or technical tables
    private const SKIP = [AuditLog::class, RefreshToken::class];

    // Never store secrets in the journal
    private const MASKED_FIELDS = ['password', 'tokenHash'];

    /** @var list<array{0: AuditLog, 1: object}> create entries whose entity id is known only after flush */
    private array $pendingIds = [];

    public function __construct(private readonly AuditContext $context)
    {
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        $pending = $this->pendingIds;
        $this->pendingIds = [];
        if ([] === $pending) {
            return;
        }
        $em = $args->getObjectManager();
        $connection = $em->getConnection();
        foreach ($pending as [$entry, $entity]) {
            $ids = $em->getUnitOfWork()->getEntityIdentifier($entity);
            if ($entry->getId() && $ids) {
                // Plain SQL: no second flush, no listener recursion
                $connection->update('audit_log', ['entity_id' => (string) reset($ids)], ['id' => $entry->getId()]);
            }
        }
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $meta = $em->getClassMetadata(AuditLog::class);

        // Inserts get their id only after flush; log them with the payload and a pending id
        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            $this->log($em, $uow, $meta, $entity, 'create', $this->insertChanges($uow, $entity));
        }
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            $changes = $this->normalizeChangeSet($uow->getEntityChangeSet($entity));
            if ([] === $changes) {
                continue;
            }
            $action = 'update';
            if ($entity instanceof ArchivableInterface && isset($changes['archivedAt'])) {
                $action = null === $changes['archivedAt'][1] ? 'restore' : 'archive';
            }
            $this->log($em, $uow, $meta, $entity, $action, $changes);
        }
        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            $this->log($em, $uow, $meta, $entity, 'delete', []);
        }
    }

    /** @param array<string, array{0: mixed, 1: mixed}> $changes */
    private function log(\Doctrine\ORM\EntityManagerInterface $em, UnitOfWork $uow, \Doctrine\ORM\Mapping\ClassMetadata $meta, object $entity, string $action, array $changes): void
    {
        if ($this->skipped($entity)) {
            return;
        }
        [$type, $actorId, $label] = $this->context->getActor();
        // Inserts have no id yet: it is filled in postFlush
        $ids = 'create' === $action ? [] : $uow->getEntityIdentifier($entity);
        $league = $entity instanceof LeagueOwnedInterface ? $entity->getLeague() : null;

        $entry = new AuditLog(
            league: $league?->getId() ? $league : null,
            actorType: $type,
            actorId: $actorId,
            actorLabel: $label,
            entityClass: (new \ReflectionClass($entity))->getShortName(),
            entityId: (string) (reset($ids) ?: 'new'),
            action: $action,
            changes: $changes,
            reason: $this->context->getReason(),
        );
        $em->persist($entry);
        $uow->computeChangeSet($meta, $entry);
        if ('create' === $action) {
            $this->pendingIds[] = [$entry, $entity];
        }
    }

    private function skipped(object $entity): bool
    {
        foreach (self::SKIP as $class) {
            if ($entity instanceof $class) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, array{0: mixed, 1: mixed}> */
    private function insertChanges(UnitOfWork $uow, object $entity): array
    {
        return $this->normalizeChangeSet($uow->getEntityChangeSet($entity));
    }

    /**
     * @param array<string, array{0: mixed, 1: mixed}> $changeSet
     *
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    private function normalizeChangeSet(array $changeSet): array
    {
        $result = [];
        foreach ($changeSet as $field => [$old, $new]) {
            if (in_array($field, ['createdAt', 'updatedAt'], true)) {
                continue;
            }
            if (in_array($field, self::MASKED_FIELDS, true)) {
                $result[$field] = ['***', '***'];
                continue;
            }
            $result[$field] = [$this->scalar($old), $this->scalar($new)];
        }

        return $result;
    }

    private function scalar(mixed $value): mixed
    {
        return match (true) {
            null === $value, is_scalar($value) => $value,
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => $value->format(\DATE_ATOM),
            is_array($value) => $value,
            is_object($value) && method_exists($value, 'getId') => ['id' => $value->getId(), 'class' => (new \ReflectionClass($value))->getShortName()],
            $value instanceof \Stringable => (string) $value,
            default => get_debug_type($value),
        };
    }
}
