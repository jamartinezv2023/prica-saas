# Circuito académico integrado — R6 B6

## Arquitectura y alcance
Monolito modular Symfony/Doctrine, con separación por dominios y adaptadores HTTP/Twig y persistencia MariaDB. Se conserva la asignación docente como frontera de autorización y el registro GID como fuente única. La elección evita replicar estudiantes, resultados o planes en bases independientes y mantiene la transacción de registro y participantes. El enlace seguimiento→plan y evidencia usa identificadores persistidos, no títulos; no se cambia el esquema. El historial individual recibe sólo actuaciones de matrículas explícitamente participantes. Las actividades de grupo sin participantes no generan registros personales. 

La proyección REST versionada está descrita en `api/academic-circuit-v1.openapi.yaml`: enlaces HAL a sí misma, colección y consulta web; sesión institucional autenticada, respuestas privadas. Las escrituras permanecen en formularios protegidos CSRF. No se afirma que todos los endpoints históricos tengan el mismo contrato. 

## Criterios de aceptación
- Seguimiento individual, selección múltiple o grupo; competencia, criterio, retroalimentación y alerta explícita.
- Crear plan vinculado sólo si autor, institución, asignación, período, alcance y participantes coinciden; transición planeado→en ejecución→evaluado y cerrado; vínculo inmutable.
- Evidencia existente compatible con período y contexto; evidencia individual no puede enlazarse a otro estudiante ni a un registro colectivo.
- Historial individual y enlaces exactos; rechazo de contexto falsificado y edición concurrente; ninguna mutación de R4 offline.
- Ejecutar PHPUnit y aceptación en candidato aislado, con evidencia sintética, antes de autorizar publicación funcional.

## Rúbrica de entrega
| Requisito | Evidencia / validación requerida |
|---|---|
| Arquitectura / IDL | Este ADR, contrato OpenAPI, pruebas de ruta y enlaces |
| DB y funcionalidad | Integración MariaDB CI y prueba E2E real en candidato |
| VPS nube Docker | Despliegue de pruebas con imagen del commit, health HTTP externo, base aislada y prueba funcional; pendiente de acceso al VPS |
| Kubernetes local | Manifiestos existentes en deploy/k8s, aplicar con secretos locales y probar rollout/health; pendiente de ejecución |
| SonarCloud | CI existente; informe del commit y no sólo una ejecución previa |
| Cobertura unitaria ≥50% | Clover unitario (no mezclar con cobertura de integración) |
| Deuda ≤2 días | Métrica global sqale_index ≤ 960 minutos si jornada Sonar es 8 horas |
| Complejidad ciclomática <50 | Documentar unidad de medición de la rúbrica; conservar métrica global y por método, no confundirlas |
| Severidad Minor o mejor y 0 críticas | Verificar incidencias abiertas, vulnerabilidades y su severidad; no sustituir por una letra de rating |

No acreditar este ciclo sin resultados reales. Los artefactos estáticos externos de marca y Bootstrap, verificados por el instalador candidato, deben incorporarse o provisionarse con sus hashes antes del despliegue de pruebas; no están presentes en esta copia del código auditado. No almacenar credenciales, datos de estudiantes, respaldos ni informes con identificadores de la institución en este repositorio público.
