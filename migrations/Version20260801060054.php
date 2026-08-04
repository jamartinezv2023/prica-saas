<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Migración inicial completa de PRICA SaaS.
 *
 * Crea el esquema multiinstitucional normalizado para MariaDB.
 */
final class Version20260801060054 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crear el esquema inicial completo y normalizado de PRICA SaaS';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
        $this->addSql(
            "SET time_zone = '-05:00'"
        );
        $this->addSql(<<<'SQL'
CREATE TABLE tenants (
  id BINARY(16) PRIMARY KEY,
  slug VARCHAR(100) NOT NULL,
  name VARCHAR(180) NOT NULL,
  status ENUM('TRIAL','ACTIVE','SUSPENDED','CANCELLED') NOT NULL DEFAULT 'TRIAL',
  plan_code VARCHAR(50) NOT NULL DEFAULT 'BASIC',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_tenant_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE tenant_branding (
  tenant_id BINARY(16) PRIMARY KEY,
  logo_path VARCHAR(255) NULL,
  favicon_path VARCHAR(255) NULL,
  primary_color CHAR(7) NOT NULL DEFAULT '#15803D',
  secondary_color CHAR(7) NOT NULL DEFAULT '#0F172A',
  accent_color CHAR(7) NOT NULL DEFAULT '#2563EB',
  institution_short_name VARCHAR(100) NULL,
  email_from_name VARCHAR(120) NULL,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_branding_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE institutions (
  id BINARY(16) PRIMARY KEY,
  tenant_id BINARY(16) NOT NULL,
  legal_name VARCHAR(180) NOT NULL,
  nit VARCHAR(30) NULL,
  dane_code VARCHAR(30) NULL,
  email VARCHAR(190) NULL,
  phone VARCHAR(30) NULL,
  address VARCHAR(220) NULL,
  municipality VARCHAR(120) NULL,
  department VARCHAR(120) NULL,
  time_zone VARCHAR(60) NOT NULL DEFAULT 'America/Bogota',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_institution_tenant_nit (tenant_id, nit),
  KEY idx_institution_tenant (tenant_id),
  CONSTRAINT fk_institution_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE persons (
  id BINARY(16) PRIMARY KEY,
  tenant_id BINARY(16) NOT NULL,
  document_type VARCHAR(20) NULL,
  document_number VARCHAR(40) NULL,
  first_names VARCHAR(120) NOT NULL,
  last_names VARCHAR(120) NOT NULL,
  personal_email VARCHAR(190) NULL,
  phone VARCHAR(30) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_person_tenant_document (tenant_id, document_type, document_number),
  KEY idx_person_tenant_name (tenant_id, last_names, first_names),
  CONSTRAINT fk_person_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE users (
  id BINARY(16) PRIMARY KEY,
  tenant_id BINARY(16) NOT NULL,
  person_id BINARY(16) NULL,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('PENDING','ACTIVE','INACTIVE','LOCKED') NOT NULL DEFAULT 'PENDING',
  must_change_password TINYINT(1) NOT NULL DEFAULT 1,
  failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  last_login_at DATETIME NULL,
  mfa_enabled TINYINT(1) NOT NULL DEFAULT 0,
  totp_secret_encrypted VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_user_tenant_email (tenant_id, email),
  KEY idx_user_tenant_status (tenant_id, status),
  CONSTRAINT fk_user_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  CONSTRAINT fk_user_person FOREIGN KEY (person_id) REFERENCES persons(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE mfa_recovery_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BINARY(16) NOT NULL,
  user_id BINARY(16) NOT NULL,
  code_hash CHAR(64) NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mfa_code (user_id, code_hash),
  CONSTRAINT fk_mfa_code_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  CONSTRAINT fk_mfa_code_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE roles (
  id BINARY(16) PRIMARY KEY,
  tenant_id BINARY(16) NULL,
  code VARCHAR(80) NOT NULL,
  name VARCHAR(120) NOT NULL,
  is_system TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_role_scope_code (tenant_id, code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE permissions (
  id BINARY(16) PRIMARY KEY,
  code VARCHAR(100) NOT NULL,
  name VARCHAR(150) NOT NULL,
  module VARCHAR(80) NOT NULL,
  UNIQUE KEY uq_permission_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE user_roles (
  tenant_id BINARY(16) NOT NULL,
  user_id BINARY(16) NOT NULL,
  role_id BINARY(16) NOT NULL,
  assigned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, role_id),
  KEY idx_user_role_tenant (tenant_id),
  CONSTRAINT fk_user_role_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  CONSTRAINT fk_user_role_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_user_role_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE campuses (
  id BINARY(16) PRIMARY KEY,
  tenant_id BINARY(16) NOT NULL,
  institution_id BINARY(16) NOT NULL,
  name VARCHAR(160) NOT NULL,
  dane_code VARCHAR(30) NULL,
  address VARCHAR(220) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_campus_tenant_name (tenant_id, name),
  CONSTRAINT fk_campus_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  CONSTRAINT fk_campus_institution FOREIGN KEY (institution_id) REFERENCES institutions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE academic_years (
  id BINARY(16) PRIMARY KEY,
  tenant_id BINARY(16) NOT NULL,
  year SMALLINT UNSIGNED NOT NULL,
  status ENUM('PLANNED','ACTIVE','CLOSED') NOT NULL DEFAULT 'PLANNED',
  starts_on DATE NULL,
  ends_on DATE NULL,
  UNIQUE KEY uq_year_tenant (tenant_id, year),
  CONSTRAINT fk_year_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  CONSTRAINT chk_year_dates CHECK (starts_on IS NULL OR ends_on IS NULL OR ends_on >= starts_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE academic_periods (
  id BINARY(16) PRIMARY KEY,
  tenant_id BINARY(16) NOT NULL,
  academic_year_id BINARY(16) NOT NULL,
  number TINYINT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  starts_on DATE NOT NULL,
  ends_on DATE NOT NULL,
  status ENUM('PLANNED','ACTIVE','CLOSED') NOT NULL DEFAULT 'PLANNED',
  UNIQUE KEY uq_period_year_number (academic_year_id, number),
  KEY idx_period_tenant_status (tenant_id, status),
  CONSTRAINT fk_period_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  CONSTRAINT fk_period_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id),
  CONSTRAINT chk_period_dates CHECK (ends_on >= starts_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE subject_areas (
  id BINARY(16) PRIMARY KEY,
  tenant_id BINARY(16) NOT NULL,
  code VARCHAR(30) NOT NULL,
  name VARCHAR(120) NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_area_tenant_code (tenant_id, code),
  UNIQUE KEY uq_area_tenant_name (tenant_id, name),
  CONSTRAINT fk_area_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE evidences (
  id BINARY(16) PRIMARY KEY,
  tenant_id BINARY(16) NOT NULL,
  author_user_id BINARY(16) NOT NULL,
  campus_id BINARY(16) NOT NULL,
  academic_period_id BINARY(16) NOT NULL,
  area_id BINARY(16) NOT NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT NULL,
  evidence_date DATE NOT NULL,
  status ENUM('DRAFT','REGISTERED','IN_REVIEW','VALIDATED','REJECTED','ARCHIVED') NOT NULL DEFAULT 'REGISTERED',
  visibility ENUM('PRIVATE','INSTITUTIONAL') NOT NULL DEFAULT 'INSTITUTIONAL',
  version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_evidence_tenant_date (tenant_id, evidence_date),
  KEY idx_evidence_tenant_status (tenant_id, status),
  KEY idx_evidence_tenant_area (tenant_id, area_id),
  KEY idx_evidence_tenant_author (tenant_id, author_user_id),
  CONSTRAINT fk_evidence_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  CONSTRAINT fk_evidence_author FOREIGN KEY (author_user_id) REFERENCES users(id),
  CONSTRAINT fk_evidence_campus FOREIGN KEY (campus_id) REFERENCES campuses(id),
  CONSTRAINT fk_evidence_period FOREIGN KEY (academic_period_id) REFERENCES academic_periods(id),
  CONSTRAINT fk_evidence_area FOREIGN KEY (area_id) REFERENCES subject_areas(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE evidence_files (
  id BINARY(16) PRIMARY KEY,
  tenant_id BINARY(16) NOT NULL,
  evidence_id BINARY(16) NOT NULL,
  category VARCHAR(40) NOT NULL,
  storage_key VARCHAR(500) NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  extension VARCHAR(15) NOT NULL,
  mime_type VARCHAR(150) NOT NULL,
  size_bytes BIGINT UNSIGNED NOT NULL,
  checksum_sha256 CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_evidence_file_checksum (evidence_id, checksum_sha256),
  KEY idx_file_tenant_category (tenant_id, category),
  CONSTRAINT fk_file_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id),
  CONSTRAINT fk_file_evidence FOREIGN KEY (evidence_id) REFERENCES evidences(id) ON DELETE CASCADE,
  CONSTRAINT chk_file_size CHECK (size_bytes > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
        $this->addSql(<<<'SQL'
CREATE TABLE audit_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tenant_id BINARY(16) NULL,
  user_id BINARY(16) NULL,
  event_code VARCHAR(100) NOT NULL,
  resource_type VARCHAR(100) NULL,
  resource_id VARCHAR(80) NULL,
  ip VARBINARY(16) NULL,
  user_agent VARCHAR(255) NULL,
  details JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_tenant_date (tenant_id, created_at),
  KEY idx_audit_user_date (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'SET FOREIGN_KEY_CHECKS = 0'
        );
        $this->addSql('DROP TABLE IF EXISTS `audit_events`');
        $this->addSql('DROP TABLE IF EXISTS `evidence_files`');
        $this->addSql('DROP TABLE IF EXISTS `evidences`');
        $this->addSql('DROP TABLE IF EXISTS `subject_areas`');
        $this->addSql('DROP TABLE IF EXISTS `academic_periods`');
        $this->addSql('DROP TABLE IF EXISTS `academic_years`');
        $this->addSql('DROP TABLE IF EXISTS `campuses`');
        $this->addSql('DROP TABLE IF EXISTS `user_roles`');
        $this->addSql('DROP TABLE IF EXISTS `permissions`');
        $this->addSql('DROP TABLE IF EXISTS `roles`');
        $this->addSql('DROP TABLE IF EXISTS `mfa_recovery_codes`');
        $this->addSql('DROP TABLE IF EXISTS `users`');
        $this->addSql('DROP TABLE IF EXISTS `persons`');
        $this->addSql('DROP TABLE IF EXISTS `institutions`');
        $this->addSql('DROP TABLE IF EXISTS `tenant_branding`');
        $this->addSql('DROP TABLE IF EXISTS `tenants`');
        $this->addSql(
            'SET FOREIGN_KEY_CHECKS = 1'
        );
    }
}
