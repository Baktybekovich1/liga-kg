<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\ArchivableInterface;
use Doctrine\ORM\EntityManagerInterface;

/**
 * DELETE never removes rows: the record is archived (soft delete) and disappears from the UI.
 *
 * @implements ProcessorInterface<ArchivableInterface, null>
 */
final readonly class ArchiveProcessor implements ProcessorInterface
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if (!$data instanceof ArchivableInterface) {
            throw new \LogicException('ArchiveProcessor supports archivable entities only.');
        }
        $data->archive();
        $this->em->flush();

        return null;
    }
}
