<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261004190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add Institution Master registry fields.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE institutions ' .
            'ADD territorial_entity VARCHAR(180) DEFAULT NULL, ' .
            'ADD registry_status VARCHAR(32) DEFAULT \'UNVERIFIED\' NOT NULL, ' .
            'ADD source_metadata JSON DEFAULT NULL'
        );
        $this->addSql("UPDATE institutions SET source_metadata = '[]' WHERE source_metadata IS NULL");
        $this->addSql('ALTER TABLE institutions MODIFY source_metadata JSON NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE institutions ' .
            'DROP territorial_entity, ' .
            'DROP registry_status, ' .
            'DROP source_metadata'
        );
    }
}