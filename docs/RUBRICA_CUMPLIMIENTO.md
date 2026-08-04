# Matriz de cumplimiento de la rúbrica

## Arquitectura de solución

| Criterio | Evidencia |
|---|---|
| Estilo definido | `docs/ARQUITECTURA.md` |
| Argumentación | sección “Razones” |
| Arquitectura hexagonal | estructura `src/<Modulo>/{Domain,Application,Infrastructure}` |
| Modularidad | límites de módulos documentados |
| IDL | `api/openapi.yaml` |
| Aplicación del contrato | rutas `/api/v1`, HAL y RFC Problem Details |

## Backend funcional

| Criterio | Implementación |
|---|---|
| REST versionada | `/api/v1` |
| HATEOAS | `_links`, `_embedded`, `application/hal+json` |
| SaaS multi-tenant | `tenant_id`, TenantContext |
| Registro de cuentas | contrato `/auth/register` |
| MFA | modelo TOTP y recuperación |
| Docker | Dockerfile y Compose |
| Kubernetes | Deployment, Service, Ingress, HPA |
| Hosting | perfil `deploy/shared-hosting` |

## Calidad interna

### Quality Gate 1 — Compilación y estilo

- Composer válido.
- PHP-CS-Fixer sin diferencias.
- Cero errores de sintaxis.

### Quality Gate 2 — Análisis estático

- PHPStan nivel 8.
- Complejidad por método objetivo inferior a 15.
- Complejidad por clase inferior a 50.

### Quality Gate 3 — Pruebas

- Cobertura global mínima 50 %.
- Cobertura de Domain/Application objetivo 70 %.
- Cero pruebas fallidas o riesgosas.

### Quality Gate 4 — Seguridad y deuda

- `composer audit` sin vulnerabilidades críticas.
- Sonar Quality Gate aprobado.
- Deuda técnica estimada ≤ 2 días.
- Severidad máxima aceptada: menor.
- Cero secretos en el repositorio.

## Pendiente para certificación final

La rúbrica solo puede declararse cumplida cuando:

1. se implementen todos los casos de uso comprometidos;
2. se despliegue la imagen en el VPS;
3. se publique la URL de pruebas;
4. Sonar entregue métricas reales;
5. la cobertura real supere 50 %;
6. se ejecuten pruebas de aislamiento tenant y seguridad.
