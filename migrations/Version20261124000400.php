<?php

declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261124000400 extends AbstractMigration
{
    public function getDescription(): string { return 'Remove obsolete DBAL type comments and normalize evidence enrollment index; preserve foreign keys'; }
    public function isTransactional(): bool { return false; }
    public function up(Schema $schema): void
    {
        $this->abortIf(!str_contains(strtolower($this->connection->getDatabasePlatform()::class), 'maria'), 'MariaDB required');
        $this->addSql("ALTER TABLE tracking_records MODIFY id BINARY(16) NOT NULL COMMENT '', MODIFY tenant_id BINARY(16) NOT NULL COMMENT '', MODIFY student_id BINARY(16) NOT NULL COMMENT '', MODIFY author_user_id BINARY(16) NOT NULL COMMENT '', MODIFY occurred_at DATETIME NOT NULL COMMENT '', MODIFY created_at DATETIME NOT NULL COMMENT '', MODIFY academic_group_id BINARY(16) DEFAULT NULL COMMENT '', MODIFY subject_id BINARY(16) DEFAULT NULL COMMENT '', MODIFY evidence_id BINARY(16) DEFAULT NULL COMMENT ''");
        $this->addSql("ALTER TABLE evidence_academic_contexts MODIFY enrollment_id BINARY(16) DEFAULT NULL COMMENT ''");
        $this->addSql('ALTER TABLE evidence_academic_contexts RENAME INDEX IDX_C93E996A81D1D3E1 TO IDX_C93E996A8F7DB25B');
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Restore from verified laboratory snapshot if necessary.'); }
}
