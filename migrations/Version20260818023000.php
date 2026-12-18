<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20260818023000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'N.7.3C: persistir credenciales opacas de acceso API';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'CREATE TABLE api_access_tokens (
                id BINARY(16) NOT NULL,
                token_hash VARCHAR(64) NOT NULL,
                created_at DATETIME NOT NULL,
                expires_at DATETIME NOT NULL,
                revoked_at DATETIME DEFAULT NULL,
                user_id BINARY(16) NOT NULL,
                UNIQUE INDEX UNIQ_F0BC3130B3BC57DA (token_hash),
                INDEX idx_api_access_token_user (user_id),
                PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4'
        );

        $this->addSql(
            'ALTER TABLE api_access_tokens
             ADD CONSTRAINT FK_F0BC3130A76ED395
             FOREIGN KEY (user_id)
             REFERENCES users (id)
             ON DELETE CASCADE'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'DROP TABLE api_access_tokens'
        );
    }
}
