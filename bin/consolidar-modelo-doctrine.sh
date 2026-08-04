#!/usr/bin/env bash

set -Eeuo pipefail

ORIGEN="var/auditoria/modelo-doctrine"
DESTINO="${ORIGEN}/MODELO_COMPLETO.txt"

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

: > "${DESTINO}"

for tabla in "${TABLAS[@]}"; do
  {
    echo
    echo "============================================================"
    echo "TABLA: ${tabla}"
    echo "============================================================"

    echo
    echo "----- CREATE TABLE -----"
    cat "${ORIGEN}/${tabla}.create-table.txt"

    echo
    echo "----- COLUMNAS -----"
    cat "${ORIGEN}/${tabla}.columnas.txt"

    echo
    echo "----- ÍNDICES -----"
    cat "${ORIGEN}/${tabla}.indices.txt"

    echo
    echo "----- RELACIONES -----"
    cat "${ORIGEN}/${tabla}.relaciones.txt"
  } >> "${DESTINO}"
done

echo "CORRECTO: ${DESTINO}"
