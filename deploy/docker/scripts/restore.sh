#!/usr/bin/env bash
set -euo pipefail

# Restore PostgreSQL + private storage volume from a timestamped backup
if [[ $# -ne 1 ]]; then
  echo "Usage: $0 <timestamp, e.g. 20261231T120000Z>" >&2
  exit 2
fi

TS="$1"
BACKUP_DIR="${BACKUP_DIR:-./backups}"
COMPOSE_FILE="${COMPOSE_FILE:-deploy/docker/compose.yaml}"

if [[ ! -f "${BACKUP_DIR}/manifest-${TS}.sha256" ]]; then
  echo "[restore] Manifest not found: ${BACKUP_DIR}/manifest-${TS}.sha256" >&2
  exit 1
fi

echo "[restore] Verifying SHA-256 checksums..."
sha256sum -c "${BACKUP_DIR}/manifest-${TS}.sha256"

echo "[restore] Restoring PostgreSQL database..."
gunzip -c "${BACKUP_DIR}/db-${TS}.sql.gz" | docker compose -f "${COMPOSE_FILE}" exec -T postgres \
  sh -c 'psql -U "$POSTGRES_USER" "$POSTGRES_DB"'

echo "[restore] Restoring private storage..."
docker compose -f "${COMPOSE_FILE}" exec -T app \
  tar -C /var/www/html/storage/app -xzf - < "${BACKUP_DIR}/storage-private-${TS}.tar.gz"

echo "[restore] Running post-restore cache reset..."
docker compose -f "${COMPOSE_FILE}" exec -T app php artisan config:clear
docker compose -f "${COMPOSE_FILE}" exec -T app php artisan permission:cache-reset
echo "[restore] Completed for ${TS}"
