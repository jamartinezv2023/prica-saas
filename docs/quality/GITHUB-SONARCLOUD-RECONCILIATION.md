# PRICA — Reconciliación GitHub y SonarCloud

**Estado: pendiente de sincronización del trabajo local.**

- Repositorio GitHub verificado: `jamartinezv2023/saas_2006`. Nombre objetivo recomendado: `jamartinezv2023/prica-saas` (el renombrado requiere procedimiento de administración separado).
- Rama remota: `main`; punto de partida de esta propuesta `7fe14bc9fe0542b1eb3406035291a1e551a79805`.
- Rama local observada: `feat/ciclo-n7-sync-transport-boundary`, HEAD `f0b8190a5d0bae7d27b625533f4194658142ddaa`, con muchos archivos modificados y no rastreados.
- No ejecutar `git add .`, `git reset --hard`, `git clean -fd`, migraciones ni un push forzado.
- Auditar cada archivo local y clasificarlo como código fuente, prueba, documentación, artefacto temporal, copia de seguridad o dato sensible antes de publicar.
- SonarCloud remoto: `sonar.projectKey=prica-saas`, pero organización, propiedad del proyecto, token de GitHub y estado del Quality Gate no acreditados.
- Última ejecución remota conocida: GitHub Actions run 31861312396 (2026-08-15), job quality falló en PHPUnit; job container omitido.
- `composer.json` remoto describe demasiado estrechamente el producto como gestión ambiental; reconciliar su versión local antes de corregirlo en un PR.
- Reconciliar README, OpenAPI, composer, seguridad, CI, Docker/Kubernetes, tests y SonarCloud contra código y pruebas reales.
- Renombrar el repositorio no debe mezclar ni promover cambios funcionales; luego actualizar el remoto local, referencias CI, URLs, webhooks e integraciones.
- Antes de cerrar sincronización: confirmar SHA remoto, CI verde, Quality Gate aprobado, PR revisado y enlace a despliegue de pruebas.

Esta rama contiene especificaciones y criterios, **no cambios de implementación, migraciones, configuración de repositorio ni aprobación de despliegue**.
