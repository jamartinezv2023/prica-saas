# Arquitectura de solución

## Estilo seleccionado

Se adopta un **monolito modular con arquitectura hexagonal**.

### Razones

1. El dominio comparte transacciones entre usuarios, periodos, evidencias,
   archivos y reportes.
2. Reduce el coste operativo frente a microservicios prematuros.
3. Puede desplegarse en hosting compartido, Docker y Kubernetes.
4. Conserva límites modulares que permiten extraer servicios en el futuro.
5. Facilita consistencia transaccional y una sola canalización de calidad.

## Capas por módulo

```text
Domain
├── Model
├── ValueObject
├── Service
└── Port

Application
├── Command
├── Query
├── DTO
└── UseCase

Infrastructure
├── Http
├── Persistence
├── Messaging
└── Filesystem
```

## Reglas de dependencia

- Domain no depende de Symfony ni Doctrine.
- Application depende de Domain.
- Infrastructure implementa puertos de Domain/Application.
- Los módulos se comunican mediante contratos de Application o eventos.
- No se accede directamente a repositorios de otro módulo.

## Módulos

| Módulo | Responsabilidad |
|---|---|
| Tenant | ciclo de vida SaaS, planes, aislamiento |
| Identity | usuarios, roles, MFA, recuperación |
| Institution | institución, sedes, identidad visual |
| Academic | años, periodos, grados, grupos, áreas |
| Evidence | evidencias, archivos, revisión |
| Reporting | estadísticas, PDF, Excel y CSV |
| Audit | trazabilidad y seguridad |
| Shared | contratos técnicos comunes |

## Multitenencia

Modelo inicial: base compartida y esquema compartido.

Todas las tablas funcionales incluyen `tenant_id`.

Controles:

- contexto de tenant por solicitud;
- repositorios obligados a filtrar por tenant;
- índices con `tenant_id` como primera columna;
- validaciones de integridad;
- pruebas de aislamiento;
- auditoría con tenant.

## APIs

- Base: `/api/v1`.
- IDL: OpenAPI 3.1.2.
- Media type: `application/hal+json`.
- Errores: `application/problem+json`.
- Versionado mediante URI.
- HATEOAS mediante `_links` y `_embedded`.
- Idempotency-Key para operaciones sensibles en fase siguiente.
