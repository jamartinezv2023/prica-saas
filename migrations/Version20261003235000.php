<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261003235000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bind optional Evidence academic context to canonical Enrollment.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE evidence_academic_contexts ADD enrollment_id BINARY(16) DEFAULT NULL COMMENT '(DC2Type:uuid)'");
        $this->addSql('CREATE INDEX IDX_C93E996A81D1D3E1 ON evidence_academic_contexts (enrollment_id)');
        $this->addSql('CREATE INDEX idx_eac_tenant_enrollment ON evidence_academic_contexts (tenant_id, enrollment_id)');
        $this->addSql('ALTER TABLE evidence_academic_contexts ADD CONSTRAINT FK_C93E996A81D1D3E1 FOREIGN KEY (enrollment_id) REFERENCES enrollments (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE evidence_academic_contexts DROP FOREIGN KEY FK_C93E996A81D1D3E1');
        $this->addSql('DROP INDEX idx_eac_tenant_enrollment ON evidence_academic_contexts');
        $this->addSql('DROP INDEX IDX_C93E996A81D1D3E1 ON evidence_academic_contexts');
        $this->addSql('ALTER TABLE evidence_academic_contexts DROP enrollment_id');
    }
}