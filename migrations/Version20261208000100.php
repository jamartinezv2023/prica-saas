<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261208000100 extends AbstractMigration
{
    public function getDescription(): string { return 'Add structured PIAR draft persistence without changing historical records'; }
    public function isTransactional(): bool { return false; }
    public function up(Schema $schema): void
    {
        $this->abortIf(!str_contains(strtolower($this->connection->getDatabasePlatform()::class), 'maria'), 'MariaDB required');
        $this->addSql('CREATE TABLE inclusion_piar_plans (id BINARY(16) NOT NULL, tenant_id BINARY(16) NOT NULL, student_id BINARY(16) NOT NULL, academic_year_id BINARY(16) NOT NULL, created_by_user_id BINARY(16) NOT NULL, created_at DATETIME NOT NULL, version INT NOT NULL, sections JSON NOT NULL, PRIMARY KEY(id), UNIQUE INDEX uq_piar_student_year (tenant_id,student_id,academic_year_id), INDEX idx_piar_student (student_id), INDEX idx_piar_year (academic_year_id), INDEX idx_piar_author (created_by_user_id), FOREIGN KEY (tenant_id) REFERENCES tenants(id), FOREIGN KEY (student_id) REFERENCES students(id), FOREIGN KEY (academic_year_id) REFERENCES academic_years(id), FOREIGN KEY (created_by_user_id) REFERENCES users(id)) DEFAULT CHARACTER SET utf8mb4 ENGINE=InnoDB');
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Preserve PIAR data; restore verified laboratory snapshot if necessary.'); }
}
