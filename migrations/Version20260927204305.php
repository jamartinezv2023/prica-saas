<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260927204305 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add territorial classification to campuses.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE campuses ADD territorial_zone VARCHAR(16) DEFAULT 'UNSPECIFIED' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("ALTER TABLE campuses DROP territorial_zone");
    }
}
