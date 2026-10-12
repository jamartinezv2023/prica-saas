# PRICA — Plan de aseguramiento de calidad (SQAP)

**Estado:** propuesta de gobierno, no certificación. **Ámbito:** monolito modular educativo multiinstitucional, Symfony/Doctrine/MariaDB, API REST, Docker/Kubernetes. **Norma de referencia:** IEEE 730 (procesos de aseguramiento de calidad del software).

## Política de aceptación

| ID | Requisito | Medición/evidencia | Criterio |
|---|---|---|---|
| Q-ARCH-01 | Arquitectura seleccionada y justificada | ADR, diagramas C4, dependencias de módulos | Revisión aprobada |
| Q-API-01 | IDL y contratos API versionados | OpenAPI en `api/openapi.yaml`, validación y pruebas de contrato | Sin incumplimientos bloqueantes |
| Q-REST-01 | Semántica REST/HATEOAS para APIs declaradas HAL | Respuestas y navegación `application/hal+json`, compatibilidad de versiones | Pruebas de contrato superadas |
| Q-FUNC-01 | Funcionalidades comprometidas en sprint con persistencia | Matriz requisito-prueba, pruebas integración/E2E, inspección BD aislada | Cero funcionalidades críticas incumplidas |
| Q-UNIT-01 | Cobertura unitaria | PHPUnit + Clover, cobertura atribuible a pruebas unitarias | **≥ 50 %** |
| Q-DEBT-01 | Deuda técnica | SonarCloud, unidad de esfuerzo configurada | **≤ 2 días** |
| Q-COMP-01 | Complejidad ciclomática | Analizador estático, máximo por función/método | **< 50** |
| Q-SEC-01 | Vulnerabilidades | SonarCloud + auditoría de dependencias + revisión de secretos | **0 críticas**, sin hallazgos superiores a Minor según la escala acordada |
| Q-DEPLOY-01 | Despliegue nube de pruebas en VPS | URL, configuración de entorno y prueba de humo autenticada | Reproducible y verificado |
| Q-K8S-01 | Docker y orquestación local Kubernetes/Minikube | Dockerfiles, manifiestos, logs y smoke test | Despliegue verificable |
| Q-E2E-01 | Rutas de Seguimiento Integral | E2E en base aislada, controles tenant/RBAC, persistencia y recuperación | Recorridos críticos superados |

Los umbrales se exigen como **puertas de calidad**, no como métricas presuntamente cumplidas. La cobertura total del proyecto no reemplaza la medición de cobertura **unitaria** si la rúbrica exige esa distinción. Documentar herramienta, versión, fecha, SHA del commit, ámbito de medición, exclusiones y resultado.

## Estrategia de pruebas: pirámide de Cohn

1. Unitarias: dominio, aplicación, validaciones, permisos y políticas de negocio sin infraestructura.
2. Integración: contratos, Doctrine, migraciones, repositorios, MariaDB aislada y rutas API.
3. E2E: flujos críticos de Estudiantes, Matrículas, Evidencias, Inclusión/PIAR, Historia pedagógica y Gestión ambiental.
4. Calidad transversal: pruebas de aislamiento multi-tenant, autorización por rol, accesibilidad, protección de datos, cambios de esquema y no regresión.

## Gestión de riesgos y defectos

Registrar ID, requisito asociado, severidad, alcance, causa acreditada, escenario mínimo de reproducción, prueba previa fallida, corrección, prueba posterior, SHA y decisión de liberación. El defecto `Unknown column e5_.enrollment_id` en `/evidences` es bloqueante hasta contrastar modelo Doctrine con el esquema efectivo. **No realizar ALTER, migraciones ni correcciones especulativas.**

## Control de cambios IEEE 730

- Cada cambio se presenta en una rama de tema mediante PR.
- Los reportes se vinculan al SHA exacto del commit.
- Revisión de arquitectura, seguridad y contratos antes de fusionar.
- Sin promoción a `main` con fallos de pruebas, cobertura o Quality Gate.
- Incidencias y excepciones de calidad deben documentarse; ninguna excepción convierte una métrica fallida en aprobada.
- Producción, datos reales y secretos quedan fuera del alcance de las pruebas automatizadas no autorizadas.

## Estado al establecer el plan

GitHub Actions remoto (2026-08-15): PHPUnit falló; Docker no se construyó. SonarCloud: propiedades presentes en el repositorio, pero no se ha acreditado análisis ni Quality Gate. Quedan pendientes la línea base de cobertura, deuda, complejidad y vulnerabilidades.
