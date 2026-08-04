#!/usr/bin/env bash

set -Eeuo pipefail

NOMBRE="${1:-quality-gate}"
FECHA="$(date +%Y%m%d_%H%M%S)"
SALIDA="var/auditoria/${NOMBRE}-${FECHA}.log"

mkdir -p var/auditoria

echo "Ejecutando Quality Gate..."
echo "Registro: ${SALIDA}"

set -o pipefail

docker compose exec app \
  composer quality 2>&1 |
tee "${SALIDA}"

ESTADO=${PIPESTATUS[0]}

set +o pipefail

echo
printf 'Código del Quality Gate: %s\n' "${ESTADO}"

if [ "${ESTADO}" -ne 0 ]; then
  echo "ERROR: Quality Gate rechazado"
  exit "${ESTADO}"
fi

echo "CORRECTO: Quality Gate aprobado"
