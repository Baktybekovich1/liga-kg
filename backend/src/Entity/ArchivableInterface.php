<?php

namespace App\Entity;

interface ArchivableInterface
{
    public function getArchivedAt(): ?\DateTimeImmutable;

    public function isArchived(): bool;

    public function archive(): void;

    public function restore(): void;
}
