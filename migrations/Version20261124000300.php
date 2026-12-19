<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261124000300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Normalize eight GID index names without changing referential integrity';
    }

    public function isTransactional(): bool
    {
        // MariaDB DDL performs implicit commits.
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(
            !str_contains(
                strtolower(
                    $this->connection
                        ->getDatabasePlatform()::class
                ),
                'maria'
            ),
            'This migration requires MariaDB.'
        );

        $this->addSql(
            'ALTER TABLE gid_area_revisions
             RENAME INDEX assignment_id
             TO IDX_89BA269BD19302F8'
        );

        $this->addSql(
            'ALTER TABLE gid_area_revisions
             RENAME INDEX period_id
             TO IDX_89BA269BEC8B7ADE'
        );

        $this->addSql(
            'ALTER TABLE gid_area_revisions
             RENAME INDEX author_id
             TO IDX_89BA269BF675F31B'
        );

        $this->addSql(
            'ALTER TABLE gid_lesson_plans
             RENAME INDEX area_revision_id
             TO IDX_A390046436C1D6FF'
        );

        $this->addSql(
            'ALTER TABLE gid_pedagogical_entries
             RENAME INDEX enrollment_id
             TO IDX_6F1DB2FF8F7DB25B'
        );

        $this->addSql(
            'ALTER TABLE gid_pedagogical_entries
             RENAME INDEX period_id
             TO IDX_6F1DB2FFEC8B7ADE'
        );

        $this->addSql(
            'ALTER TABLE gid_pedagogical_entries
             RENAME INDEX author_id
             TO IDX_6F1DB2FFF675F31B'
        );

        $this->addSql(
            'ALTER TABLE gid_pedagogical_entries
             RENAME INDEX parent_id
             TO IDX_6F1DB2FF727ACA70'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE gid_pedagogical_entries
             RENAME INDEX IDX_6F1DB2FF727ACA70
             TO parent_id'
        );

        $this->addSql(
            'ALTER TABLE gid_pedagogical_entries
             RENAME INDEX IDX_6F1DB2FFF675F31B
             TO author_id'
        );

        $this->addSql(
            'ALTER TABLE gid_pedagogical_entries
             RENAME INDEX IDX_6F1DB2FFEC8B7ADE
             TO period_id'
        );

        $this->addSql(
            'ALTER TABLE gid_pedagogical_entries
             RENAME INDEX IDX_6F1DB2FF8F7DB25B
             TO enrollment_id'
        );

        $this->addSql(
            'ALTER TABLE gid_lesson_plans
             RENAME INDEX IDX_A390046436C1D6FF
             TO area_revision_id'
        );

        $this->addSql(
            'ALTER TABLE gid_area_revisions
             RENAME INDEX IDX_89BA269BF675F31B
             TO author_id'
        );

        $this->addSql(
            'ALTER TABLE gid_area_revisions
             RENAME INDEX IDX_89BA269BEC8B7ADE
             TO period_id'
        );

        $this->addSql(
            'ALTER TABLE gid_area_revisions
             RENAME INDEX IDX_89BA269BD19302F8
             TO assignment_id'
        );
    }
}