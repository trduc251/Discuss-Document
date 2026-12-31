#!/usr/bin/env bash
set -euo pipefail

# Backup PostgreSQL + private storage volume into BACKUP_DIR (default: ./backups)
BACKUP_DIR="${BACKUP_DIR:-./backups}"
TS="$(date -u +%Y%m%dT%H%M%SZ)"
COMPOSE_FILE="${COMPOSE_FILE:-deploy/docker/compose.yaml}"
mkdir -p "${BACKUP_DIR}"

echo "[backup] Dumping PostgreSQL database..."
docker compose -f "${COMPOSE_FILE}" exec -T postgres \
  sh -c 'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' | gzip > "${BACKUP_DIR}/db-${TS}.sql.gz"

echo "[backup] Archiving private storage..."
docker compose -f "${COMPOSE_FILE}" exec -T app \
  tar -C /var/www/html/storage/app -czf - private > "${BACKUP_DIR}/storage-private-${TS}.tar.gz"

sha256sum "${BACKUP_DIR}/db-${TS}.sql.gz" "${BACKUP_DIR}/storage-private-${TS}.tar.gz" > "${BACKUP_DIR}/manifest-${TS}.sha256"
echo "[backup] Done: ${BACKUP_DIR}/*-${TS}.*"
