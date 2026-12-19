<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260912233634 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE curriculum_area_applicabilities (
              id BINARY(16) NOT NULL,
              curriculum_scope VARCHAR(30) NOT NULL,
              classification VARCHAR(40) NOT NULL,
              legal_source VARCHAR(255) NOT NULL,
              active TINYINT(1) NOT NULL DEFAULT 1,
              tenant_id BINARY(16) NOT NULL,
              subject_area_id BINARY(16) NOT NULL,
              INDEX idx_curriculum_applicability_tenant (tenant_id),
              INDEX idx_curriculum_applicability_area (subject_area_id),
              UNIQUE INDEX uq_curriculum_area_applicability (
                tenant_id, subject_area_id, curriculum_scope,
                classification
              ),
              PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              curriculum_area_applicabilities
            ADD
              CONSTRAINT FK_10215AB99033212A FOREIGN KEY (tenant_id) REFERENCES tenants (id)
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              curriculum_area_applicabilities
            ADD
              CONSTRAINT FK_10215AB9188DEC3E FOREIGN KEY (subject_area_id) REFERENCES subject_areas (id)
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE curriculum_area_applicabilities DROP FOREIGN KEY FK_10215AB99033212A');
        $this->addSql('ALTER TABLE curriculum_area_applicabilities DROP FOREIGN KEY FK_10215AB9188DEC3E');
        $this->addSql('DROP TABLE curriculum_area_applicabilities');
    }
}
