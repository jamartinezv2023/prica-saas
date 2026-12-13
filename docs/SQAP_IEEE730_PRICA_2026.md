# PRICA: plan de aseguramiento de calidad del software (SQAP)

Documento de trabajo alineado con las practicas de IEEE 730. **No es una certificacion IEEE 730** ni sustituye la rubrica institucional completa.

## 1. Alcance y estado
- Alcance inmediato: codigo versionado en GitHub, integracion continua, pruebas automatizadas, trazabilidad, analisis estatico, SonarCloud y construccion Docker.
- Sistema local: las funcionalidades vistas en el piloto de diciembre no aparecen en la rama remota main en la fecha de esta revision. Requieren reconciliacion selectiva, nunca un `git push --force`.
- Responsable de aprobacion: mantenedor del repositorio. No promover a produccion sin revision y criterios de salida.

## 2. Objetivos cuantitativos de la rubrica
| Dimension | Umbral | Evidencia requerida |
|---|---|---|
| Estilo | 0 diferencias | PHP-CS-Fixer en CI |
| Analisis estatico | 0 errores a nivel 8 | PHPStan en CI |
| Pruebas | 0 fallos y 0 errores | PHPUnit JUnit |
| Cobertura global | >= 50 % | Clover importado a SonarCloud |
| Cobertura Domain/Application | >= 70 % | Informe segmentado verificable |
| Mantenibilidad | Deuda <= 2 dias | SonarCloud |
| Complejidad | Metodo < 15; clase < 50 | Analisis por metodo y clase |
| Duplicacion | < 3 % | SonarCloud |
| Seguridad | 0 vulnerabilidades criticas y altas | SonarCloud y dependencia auditada |
| Despliegue | Artefacto reproducible y prueba en destino | Digest de imagen, deployment y smoke test |

La evidencia de un archivo de configuracion no constituye cumplimiento de su resultado.

## 3. Piramide de Cohn
- Base: pruebas unitarias puras de Domain y Application, ejecutadas en cada PR. Objetivo: mayoria de casos.
- Medio: integracion Doctrine/MariaDB, autorizacion por contexto, tenant, persistencia, adjuntos y sincronizacion. Base aislada y efimera.
- Cima: pocas pruebas end-to-end de los caminos criticos: incorporacion docente, planeacion, seguimiento, PIAR y evidencias.
- Cada cambio funcional debe aportar prueba del nivel correspondiente, sin depender exclusivamente de E2E.

## 4. Trazabilidad IEEE 730
Cada requisito `PRICA-REQ-<ID>` debe contener: modulo, riesgo, criterio de aceptacion, prueba `PRICA-TEST-<ID>`, pipeline, evidencia y estado de cumplimiento.
Niveles: NOT_IMPLEMENTED, IMPLEMENTED_UNVERIFIED, VERIFIED_LOCAL, VERIFIED_CI, VERIFIED_DEPLOYED.

## 5. Ciclo de defectos y liberaciones
1. Registrar defecto con reproduccion, impacto, riesgo y enlace al requisito.
2. Corregir en rama pequena e independiente; no mezclar cambios locales y remotos de diferentes etapas.
3. Adjuntar pruebas y evidencia de ejecucion.
4. Quality gates: tests, estilo, PHPStan, Composer audit, SonarCloud, Docker.
5. Revisar Pull Request, realizar merge cuando todos los checks obligatorios esten verdes.
6. Desplegar primero en entorno de pruebas, ejecutar migraciones compatibles y smoke tests.
7. Solo despues de aprobacion promover a produccion con rollback documentado.

## 6. Diagnostico de partida (2026-12-13)
- `main`: `149626093c91a5adf3394095c33b3f4e0c24014b` (2026-10-12).
- Ultimo CI antes de la correccion: 184 tests, 454 assertions, 1 error en HealthControllerTest por mapeo Doctrine `Audit` inexistente. Los otros pasos de Docker quedaron sin ejecutarse.
- SonarCloud segun captura: Gate no calculado, cobertura sin datos, 126 issues, duplicacion 6.3 %, seguridad D.
- Cambios en rama `fix/ci-quality-sonar-20261213`: eliminar mapeo invalido; generar/subir informes JUnit y Clover; escanear SonarCloud si calidad pasa.
- **Pendiente:** probar CI nuevo y verificar configuracion del secreto `SONAR_TOKEN`. No declarar PASS anticipadamente.

## 7. Reconciliacion de codigo local con GitHub
En la maquina local, antes de cualquier push:
```powershell
git -C C:\prica_saas_2026 status --short --branch
git -C C:\prica_saas_2026 remote -v
git -C C:\prica_saas_2026 log -1 --format="%H %ci %s"
git -C C:\prica_saas_2026 fetch origin --prune
git -C C:\prica_saas_2026 rev-parse origin/main
```
Si la aplicacion funcional reside en otra ruta, realizar lo mismo en ese arbol. No realizar `git add -A`, `git clean`, `git reset --hard` ni sobrescribir codigo del laboratorio sin una comparacion y respaldo. El repositorio remoto debe reconciliarse con el arbol funcional completo, sus migraciones y sus pruebas antes de prometer despliegue.
