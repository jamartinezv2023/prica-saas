<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260917045608 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE evidence_academic_contexts (created_at DATETIME NOT NULL, updated_at DATETIME DEFAULT NULL, evidence_id BINARY(16) NOT NULL, tenant_id BINARY(16) NOT NULL, academic_group_id BINARY(16) DEFAULT NULL, subject_id BINARY(16) DEFAULT NULL, INDEX IDX_C93E996A9033212A (tenant_id), INDEX IDX_C93E996AC1645150 (academic_group_id), INDEX IDX_C93E996A23EDC87 (subject_id), INDEX idx_eac_tenant_group (tenant_id, academic_group_id), INDEX idx_eac_tenant_subject (tenant_id, subject_id), PRIMARY KEY (evidence_id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE evidence_academic_contexts ADD CONSTRAINT FK_C93E996AB528FC11 FOREIGN KEY (evidence_id) REFERENCES evidences (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE evidence_academic_contexts ADD CONSTRAINT FK_C93E996A9033212A FOREIGN KEY (tenant_id) REFERENCES tenants (id)');
        $this->addSql('ALTER TABLE evidence_academic_contexts ADD CONSTRAINT FK_C93E996AC1645150 FOREIGN KEY (academic_group_id) REFERENCES academic_groups (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE evidence_academic_contexts ADD CONSTRAINT FK_C93E996A23EDC87 FOREIGN KEY (subject_id) REFERENCES subjects (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE evidence_academic_contexts DROP FOREIGN KEY FK_C93E996AB528FC11');
        $this->addSql('ALTER TABLE evidence_academic_contexts DROP FOREIGN KEY FK_C93E996A9033212A');
        $this->addSql('ALTER TABLE evidence_academic_contexts DROP FOREIGN KEY FK_C93E996AC1645150');
        $this->addSql('ALTER TABLE evidence_academic_contexts DROP FOREIGN KEY FK_C93E996A23EDC87');
        $this->addSql('DROP TABLE evidence_academic_contexts');
    }
}
