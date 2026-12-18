<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261216000100 extends AbstractMigration
{
    public function isTransactional(): bool { return false; }

    public function up(Schema $schema): void
    {
        $this->addSql("CREATE TABLE gid_work_experience_supports (
            id CHAR(36) NOT NULL PRIMARY KEY,
            record_id CHAR(36) NOT NULL,
            author_id CHAR(36) NOT NULL,
            original_name VARCHAR(255) NOT NULL,
            mime_type VARCHAR(127) NOT NULL,
            size_bytes INT UNSIGNED NOT NULL,
            sha256 CHAR(64) NOT NULL,
            payload MEDIUMBLOB DEFAULT NULL,
            created_at DATETIME NOT NULL,
            removed_at DATETIME DEFAULT NULL,
            removed_by CHAR(36) DEFAULT NULL,
            INDEX idx_gid_exp_support (record_id, removed_at),
            CONSTRAINT fk_gid_exp_support_record FOREIGN KEY (record_id) REFERENCES gid_work_records(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Preserve pedagogical supports and audit metadata');
    }
}
