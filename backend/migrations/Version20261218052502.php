<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * gesdinet/jwt-refresh-token-bundle 3.x: token families for reuse detection.
 */
final class Version20261218052502 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Refresh token families (gesdinet/jwt-refresh-token-bundle 3.x)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE refresh_token ADD family VARCHAR(32) DEFAULT NULL');
        $this->addSql('ALTER TABLE refresh_token ADD family_valid TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE refresh_token DROP family');
        $this->addSql('ALTER TABLE refresh_token DROP family_valid');
    }
}
