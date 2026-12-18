<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261209000100 extends AbstractMigration {
 public function getDescription(): string { return 'Institutional environmental persistence'; }
 public function isTransactional(): bool { return false; }
 public function up(Schema $schema): void {
  $this->abortIf(!str_contains(strtolower($this->connection->getDatabasePlatform()::class), 'maria'), 'MariaDB required');
  $this->abortIf((int)$this->connection->fetchOne("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('env_institutional_records','env_institutional_files','env_institutional_events')") !== 0, 'Environmental tables already present');
  $this->addSql(<<<'SQL'
CREATE TABLE env_institutional_records (
 id CHAR(36) NOT NULL PRIMARY KEY, tenant_id CHAR(36) NOT NULL, campus_id CHAR(36) NOT NULL, author_id CHAR(36) NOT NULL,
 kind VARCHAR(30) NOT NULL, title VARCHAR(200) NOT NULL, description TEXT NOT NULL, process_name VARCHAR(120) NOT NULL,
 action_plan TEXT NOT NULL, responsible VARCHAR(150) NOT NULL, observed_on DATE NOT NULL, due_on DATE DEFAULT NULL,
 magnitude TINYINT UNSIGNED NOT NULL, frequency TINYINT UNSIGNED NOT NULL, extent TINYINT UNSIGNED NOT NULL, sensitivity TINYINT UNSIGNED NOT NULL,
 score SMALLINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL,
 INDEX IDX_ENV_TENANT_DATE (tenant_id, observed_on), INDEX IDX_ENV_TENANT_CAMPUS (tenant_id,campus_id,observed_on),
 INDEX IDX_ENV_TENANT_KIND (tenant_id,kind,observed_on), INDEX IDX_ENV_TENANT_AUTHOR (tenant_id,author_id),
 CHECK (kind IN ('impacto','inspeccion','incidente','medicion','prae')),
 CHECK (magnitude BETWEEN 1 AND 5 AND frequency BETWEEN 1 AND 5 AND extent BETWEEN 1 AND 5 AND sensitivity BETWEEN 1 AND 5),
 CHECK (score=magnitude*frequency*extent*sensitivity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
  $this->addSql(<<<'SQL'
CREATE TABLE env_institutional_files (
 id CHAR(36) NOT NULL PRIMARY KEY, record_id CHAR(36) NOT NULL, storage_key VARCHAR(512) NOT NULL,
 original_name VARCHAR(255) NOT NULL, mime_type VARCHAR(150) NOT NULL, size_bytes BIGINT UNSIGNED NOT NULL, checksum CHAR(64) NOT NULL,
 INDEX IDX_ENV_FILE_RECORD (record_id), CHECK (size_bytes>0),
 CONSTRAINT FK_ENV_FILE_RECORD FOREIGN KEY (record_id) REFERENCES env_institutional_records(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
  $this->addSql(<<<'SQL'
CREATE TABLE env_institutional_events (
 id CHAR(36) NOT NULL PRIMARY KEY, record_id CHAR(36) NOT NULL, actor_id CHAR(36) NOT NULL, event_name VARCHAR(80) NOT NULL, created_at DATETIME NOT NULL,
 INDEX IDX_ENV_EVENT_RECORD (record_id,created_at), INDEX IDX_ENV_EVENT_ACTOR (actor_id,created_at),
 CONSTRAINT FK_ENV_EVENT_RECORD FOREIGN KEY (record_id) REFERENCES env_institutional_records(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
 }
 public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Preserve environmental records'); }
}