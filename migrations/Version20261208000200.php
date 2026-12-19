<?php
declare(strict_types=1);
namespace DoctrineMigrations;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
final class Version20261208000200 extends AbstractMigration
{
    public function getDescription(): string { return 'Align PIAR version default and ORM index names'; }
    public function isTransactional(): bool { return false; }
    public function up(Schema $schema): void
    {
        $this->abortIf(!str_contains(strtolower($this->connection->getDatabasePlatform()::class), 'maria'), 'MariaDB required');
        $this->addSql('ALTER TABLE inclusion_piar_plans ALTER COLUMN version SET DEFAULT 1');
        $this->addSql('ALTER TABLE inclusion_piar_plans RENAME INDEX idx_piar_student TO IDX_30BD1121CB944F1A');
        $this->addSql('ALTER TABLE inclusion_piar_plans RENAME INDEX idx_piar_year TO IDX_30BD1121C54F3401');
        $this->addSql('ALTER TABLE inclusion_piar_plans RENAME INDEX idx_piar_author TO IDX_30BD11217D182D95');
    }
    public function down(Schema $schema): void { $this->throwIrreversibleMigrationException('Use a reviewed forward migration.'); }
}
