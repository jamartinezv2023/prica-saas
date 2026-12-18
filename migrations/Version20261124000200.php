<?php
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261124000200 extends AbstractMigration {
 public function up(Schema $schema):void{
 $this->addSql('CREATE TABLE gid_area_revisions (id BINARY(16) NOT NULL, series_id BINARY(16) NOT NULL, revision_number INT NOT NULL, assignment_id BINARY(16) NOT NULL, period_id BINARY(16) NOT NULL, author_id BINARY(16) NOT NULL, content JSON NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY(id), UNIQUE INDEX uniq_area_revision(series_id,revision_number), FOREIGN KEY(assignment_id) REFERENCES teaching_assignments(id), FOREIGN KEY(period_id) REFERENCES academic_periods(id), FOREIGN KEY(author_id) REFERENCES users(id)) DEFAULT CHARACTER SET utf8mb4');
 $this->addSql('ALTER TABLE gid_lesson_plans ADD area_revision_id BINARY(16) DEFAULT NULL, ADD FOREIGN KEY(area_revision_id) REFERENCES gid_area_revisions(id)');
 }
 public function down(Schema $schema):void{$this->throwIrreversibleMigrationException('Preservar revisiones');}
}
