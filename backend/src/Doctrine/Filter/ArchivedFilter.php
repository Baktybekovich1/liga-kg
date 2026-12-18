<?php

namespace App\Doctrine\Filter;

use App\Entity\ArchivableInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/**
 * Hides soft-deleted rows everywhere. Disable explicitly for super-admin restore screens.
 */
final class ArchivedFilter extends SQLFilter
{
    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        if (!$targetEntity->reflClass?->implementsInterface(ArchivableInterface::class)) {
            return '';
        }

        return sprintf('%s.archived_at IS NULL', $targetTableAlias);
    }
}
