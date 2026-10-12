# ADR-0001 — Arquitectura modular hexagonal de PRICA

**Estado:** propuesta para revisión; no representa implementación completa.

## Contexto

PRICA es una plataforma SaaS educativa multiinstitucional. El código remoto declara monolito modular, API /api/v1, OpenAPI y HAL. La instalación local contiene trabajo no publicado en ámbitos Academic, Evidence, Identity, Tracking y Commercial. Requiere alta cohesión, bajo acoplamiento, extensibilidad, identidad institucional y aislamiento por tenant.

## Decisión propuesta

Mantener un **monolito modular con arquitectura hexagonal por módulo**, puertos de aplicación y adaptadores externos. Los controladores HTTP no deben encapsular reglas de dominio; Doctrine es un adaptador de persistencia. Los módulos colaboran a través de servicios o contratos explícitos, no por accesos cruzados indiscriminados a entidades ORM de otros módulos.

### Límites recomendados

- **Identity:** personas, cuentas, roles y autenticación.
- **Tenant/Institution:** institución, sede y configuración institucional.
- **Student/Student360:** identidad escolar del estudiante, perfil, consulta y ciclo de vida.
- **Academic/Enrollment:** años, grados, jornadas, grupos, asignaciones y Enrollment = Student → AcademicGroup. Los grupos y las asignaciones docentes varían por año/sede; Enrollment no duplica año, grado o sede.
- **Evidence:** evidencias, almacenamiento, contexto académico y consulta.
- **Inclusion/PIAR:** barreras, ajustes razonables, responsables, seguimiento y controles de acceso reforzados.
- **PedagogicalHistory:** eventos y línea de tiempo pedagógica con autoría.
- **EnvironmentalManagement:** actuaciones individuales, grupales o institucionales, sin alumno obligatorio cuando no procede.
- **Reporting/Audit/Commercial:** reportes, trazabilidad y catálogo/comercialización con dependencias controladas.

Los nombres son **límites objetivo**: no mover entidades ni clases antes de un análisis de dependencias, migraciones y compatibilidad.

## Seguridad y contratos

Identificadores tipados, validación en servidor del tenant y permisos, contratos públicos versionados, eventos de dominio donde aporten desacoplamiento. No aceptar IDs suministrados por el cliente sin corroborar pertenencia al tenant y contexto académico.

## Consecuencias y verificación

Más disciplina contractual y pruebas de arquitectura a cambio de mantenibilidad. Entregar matriz de dependencias, diagramas C4, pruebas de aislamiento y decisiones ADR suplementarias para extracción progresiva. No convertir nombres de carpetas en prueba automática de arquitectura hexagonal.
