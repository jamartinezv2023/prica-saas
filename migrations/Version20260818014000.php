<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260818014000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'N.7.3C: alinear estados y visibilidad con el mapping Doctrine';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "ALTER TABLE users
             CHANGE status status
             VARCHAR(30) DEFAULT 'PENDING' NOT NULL"
        );

        $this->addSql(
            "ALTER TABLE tenants
             CHANGE status status
             VARCHAR(30) DEFAULT 'TRIAL' NOT NULL"
        );

        $this->addSql(
            "ALTER TABLE evidences
             CHANGE status status
             VARCHAR(30) DEFAULT 'REGISTERED' NOT NULL,
             CHANGE visibility visibility
             VARCHAR(30) DEFAULT 'INSTITUTIONAL' NOT NULL"
        );

        $this->addSql(
            "ALTER TABLE academic_periods
             CHANGE status status
             VARCHAR(20) DEFAULT 'PLANNED' NOT NULL"
        );

        $this->addSql(
            "ALTER TABLE academic_years
             CHANGE status status
             VARCHAR(20) DEFAULT 'PLANNED' NOT NULL"
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            "ALTER TABLE users
             CHANGE status status
             ENUM('PENDING','ACTIVE','INACTIVE','LOCKED')
             DEFAULT 'PENDING' NOT NULL"
        );

        $this->addSql(
            "ALTER TABLE tenants
             CHANGE status status
             ENUM('TRIAL','ACTIVE','SUSPENDED','CANCELLED')
             DEFAULT 'TRIAL' NOT NULL"
        );

        $this->addSql(
            "ALTER TABLE evidences
             CHANGE status status
             ENUM(
                 'DRAFT',
                 'REGISTERED',
                 'IN_REVIEW',
                 'VALIDATED',
                 'REJECTED',
                 'ARCHIVED'
             )
             DEFAULT 'REGISTERED' NOT NULL,
             CHANGE visibility visibility
             ENUM('PRIVATE','INSTITUTIONAL')
             DEFAULT 'INSTITUTIONAL' NOT NULL"
        );

        $this->addSql(
            "ALTER TABLE academic_periods
             CHANGE status status
             ENUM('PLANNED','ACTIVE','CLOSED')
             DEFAULT 'PLANNED' NOT NULL"
        );

        $this->addSql(
            "ALTER TABLE academic_years
             CHANGE status status
             ENUM('PLANNED','ACTIVE','CLOSED')
             DEFAULT 'PLANNED' NOT NULL"
        );
    }
}
