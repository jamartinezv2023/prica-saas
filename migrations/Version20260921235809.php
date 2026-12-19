<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260921235809 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create tracking_records with explicit physical foreign keys.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
CREATE TABLE tracking_records (
    id BINARY(16) NOT NULL COMMENT '(DC2Type:uuid)',
    tenant_id BINARY(16) NOT NULL COMMENT '(DC2Type:uuid)',
    student_id BINARY(16) NOT NULL COMMENT '(DC2Type:uuid)',
    author_user_id BINARY(16) NOT NULL COMMENT '(DC2Type:uuid)',
    category VARCHAR(64) NOT NULL,
    status VARCHAR(32) NOT NULL,
    title VARCHAR(180) NOT NULL,
    content LONGTEXT NOT NULL,
    occurred_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
    created_at DATETIME NOT NULL COMMENT '(DC2Type:datetime_immutable)',
    academic_group_id BINARY(16) DEFAULT NULL COMMENT '(DC2Type:uuid)',
    subject_id BINARY(16) DEFAULT NULL COMMENT '(DC2Type:uuid)',
    evidence_id BINARY(16) DEFAULT NULL COMMENT '(DC2Type:uuid)',
    INDEX idx_tracking_tenant_student_occurred (
        tenant_id,
        student_id,
        occurred_at,
        id
    ),
    INDEX idx_tracking_tenant_category_occurred (
        tenant_id,
        category,
        occurred_at
    ),
    INDEX idx_tracking_tenant_status (
        tenant_id,
        status
    ),
    PRIMARY KEY (id)
)
DEFAULT CHARACTER SET utf8mb4
COLLATE `utf8mb4_unicode_ci`
ENGINE = InnoDB
SQL
        );

        $this->addSql(<<<'SQL'
ALTER TABLE tracking_records
    ADD CONSTRAINT fk_tracking_tenant
    FOREIGN KEY (tenant_id)
    REFERENCES tenants (id)
    ON UPDATE RESTRICT
    ON DELETE RESTRICT
SQL
        );

        $this->addSql(<<<'SQL'
ALTER TABLE tracking_records
    ADD CONSTRAINT fk_tracking_student
    FOREIGN KEY (student_id)
    REFERENCES students (id)
    ON UPDATE RESTRICT
    ON DELETE RESTRICT
SQL
        );

        $this->addSql(<<<'SQL'
ALTER TABLE tracking_records
    ADD CONSTRAINT fk_tracking_author_user
    FOREIGN KEY (author_user_id)
    REFERENCES users (id)
    ON UPDATE RESTRICT
    ON DELETE RESTRICT
SQL
        );

        $this->addSql(<<<'SQL'
ALTER TABLE tracking_records
    ADD CONSTRAINT fk_tracking_academic_group
    FOREIGN KEY (academic_group_id)
    REFERENCES academic_groups (id)
    ON UPDATE RESTRICT
    ON DELETE SET NULL
SQL
        );

        $this->addSql(<<<'SQL'
ALTER TABLE tracking_records
    ADD CONSTRAINT fk_tracking_subject
    FOREIGN KEY (subject_id)
    REFERENCES subjects (id)
    ON UPDATE RESTRICT
    ON DELETE SET NULL
SQL
        );

        $this->addSql(<<<'SQL'
ALTER TABLE tracking_records
    ADD CONSTRAINT fk_tracking_evidence
    FOREIGN KEY (evidence_id)
    REFERENCES evidences (id)
    ON UPDATE RESTRICT
    ON DELETE SET NULL
SQL
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
DROP TABLE tracking_records
SQL
        );
    }
}