# PRICA — Política de seguridad y publicación

**Estado:** política propuesta, aplicación pendiente de aprobación y configuración efectiva.

## Control de repositorio

- Proteger `main` contra force-push y eliminación, exigir PR, revisión y verificaciones de CI y SonarCloud cuando estén disponibles.
- Aplicar mínimo privilegio a `GITHUB_TOKEN` (lectura de contenido por defecto). Elevar permisos solo en el job que los requiera.
- No almacenar ni publicar secretos, claves, datos personales o volcados de base de datos. Secretos en almacenes protegidos y rotación ante exposición.
- Analizar dependencias (Composer audit), vulnerabilidades (SAST/SCA), secretos y dependencias de GitHub Actions.
- Fijar acciones de terceros a SHA revisado cuando corresponda y actualizar mediante procesos controlados.
- Restringir las credenciales y aprobaciones de despliegue a entornos.
- Revisar permisos de colaboradores, visibilidad pública y protección de datos antes de sincronizar un árbol local.
- No fusionar código sin resolver fallos bloqueantes ni excepcionar el Quality Gate sin justificación revisada.

## SonarCloud

Verificar organización y clave reales antes de introducir `sonar.organization`; nunca inventarlas. Configurar un secreto `SONAR_TOKEN` exclusivamente en GitHub (no en archivos). Integrar análisis sobre PR y rama principal tras confirmar el proyecto y los permisos. Medir y reportar cobertura ≥50 %, deuda ≤2 días, complejidad <50 y política de severidad sin vulnerabilidades críticas.

## Integración con infraestructura como código

Docker/Compose para desarrollo; Kubernetes/Minikube para ensayos locales y manifiestos revisados para VPS de pruebas. En CI nunca conectar a la base institucional: usar servicios temporales, datos sintéticos y cuentas de menor privilegio. Prohibidas migraciones automáticas al entorno mantenido durante preflight.

## Trazabilidad

Cada entrega enlaza requisito → issue → commit → PR → pruebas → escaneo → decisión de liberación. Mantener artefactos JUnit/Clover, reporte de vulnerabilidades, manifiestos de despliegue y evidencia de rollback.
