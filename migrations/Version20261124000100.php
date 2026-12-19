<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261124000100 extends AbstractMigration {
 public function up(Schema $schema):void { $this->addSql('CREATE TABLE gid_pedagogical_entries (id BINARY(16) NOT NULL, assignment_id BINARY(16) NOT NULL, enrollment_id BINARY(16) NOT NULL, period_id BINARY(16) NOT NULL, author_id BINARY(16) NOT NULL, parent_id BINARY(16) DEFAULT NULL, kind VARCHAR(20) NOT NULL, content LONGTEXT NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY(id), INDEX idx_gid_entry_context (assignment_id,enrollment_id,period_id), FOREIGN KEY (assignment_id) REFERENCES teaching_assignments(id), FOREIGN KEY (enrollment_id) REFERENCES enrollments(id), FOREIGN KEY (period_id) REFERENCES academic_periods(id), FOREIGN KEY (author_id) REFERENCES users(id), FOREIGN KEY (parent_id) REFERENCES gid_pedagogical_entries(id)) DEFAULT CHARACTER SET utf8mb4'); }
 public function down(Schema $schema):void {$this->throwIrreversibleMigrationException('Preservar historial pedagógico');}
}
