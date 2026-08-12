<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260808000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ciclo N.3: persistencia del journal de sincronización Offline-First';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            <<<'SQL'
CREATE TABLE sync_journal (
    operation_id BINARY(16) NOT NULL,
    tenant_id BINARY(16) NOT NULL,
    device_id BINARY(16) NOT NULL,
    entity_type VARCHAR(100) NOT NULL,
    entity_id BINARY(16) NOT NULL,
    operation_type VARCHAR(30) NOT NULL,
    base_version INT UNSIGNED NOT NULL,
    fingerprint CHAR(64) NOT NULL,
    decision VARCHAR(30) NOT NULL,
    rejection_reason VARCHAR(50) DEFAULT NULL,
    server_version INT UNSIGNED DEFAULT NULL,
    payload JSON NOT NULL,
    occurred_at DATETIME NOT NULL,
    processed_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,
    INDEX idx_sync_tenant_device_processed (
        tenant_id,
        device_id,
        processed_at
    ),
    INDEX idx_sync_tenant_entity (
        tenant_id,
        entity_type,
        entity_id
    ),
    INDEX idx_sync_tenant_processed (
        tenant_id,
        processed_at
    ),
    PRIMARY KEY (operation_id)
) DEFAULT CHARACTER SET utf8mb4
SQL
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'DROP TABLE sync_journal'
        );
    }
}
