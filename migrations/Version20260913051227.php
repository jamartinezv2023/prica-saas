<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260913051227 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE academic_grades (id BINARY(16) NOT NULL, code VARCHAR(30) NOT NULL, name VARCHAR(80) NOT NULL, education_stage VARCHAR(30) NOT NULL, sort_order SMALLINT UNSIGNED NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, tenant_id BINARY(16) NOT NULL, INDEX IDX_D1191F429033212A (tenant_id), INDEX idx_academic_grade_tenant_stage_active (tenant_id, education_stage, active), UNIQUE INDEX uq_academic_grade_tenant_code (tenant_id, code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE academic_groups (id BINARY(16) NOT NULL, code VARCHAR(30) NOT NULL, name VARCHAR(80) NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, tenant_id BINARY(16) NOT NULL, academic_year_id BINARY(16) NOT NULL, academic_grade_id BINARY(16) NOT NULL, school_shift_id BINARY(16) NOT NULL, INDEX IDX_1B9747229033212A (tenant_id), INDEX IDX_1B974722C54F3401 (academic_year_id), INDEX IDX_1B974722C12929BF (academic_grade_id), INDEX IDX_1B9747224536884A (school_shift_id), INDEX idx_academic_group_tenant_year_grade (tenant_id, academic_year_id, academic_grade_id), INDEX idx_academic_group_tenant_shift_active (tenant_id, school_shift_id, active), UNIQUE INDEX uq_academic_group_tenant_year_shift_code (tenant_id, academic_year_id, school_shift_id, code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE school_shifts (id BINARY(16) NOT NULL, code VARCHAR(30) NOT NULL, name VARCHAR(80) NOT NULL, starts_at TIME DEFAULT NULL, ends_at TIME DEFAULT NULL, active TINYINT(1) NOT NULL DEFAULT 1, tenant_id BINARY(16) NOT NULL, campus_id BINARY(16) NOT NULL, INDEX IDX_E0A172E39033212A (tenant_id), INDEX IDX_E0A172E3AF5D55E1 (campus_id), INDEX idx_school_shift_tenant_campus_active (tenant_id, campus_id, active), UNIQUE INDEX uq_school_shift_tenant_campus_code (tenant_id, campus_id, code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE subjects (id BINARY(16) NOT NULL, code VARCHAR(30) NOT NULL, name VARCHAR(120) NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1, tenant_id BINARY(16) NOT NULL, subject_area_id BINARY(16) NOT NULL, INDEX IDX_AB2599179033212A (tenant_id), INDEX IDX_AB259917188DEC3E (subject_area_id), INDEX idx_subject_tenant_area_active (tenant_id, subject_area_id, active), UNIQUE INDEX uq_subject_tenant_code (tenant_id, code), UNIQUE INDEX uq_subject_tenant_area_name (tenant_id, subject_area_id, name), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE teaching_assignments (id BINARY(16) NOT NULL, starts_on DATE DEFAULT NULL, ends_on DATE DEFAULT NULL, active TINYINT(1) NOT NULL DEFAULT 1, tenant_id BINARY(16) NOT NULL, teacher_user_id BINARY(16) NOT NULL, subject_id BINARY(16) NOT NULL, academic_group_id BINARY(16) NOT NULL, INDEX IDX_AC202CF69033212A (tenant_id), INDEX IDX_AC202CF66AAC5ED4 (teacher_user_id), INDEX IDX_AC202CF623EDC87 (subject_id), INDEX IDX_AC202CF6C1645150 (academic_group_id), INDEX idx_teaching_assignment_teacher_active (tenant_id, teacher_user_id, active), INDEX idx_teaching_assignment_group_active (tenant_id, academic_group_id, active), UNIQUE INDEX uq_teaching_assignment_identity (tenant_id, teacher_user_id, subject_id, academic_group_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE academic_grades ADD CONSTRAINT FK_D1191F429033212A FOREIGN KEY (tenant_id) REFERENCES tenants (id)');
        $this->addSql('ALTER TABLE academic_groups ADD CONSTRAINT FK_1B9747229033212A FOREIGN KEY (tenant_id) REFERENCES tenants (id)');
        $this->addSql('ALTER TABLE academic_groups ADD CONSTRAINT FK_1B974722C54F3401 FOREIGN KEY (academic_year_id) REFERENCES academic_years (id)');
        $this->addSql('ALTER TABLE academic_groups ADD CONSTRAINT FK_1B974722C12929BF FOREIGN KEY (academic_grade_id) REFERENCES academic_grades (id)');
        $this->addSql('ALTER TABLE academic_groups ADD CONSTRAINT FK_1B9747224536884A FOREIGN KEY (school_shift_id) REFERENCES school_shifts (id)');
        $this->addSql('ALTER TABLE school_shifts ADD CONSTRAINT FK_E0A172E39033212A FOREIGN KEY (tenant_id) REFERENCES tenants (id)');
        $this->addSql('ALTER TABLE school_shifts ADD CONSTRAINT FK_E0A172E3AF5D55E1 FOREIGN KEY (campus_id) REFERENCES campuses (id)');
        $this->addSql('ALTER TABLE subjects ADD CONSTRAINT FK_AB2599179033212A FOREIGN KEY (tenant_id) REFERENCES tenants (id)');
        $this->addSql('ALTER TABLE subjects ADD CONSTRAINT FK_AB259917188DEC3E FOREIGN KEY (subject_area_id) REFERENCES subject_areas (id)');
        $this->addSql('ALTER TABLE teaching_assignments ADD CONSTRAINT FK_AC202CF69033212A FOREIGN KEY (tenant_id) REFERENCES tenants (id)');
        $this->addSql('ALTER TABLE teaching_assignments ADD CONSTRAINT FK_AC202CF66AAC5ED4 FOREIGN KEY (teacher_user_id) REFERENCES users (id)');
        $this->addSql('ALTER TABLE teaching_assignments ADD CONSTRAINT FK_AC202CF623EDC87 FOREIGN KEY (subject_id) REFERENCES subjects (id)');
        $this->addSql('ALTER TABLE teaching_assignments ADD CONSTRAINT FK_AC202CF6C1645150 FOREIGN KEY (academic_group_id) REFERENCES academic_groups (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE academic_grades DROP FOREIGN KEY FK_D1191F429033212A');
        $this->addSql('ALTER TABLE academic_groups DROP FOREIGN KEY FK_1B9747229033212A');
        $this->addSql('ALTER TABLE academic_groups DROP FOREIGN KEY FK_1B974722C54F3401');
        $this->addSql('ALTER TABLE academic_groups DROP FOREIGN KEY FK_1B974722C12929BF');
        $this->addSql('ALTER TABLE academic_groups DROP FOREIGN KEY FK_1B9747224536884A');
        $this->addSql('ALTER TABLE school_shifts DROP FOREIGN KEY FK_E0A172E39033212A');
        $this->addSql('ALTER TABLE school_shifts DROP FOREIGN KEY FK_E0A172E3AF5D55E1');
        $this->addSql('ALTER TABLE subjects DROP FOREIGN KEY FK_AB2599179033212A');
        $this->addSql('ALTER TABLE subjects DROP FOREIGN KEY FK_AB259917188DEC3E');
        $this->addSql('ALTER TABLE teaching_assignments DROP FOREIGN KEY FK_AC202CF69033212A');
        $this->addSql('ALTER TABLE teaching_assignments DROP FOREIGN KEY FK_AC202CF66AAC5ED4');
        $this->addSql('ALTER TABLE teaching_assignments DROP FOREIGN KEY FK_AC202CF623EDC87');
        $this->addSql('ALTER TABLE teaching_assignments DROP FOREIGN KEY FK_AC202CF6C1645150');
        $this->addSql('DROP TABLE academic_grades');
        $this->addSql('DROP TABLE academic_groups');
        $this->addSql('DROP TABLE school_shifts');
        $this->addSql('DROP TABLE subjects');
        $this->addSql('DROP TABLE teaching_assignments');
    }
}
