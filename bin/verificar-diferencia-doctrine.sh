#!/usr/bin/env bash

set -Eeuo pipefail

SALIDA="var/auditoria/diferencia-doctrine-$(date +%Y%m%d_%H%M%S).sql"

mkdir -p var/auditoria

docker compose exec -T app \
  php bin/console doctrine:schema:update \
  --dump-sql \
  > "${SALIDA}"

echo "Diferencia guardada en: ${SALIDA}"

if grep -nEi \
  'DROP TABLE|DROP COLUMN|TRUNCATE|DELETE FROM' \
  "${SALIDA}"
then
  echo
  echo "ADVERTENCIA: Doctrine propone operaciones destructivas."
  echo "No ejecute schema:update --force."
  exit 2
fi

echo "CORRECTO: no se encontraron operaciones destructivas evidentes."
