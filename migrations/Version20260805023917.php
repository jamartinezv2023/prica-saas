<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260805023917 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            ALTER TABLE
              academic_periods
            CHANGE
              number number SMALLINT UNSIGNED NOT NULL,
            CHANGE
              status status ENUM('PLANNED', 'ACTIVE', 'CLOSED') NOT NULL DEFAULT 'PLANNED'
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              academic_years
            CHANGE
              status status ENUM('PLANNED', 'ACTIVE', 'CLOSED') NOT NULL DEFAULT 'PLANNED'
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              evidences
            CHANGE
              status status ENUM(
                'DRAFT', 'REGISTERED', 'IN_REVIEW',
                'VALIDATED', 'REJECTED', 'ARCHIVED'
              ) NOT NULL DEFAULT 'REGISTERED',
            CHANGE
              visibility visibility ENUM('PRIVATE', 'INSTITUTIONAL') NOT NULL DEFAULT 'INSTITUTIONAL'
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              tenants
            CHANGE
              status status ENUM(
                'TRIAL', 'ACTIVE', 'SUSPENDED', 'CANCELLED'
              ) NOT NULL DEFAULT 'TRIAL'
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              users
            CHANGE
              status status ENUM(
                'PENDING', 'ACTIVE', 'INACTIVE', 'LOCKED'
              ) NOT NULL DEFAULT 'PENDING'
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            ALTER TABLE
              academic_periods
            CHANGE
              number number TINYINT NOT NULL,
            CHANGE
              status status ENUM('PLANNED', 'ACTIVE', 'CLOSED') DEFAULT 'PLANNED' NOT NULL
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              academic_years
            CHANGE
              status status ENUM('PLANNED', 'ACTIVE', 'CLOSED') DEFAULT 'PLANNED' NOT NULL
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              evidences
            CHANGE
              status status ENUM(
                'DRAFT', 'REGISTERED', 'IN_REVIEW',
                'VALIDATED', 'REJECTED', 'ARCHIVED'
              ) DEFAULT 'REGISTERED' NOT NULL,
            CHANGE
              visibility visibility ENUM('PRIVATE', 'INSTITUTIONAL') DEFAULT 'INSTITUTIONAL' NOT NULL
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              tenants
            CHANGE
              status status ENUM(
                'TRIAL', 'ACTIVE', 'SUSPENDED', 'CANCELLED'
              ) DEFAULT 'TRIAL' NOT NULL
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              users
            CHANGE
              status status ENUM(
                'PENDING', 'ACTIVE', 'INACTIVE', 'LOCKED'
              ) DEFAULT 'PENDING' NOT NULL
        SQL);
    }
}
