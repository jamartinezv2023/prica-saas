# PRICA — Reconciliación GitHub, SonarCloud y producto funcional

**Actualizado:** 2026-12-14. **Estado:** CI del Pull Request #3 acreditada en su alcance; reconciliación del producto local **pendiente**. Documento de evidencia y control, no autorización de despliegue ni certificación IEEE 730.

## Fuentes y referencias verificadas

- Repositorio vigente: [jamartinezv2023/prica-saas](https://github.com/jamartinezv2023/prica-saas). La referencia histórica a `saas_2006` no describe el nombre actual.
- `main` permanece como base del [Pull Request #3](https://github.com/jamartinezv2023/prica-saas/pull/3), actualmente **draft**. Rama del PR: `fix/ci-quality-sonar-20261213`; HEAD verificado: `d43424a28e118aa14c651c6b38764aa584072f74`.
- Última ejecución de CI consultada: [GitHub Actions #15, run 49305146205](https://github.com/jamartinezv2023/prica-saas/actions/runs/49305146205), evento `pull_request`, commit `d43424a`, **success**; sus cuatro trabajos incluyen calidad, integración MariaDB/Testcontainers, análisis SonarCloud y construcción Docker. Los resultados se refieren al commit y al código analizado, no a todo el desarrollo local.
- Proyecto SonarQube Cloud/SonarCloud: [jamartinezv2023_prica-saas](https://sonarcloud.io/project/overview?id=jamartinezv2023_prica-saas). El Quality Gate **PASSED del PR #3** no debe confundirse con el Overview de la rama principal, que en la captura aportada muestra **Not computed**, cobertura sin datos, 126 incidencias, duplicación global de 6,3 % y calificación de seguridad D. No atribuir esas métricas a la rama del PR sin verificar su ámbito y fecha.
- El token de análisis se administra como secreto de GitHub Actions `SONAR_TOKEN`: nunca registrar ni reproducir su valor. La autenticación y ejecución del escáner quedaron verificadas mediante CI, no mediante lectura del secreto.

## Estado técnico y límites de la evidencia

| Control | Evidencia | Resultado y alcance |
|---|---|---|
| Calidad automatizada | Workflow CI del run #15 | PASS para el SHA del PR |
| PHPUnit | Logs/reportes de CI del run #15 | 192 unitarias, 3 funcionales HTTP; 205 pruebas al incluir las 10 de integración, según informes de ejecución revisados |
| Cobertura exclusivamente unitaria | Reporte Clover y control de CI | 75,28 % de sentencias **en el `src` incluido en esa rama**; no es cobertura del producto local aún no integrado |
| Integración MariaDB | Trabajo Testcontainers del run #15 | 10 pruebas y 94 aserciones satisfactorias en los escenarios ejecutados |
| Auditoría Composer | Trabajo de calidad del run #15 | Sin avisos de dependencias conocidos en el lock analizado; no acredita ausencia de vulnerabilidades propias |
| SonarCloud | Análisis del PR #3 | Quality Gate PASSED en condiciones aplicables a código nuevo; NO demuestra cumplimiento de toda la rúbrica |
| Docker | Trabajo `container` | Construcción satisfactoria; **no acredita despliegue** |
| Kubernetes, VPS, E2E pedagógico | Sin evidencia suficiente en esta actualización | Pendiente |
| Métricas globales: deuda, complejidad, severidad, vulnerabilidades | Overview antiguo y sin comprobación completa | Pendiente de acreditación |
| Acciones GitHub con aviso Node.js 20 | Anotaciones de Actions | Revisión y actualización controlada pendiente; no alterar controles para ocultar avisos |

## Reconciliación local → remoto: obligación de seguridad

El material recuperado anteriormente de dos entornos de Windows se reportó como **752 archivos**, con diferencias de versiones de controladores, plantillas, entidades, migraciones y configuración. Esos datos son un inventario de recuperación, **no código ya incorporado a GitHub**. Antes de clasificar una funcionalidad como implementada, cotejar su fuente, dependencias, pruebas y persistencia.

**Fuentes locales de referencia, no rutas del runner CI:**
- `C:\prica_saas_2026`
- `C:\PRICA_FSIC_02_LAB\data-r1-functional-r1-647c16982c4c4adb9df08a61b6dc8528\application`

**Circuito propuesto con puntos de control:**

1. REC02: inventario y diferencias de los dos snapshots locales frente al HEAD del PR #3; clasificar archivos faltantes, homónimos divergentes, dependencias, migraciones, secretos y riesgos. Evitar introducir datos personales.
2. REC03: integrar selectivamente en **rama independiente basada en el HEAD del PR #3**, no directamente en `main`. Conservar `composer.lock` saneado, CI y las pruebas; resolver diferencias Doctrine y seguridad antes de copiar controladores.
3. REC04: demostrar para gestión docente, planeación, mejora, PIAR, convivencia, evidencia y adjuntos las operaciones CRUD aplicables, autorización contextual, persistencia y recuperación real.
4. REC05: acreditar por institución/rol/asignación el rechazo de acceso cruzado, más escenarios Offline First de desconexión, sincronización e idempotencia, incluyendo conflictos.
5. REC06: ejecutar y conservar JUnit, Clover, MariaDB, análisis estático, auditoría de dependencias, SonarCloud y construcción Docker **para el candidato reconciliado**; cuantificar objetivos de la rúbrica que todavía están sin medir.
6. REC07: ensayar despliegue aislado en navegador y, cuando se autorice, Kubernetes local/VPS de pruebas, verificando reversión y seguridad.
7. REC08: revisión del PR, matrices requisito-prueba-defecto, decisión explícita de aceptación; solo después evaluar fusión con `main` y despliegue.

**Prohibiciones:** no ejecutar `git add .`, `git reset --hard`, `git clean -fd`, `git push --force` ni migraciones contra bases institucionales; nunca publicar `.env`, contraseñas, secretos, backups, datos de estudiantes ni evidencias sensibles.

## Referencia IEEE 730 y criterios de salida

Usar el SQAP [`PRICA-QUALITY-GATES-IEEE730.md`](https://github.com/jamartinezv2023/prica-saas/blob/docs/prica-quality-governance-20261011/docs/quality/PRICA-QUALITY-GATES-IEEE730.md) como propuesta histórica y verificar su vigencia antes de promover. El cumplimiento exige trazabilidad de requisitos → casos → ejecuciones → defectos → SHA → aceptación. Los umbrales de cobertura unitaria ≥50 %, deuda técnica ≤2 días, complejidad ciclomática <50 y severidad exigida por la rúbrica requieren evidencia del **producto reconciliado**. Los objetivos internos (p. ej. cobertura Domain/Application ≥70 % y duplicación <3 %) deben etiquetarse como tales.

**Decisión de liberación, 2026-12-14:** **NO MERGE / NO DEPLOY**. Motivo: el PR #3 todavía no integra todas las funcionalidades locales ni acredita la completitud funcional; el panel global de SonarCloud tampoco confirma los criterios globales. Esta actualización documental no altera el código, las migraciones, las bases de datos ni la configuración CI.
