<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216000200 extends AbstractMigration
{
    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE gid_work_experience_offline_receipts (
            tenant_id CHAR(36) NOT NULL,
            author_id CHAR(36) NOT NULL,
            operation_id CHAR(36) NOT NULL,
            assignment_id CHAR(36) NOT NULL,
            request_hash CHAR(64) NOT NULL,
            record_id CHAR(36) DEFAULT NULL,
            result_revision CHAR(64) DEFAULT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (tenant_id, author_id, operation_id),
            INDEX idx_gid_exp_receipt_record (record_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Preserve offline idempotency receipts');
    }
}
