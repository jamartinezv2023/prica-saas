<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** D5-N: borrador revisable. No ejecutar sobre la base institucional. */
final class Version20261019000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'GID: cuatro tablas, indices y nueve claves foraneas segun SQL ORM D5-M-R4';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE gid_lesson_plans (id BINARY(16) NOT NULL, title VARCHAR(180) NOT NULL, objectives LONGTEXT NOT NULL, activities LONGTEXT NOT NULL, assessment LONGTEXT DEFAULT NULL, status VARCHAR(20) NOT NULL, pre_archive_status VARCHAR(20) DEFAULT NULL, version INT NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, tenant_id BINARY(16) NOT NULL, teaching_assignment_id BINARY(16) NOT NULL, created_by_user_id BINARY(16) NOT NULL, INDEX IDX_A39004649033212A (tenant_id), INDEX IDX_A3900464FE505E2C (teaching_assignment_id), INDEX IDX_A39004647D182D95 (created_by_user_id), INDEX idx_gid_plan_tenant_assignment (tenant_id, teaching_assignment_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE gid_lesson_plan_revisions (id BINARY(16) NOT NULL, revision_number INT NOT NULL, title VARCHAR(180) NOT NULL, objectives LONGTEXT NOT NULL, activities LONGTEXT NOT NULL, assessment LONGTEXT DEFAULT NULL, status VARCHAR(20) NOT NULL, recorded_at DATETIME NOT NULL, plan_id BINARY(16) NOT NULL, author_user_id BINARY(16) NOT NULL, INDEX IDX_29550AF5E899029B (plan_id), INDEX IDX_29550AF5E2544CD6 (author_user_id), UNIQUE INDEX uq_gid_plan_revision (plan_id, revision_number), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE gid_weekly_follow_ups (id BINARY(16) NOT NULL, week_start DATE NOT NULL, progress LONGTEXT NOT NULL, adjustments LONGTEXT DEFAULT NULL, recorded_at DATETIME NOT NULL, version INT NOT NULL, archived_at DATETIME DEFAULT NULL, plan_id BINARY(16) NOT NULL, author_user_id BINARY(16) NOT NULL, INDEX IDX_E0FB1B2E899029B (plan_id), INDEX IDX_E0FB1B2E2544CD6 (author_user_id), UNIQUE INDEX uq_gid_weekly_plan_week (plan_id, week_start), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE gid_weekly_follow_up_revisions (id BINARY(16) NOT NULL, revision_number INT NOT NULL, progress LONGTEXT NOT NULL, adjustments LONGTEXT DEFAULT NULL, archived_at DATETIME DEFAULT NULL, recorded_at DATETIME NOT NULL, follow_up_id BINARY(16) NOT NULL, author_user_id BINARY(16) NOT NULL, INDEX IDX_6C5CEE6010CBCEA6 (follow_up_id), INDEX IDX_6C5CEE60E2544CD6 (author_user_id), UNIQUE INDEX uq_gid_week_revision (follow_up_id, revision_number), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE gid_lesson_plans ADD CONSTRAINT FK_A39004649033212A FOREIGN KEY (tenant_id) REFERENCES tenants (id)');
        $this->addSql('ALTER TABLE gid_lesson_plans ADD CONSTRAINT FK_A3900464FE505E2C FOREIGN KEY (teaching_assignment_id) REFERENCES teaching_assignments (id)');
        $this->addSql('ALTER TABLE gid_lesson_plans ADD CONSTRAINT FK_A39004647D182D95 FOREIGN KEY (created_by_user_id) REFERENCES users (id)');
        $this->addSql('ALTER TABLE gid_lesson_plan_revisions ADD CONSTRAINT FK_29550AF5E899029B FOREIGN KEY (plan_id) REFERENCES gid_lesson_plans (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE gid_lesson_plan_revisions ADD CONSTRAINT FK_29550AF5E2544CD6 FOREIGN KEY (author_user_id) REFERENCES users (id)');
        $this->addSql('ALTER TABLE gid_weekly_follow_ups ADD CONSTRAINT FK_E0FB1B2E899029B FOREIGN KEY (plan_id) REFERENCES gid_lesson_plans (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE gid_weekly_follow_ups ADD CONSTRAINT FK_E0FB1B2E2544CD6 FOREIGN KEY (author_user_id) REFERENCES users (id)');
        $this->addSql('ALTER TABLE gid_weekly_follow_up_revisions ADD CONSTRAINT FK_6C5CEE6010CBCEA6 FOREIGN KEY (follow_up_id) REFERENCES gid_weekly_follow_ups (id) ON DELETE RESTRICT');
        $this->addSql('ALTER TABLE gid_weekly_follow_up_revisions ADD CONSTRAINT FK_6C5CEE60E2544CD6 FOREIGN KEY (author_user_id) REFERENCES users (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE gid_weekly_follow_up_revisions');
        $this->addSql('DROP TABLE gid_weekly_follow_ups');
        $this->addSql('DROP TABLE gid_lesson_plan_revisions');
        $this->addSql('DROP TABLE gid_lesson_plans');
    }
}
