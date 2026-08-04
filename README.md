# PRICA SaaS 2026

Plataforma SaaS multiinstitucional para gestión de evidencias, analítica e informes.

## Arquitectura

- Modular monolith.
- Arquitectura hexagonal por módulo.
- API REST `/api/v1`.
- Contrato OpenAPI 3.1.2.
- Representaciones HAL (`application/hal+json`) para HATEOAS.
- Multitenencia por `tenant_id`.
- Autenticación por sesión/web y JWT/API.
- MFA TOTP y códigos de recuperación.
- MariaDB 10.11+ / MySQL 8.
- Symfony 7.4 LTS.
- PHP 8.3+; PHP 8.4 recomendado.
- Docker, Kubernetes y perfil de hosting compartido.

## Módulos

- Shared
- Identity
- Tenant
- Institution
- Academic
- Evidence
- Reporting
- Audit

## Instalación rápida con Docker

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec app php bin/phpunit
```

Aplicación:

```text
http://localhost:8080
```

Documentación API:

```text
http://localhost:8080/api/docs
```

## Calidad

```bash
composer quality
```

Ejecuta:

- PHP-CS-Fixer
- PHPStan
- PHPUnit
- cobertura
- auditoría de dependencias

## Perfiles de despliegue

- `deploy/docker`: desarrollo y VPS.
- `deploy/k8s`: Kubernetes.
- `deploy/shared-hosting`: cPanel/Apache.

Consulte `docs/`.
