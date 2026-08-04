# Instalación en hosting compartido

## Requisitos

- PHP 8.3 o 8.4.
- MariaDB 10.11+ o MySQL 8.
- Extensiones: mbstring, intl, pdo_mysql, zip, fileinfo, gd.
- DocumentRoot apuntando a `public/`, cuando el proveedor lo permita.

## Sin cambio de DocumentRoot

1. Suba el proyecto a `/public_html/ciencias`.
2. Mantenga `.env` y `vendor` fuera de `public`.
3. Acceda a `/ciencias/public`.
4. Use el `.htaccess` incluido.
5. Permisos:
   - carpetas 755;
   - archivos 644;
   - `var/` 775 si el hosting lo requiere.

## Limitaciones

El perfil de hosting no ejecuta Kubernetes. Kubernetes se usa en el despliegue
VPS/nube exigido por la rúbrica. Ambos perfiles utilizan el mismo artefacto.
