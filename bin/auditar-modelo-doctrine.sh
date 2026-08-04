#!/usr/bin/env bash

set -Eeuo pipefail

PROYECTO="${1:-.}"
SALIDA="${PROYECTO}/var/auditoria/modelo-doctrine"
BASE_DATOS="pricacom_udea"

TABLAS=(
  tenant_branding
  institutions
  campuses
  persons
  roles
  permissions
  user_roles
  mfa_recovery_codes
  academic_years
  academic_periods
  subject_areas
  evidence_files
  audit_events
)

mkdir -p "${SALIDA}"

echo "Generando auditoría en: ${SALIDA}"

for tabla in "${TABLAS[@]}"; do
  echo "Auditando tabla: ${tabla}"

  docker compose exec -T db \
    mariadb \
    -uprica \
    -pprica_dev \
    "${BASE_DATOS}" \
    -e "SHOW CREATE TABLE \`${tabla}\`\G" \
    > "${SALIDA}/${tabla}.create-table.txt"

  docker compose exec -T db \
    mariadb \
    -uprica \
    -pprica_dev \
    -e "
      SELECT
        COLUMN_NAME,
        COLUMN_TYPE,
        DATA_TYPE,
        IS_NULLABLE,
        COLUMN_DEFAULT,
        COLUMN_KEY,
        EXTRA,
        CHARACTER_SET_NAME,
        COLLATION_NAME
      FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA='${BASE_DATOS}'
        AND TABLE_NAME='${tabla}'
      ORDER BY ORDINAL_POSITION;
    " \
    > "${SALIDA}/${tabla}.columnas.txt"

  docker compose exec -T db \
    mariadb \
    -uprica \
    -pprica_dev \
    -e "
      SELECT
        INDEX_NAME,
        NON_UNIQUE,
        SEQ_IN_INDEX,
        COLUMN_NAME,
        INDEX_TYPE
      FROM information_schema.STATISTICS
      WHERE TABLE_SCHEMA='${BASE_DATOS}'
        AND TABLE_NAME='${tabla}'
      ORDER BY INDEX_NAME, SEQ_IN_INDEX;
    " \
    > "${SALIDA}/${tabla}.indices.txt"

  docker compose exec -T db \
    mariadb \
    -uprica \
    -pprica_dev \
    -e "
      SELECT
        CONSTRAINT_NAME,
        COLUMN_NAME,
        REFERENCED_TABLE_NAME,
        REFERENCED_COLUMN_NAME
      FROM information_schema.KEY_COLUMN_USAGE
      WHERE TABLE_SCHEMA='${BASE_DATOS}'
        AND TABLE_NAME='${tabla}'
        AND REFERENCED_TABLE_NAME IS NOT NULL
      ORDER BY CONSTRAINT_NAME, ORDINAL_POSITION;
    " \
    > "${SALIDA}/${tabla}.relaciones.txt"
done

docker compose exec -T app \
  php bin/console doctrine:mapping:info \
  > "${SALIDA}/entidades-doctrine-actuales.txt"

docker compose exec -T app \
  php bin/console doctrine:schema:update --dump-sql \
  > "${SALIDA}/diferencia-doctrine-actual.sql"

docker compose exec -T app \
  php bin/console doctrine:migrations:status \
  > "${SALIDA}/estado-migraciones.txt"

find src \
  -type f \
  -path '*/Infrastructure/Persistence/Doctrine/Entity/*.php' \
  -print \
  | sort \
  > "${SALIDA}/archivos-entidades-actuales.txt"

echo
echo "Auditoría terminada."
echo "Archivos generados:"

find "${SALIDA}" \
  -maxdepth 1 \
  -type f \
  -printf '  - %f\n' \
  | sort
