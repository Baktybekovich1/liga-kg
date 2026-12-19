<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Idempotency flag for GameLifecycle.
 */
final class Version20261218052835 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Game.processedAt: suspensions/no-shows applied once per result';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game ADD processed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE game DROP processed_at');
    }
}
