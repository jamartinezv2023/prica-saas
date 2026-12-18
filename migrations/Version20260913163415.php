<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260913163415 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE enrollments (id BINARY(16) NOT NULL, enrolled_on DATE NOT NULL, status VARCHAR(20) NOT NULL, tenant_id BINARY(16) NOT NULL, student_id BINARY(16) NOT NULL, academic_group_id BINARY(16) NOT NULL, INDEX IDX_CCD8C1329033212A (tenant_id), INDEX IDX_CCD8C132CB944F1A (student_id), INDEX IDX_CCD8C132C1645150 (academic_group_id), INDEX idx_enrollment_group_status (tenant_id, academic_group_id, status), INDEX idx_enrollment_student_status (tenant_id, student_id, status), UNIQUE INDEX uq_enrollment_tenant_group_student (tenant_id, academic_group_id, student_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE students (id BINARY(16) NOT NULL, institutional_code VARCHAR(60) NOT NULL, document_type VARCHAR(30) DEFAULT NULL, document_number VARCHAR(60) DEFAULT NULL, first_names VARCHAR(120) NOT NULL, last_names VARCHAR(120) NOT NULL, email VARCHAR(180) DEFAULT NULL, active TINYINT(1) NOT NULL DEFAULT 1, tenant_id BINARY(16) NOT NULL, INDEX IDX_A4698DB29033212A (tenant_id), INDEX idx_student_tenant_active_name (tenant_id, active, last_names, first_names), UNIQUE INDEX uq_student_tenant_institutional_code (tenant_id, institutional_code), UNIQUE INDEX uq_student_tenant_document (tenant_id, document_number), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE enrollments ADD CONSTRAINT FK_CCD8C1329033212A FOREIGN KEY (tenant_id) REFERENCES tenants (id)');
        $this->addSql('ALTER TABLE enrollments ADD CONSTRAINT FK_CCD8C132CB944F1A FOREIGN KEY (student_id) REFERENCES students (id)');
        $this->addSql('ALTER TABLE enrollments ADD CONSTRAINT FK_CCD8C132C1645150 FOREIGN KEY (academic_group_id) REFERENCES academic_groups (id)');
        $this->addSql('ALTER TABLE students ADD CONSTRAINT FK_A4698DB29033212A FOREIGN KEY (tenant_id) REFERENCES tenants (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE enrollments DROP FOREIGN KEY FK_CCD8C1329033212A');
        $this->addSql('ALTER TABLE enrollments DROP FOREIGN KEY FK_CCD8C132CB944F1A');
        $this->addSql('ALTER TABLE enrollments DROP FOREIGN KEY FK_CCD8C132C1645150');
        $this->addSql('ALTER TABLE students DROP FOREIGN KEY FK_A4698DB29033212A');
        $this->addSql('DROP TABLE enrollments');
        $this->addSql('DROP TABLE students');
    }
}
