<?php
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261209000200 extends AbstractMigration {
 public function isTransactional():bool{return false;}
 public function up(Schema $schema):void{
 $this->addSql("CREATE TABLE gid_work_records (id CHAR(36) PRIMARY KEY, tenant_id CHAR(36) NOT NULL, author_id CHAR(36) NOT NULL, assignment_id CHAR(36) NOT NULL, period_id CHAR(36) NOT NULL, category VARCHAR(24) NOT NULL, scope VARCHAR(16) NOT NULL, title VARCHAR(200) NOT NULL, description TEXT NOT NULL, goal TEXT NOT NULL, details JSON NOT NULL, created_at DATETIME NOT NULL, INDEX idx_gid_work_context (tenant_id,author_id,assignment_id,category,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 $this->addSql("CREATE TABLE gid_work_participants (record_id CHAR(36) NOT NULL, enrollment_id CHAR(36) NOT NULL, PRIMARY KEY(record_id,enrollment_id), CONSTRAINT fk_gid_work_record FOREIGN KEY(record_id) REFERENCES gid_work_records(id) ON DELETE RESTRICT) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
 }
 public function down(Schema $schema):void{$this->throwIrreversibleMigrationException('Preserve records');}
}