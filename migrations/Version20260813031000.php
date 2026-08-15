<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260813031000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ciclo N.6.2: posición monotónica de servidor para pull Offline-First';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            <<<'SQL'
CREATE SEQUENCE prica_sync_server_sequence
    START WITH 1
    INCREMENT BY 1
    MINVALUE 1
    CACHE 100
SQL
        );

        $this->addSql(
            <<<'SQL'
ALTER TABLE sync_journal
    ADD server_sequence BIGINT DEFAULT NULL
SQL
        );

        $this->addSql(
            <<<'SQL'
UPDATE sync_journal
SET server_sequence = NEXT VALUE FOR prica_sync_server_sequence
WHERE server_sequence IS NULL
ORDER BY processed_at ASC, operation_id ASC
SQL
        );

        $this->addSql(
            <<<'SQL'
ALTER TABLE sync_journal
    MODIFY server_sequence BIGINT NOT NULL,
    ADD UNIQUE INDEX uq_sync_server_sequence (
        server_sequence
    ),
    ADD INDEX idx_sync_tenant_server_sequence (
        tenant_id,
        server_sequence
    )
SQL
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            <<<'SQL'
ALTER TABLE sync_journal
    DROP INDEX idx_sync_tenant_server_sequence,
    DROP INDEX uq_sync_server_sequence,
    DROP COLUMN server_sequence
SQL
        );

        $this->addSql(
            'DROP SEQUENCE prica_sync_server_sequence'
        );
    }
}
