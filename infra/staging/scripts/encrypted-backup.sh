#!/usr/bin/env bash
# ==============================================================================
# BORDERWATCH Staging — Automated Encrypted Backup Script (MySQL 8.4 + Evidence)
# ==============================================================================
# Creates a consistent logical MySQL 8.4 LTS dump and private evidence archive,
# encrypts both with AES-256-CBC (PBKDF2) using a root/borderwatch-only 0600
# keyfile, records SHA-256 checksums, and prunes archives older than retention.
#
# Required environment variables (or set in /etc/borderwatch/backup.env 0600):
#   DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, MYSQL_PWD
#   EVIDENCE_DIR           (default: /opt/borderwatch/backend/storage/app/private)
#   BACKUP_ROOT            (default: /var/backups/borderwatch)
#   BACKUP_KEYFILE         (default: /etc/borderwatch/backup.key, chmod 0600)
#   RETENTION_DAYS         (default: 30)
# ==============================================================================
set -euo pipefail

umask 077

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:-borderwatch_staging}"
DB_USERNAME="${DB_USERNAME:?DB_USERNAME must be set}"
: "${MYSQL_PWD:?MYSQL_PWD must be set via environment or 0600 env file}"

EVIDENCE_DIR="${EVIDENCE_DIR:-/opt/borderwatch/backend/storage/app/private}"
BACKUP_ROOT="${BACKUP_ROOT:-/var/backups/borderwatch}"
BACKUP_KEYFILE="${BACKUP_KEYFILE:-/etc/borderwatch/backup.key}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"

if [[ ! -f "${BACKUP_KEYFILE}" ]]; then
  echo "ERROR: Encryption keyfile not found: ${BACKUP_KEYFILE}" >&2
  exit 1
fi

KEY_PERMS="$(stat -c '%a' "${BACKUP_KEYFILE}")"
if [[ "${KEY_PERMS}" != "600" && "${KEY_PERMS}" != "400" ]]; then
  echo "ERROR: ${BACKUP_KEYFILE} permissions must be 600 or 400 (got ${KEY_PERMS})" >&2
  exit 1
fi

TS="$(date -u +%Y%m%dT%H%M%SZ)"
OUT_DIR="${BACKUP_ROOT}/${TS}"
mkdir -p "${OUT_DIR}"

DB_ARCHIVE="${OUT_DIR}/mysql_${DB_DATABASE}_${TS}.sql.gz.enc"
EV_ARCHIVE="${OUT_DIR}/evidence_${TS}.tar.gz.enc"
MANIFEST="${OUT_DIR}/SHA256SUMS"

DOCKER_MYSQL_CONTAINER="${DOCKER_MYSQL_CONTAINER:-borderwatch-mysql}"

echo "[1/3] Dumping and encrypting MySQL 8.4 database '${DB_DATABASE}'..."
if command -v mysqldump >/dev/null 2>&1; then
  mysqldump \
    --host="${DB_HOST}" \
    --port="${DB_PORT}" \
    --user="${DB_USERNAME}" \
    --single-transaction \
    --no-tablespaces \
    --routines \
    --triggers \
    --hex-blob \
    --set-gtid-purged=OFF \
    "${DB_DATABASE}" \
    | gzip -9 \
    | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:${BACKUP_KEYFILE}" -out "${DB_ARCHIVE}"
elif command -v docker >/dev/null 2>&1 && docker ps --format '{{.Names}}' | grep -qx "${DOCKER_MYSQL_CONTAINER}"; then
  docker exec -e MYSQL_PWD="${MYSQL_PWD}" "${DOCKER_MYSQL_CONTAINER}" mysqldump \
    --user="${DB_USERNAME}" \
    --single-transaction \
    --no-tablespaces \
    --routines \
    --triggers \
    --hex-blob \
    --set-gtid-purged=OFF \
    "${DB_DATABASE}" \
    | gzip -9 \
    | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:${BACKUP_KEYFILE}" -out "${DB_ARCHIVE}"
else
  echo "ERROR: Neither host 'mysqldump' nor running Docker container '${DOCKER_MYSQL_CONTAINER}' is available." >&2
  exit 1
fi

echo "[2/3] Archiving and encrypting private evidence storage '${EVIDENCE_DIR}'..."
if [[ -d "${EVIDENCE_DIR}" ]]; then
  tar -C "${EVIDENCE_DIR}" -czf - . \
    | openssl enc -aes-256-cbc -pbkdf2 -iter 200000 -salt -pass "file:${BACKUP_KEYFILE}" -out "${EV_ARCHIVE}"
else
  echo "WARN: Evidence directory '${EVIDENCE_DIR}' does not exist; skipping evidence archive." >&2
fi

echo "[3/3] Writing SHA-256 manifest and pruning backups older than ${RETENTION_DAYS} days..."
(
  cd "${OUT_DIR}"
  sha256sum ./*.enc > "${MANIFEST}"
)

find "${BACKUP_ROOT}" -mindepth 1 -maxdepth 1 -type d -mtime "+${RETENTION_DAYS}" -exec rm -rf {} +

echo "PASS: Encrypted backup completed at ${OUT_DIR}"
