#!/usr/bin/env bash
set -euo pipefail

# BORDERWATCH MySQL 8.4 LTS Backup & Restoration Verification Drill
# Tests actual restoration into an isolated database, not merely backup creation.

CONTAINER="${MYSQL_CONTAINER:-borderwatch-mysql}"
SOURCE_DB="${MYSQL_DATABASE:-borderwatch}"
VERIFY_DB="${MYSQL_VERIFY_DB:-borderwatch_restore_verify}"
ROOT_PASS="${MYSQL_ROOT_PASSWORD:-dev_only_root_change_me}"
BACKUP_DIR="${BACKUP_DIR:-/tmp/borderwatch-backup-drill}"

mkdir -p "$BACKUP_DIR"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
DUMP_FILE="${BACKUP_DIR}/${SOURCE_DB}_${STAMP}.sql.gz"

echo "[1/5] Creating logical consistent MySQL 8.4 dump of '${SOURCE_DB}'..."
docker exec "$CONTAINER" mysqldump \
  -u root "-p${ROOT_PASS}" \
  --single-transaction \
  --routines \
  --triggers \
  --hex-blob \
  "$SOURCE_DB" 2>/dev/null | gzip -c > "$DUMP_FILE"

DUMP_SHA256="$(sha256sum "$DUMP_FILE" | awk '{print $1}')"
DUMP_SIZE="$(stat -c%s "$DUMP_FILE")"
echo "      Dump created: ${DUMP_FILE} (${DUMP_SIZE} bytes, SHA-256: ${DUMP_SHA256})"

echo "[2/5] Creating isolated verification database '${VERIFY_DB}'..."
docker exec "$CONTAINER" mysql -u root "-p${ROOT_PASS}" -e \
  "DROP DATABASE IF EXISTS \`${VERIFY_DB}\`; CREATE DATABASE \`${VERIFY_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>/dev/null

echo "[3/5] Restoring dump into '${VERIFY_DB}'..."
gunzip -c "$DUMP_FILE" | docker exec -i "$CONTAINER" mysql -u root "-p${ROOT_PASS}" "$VERIFY_DB" 2>/dev/null

echo "[4/5] Verifying table count parity and Spatial SRID 4326 integrity..."
SRC_TABLES="$(docker exec "$CONTAINER" mysql -u root "-p${ROOT_PASS}" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${SOURCE_DB}';" 2>/dev/null)"
DST_TABLES="$(docker exec "$CONTAINER" mysql -u root "-p${ROOT_PASS}" -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${VERIFY_DB}';" 2>/dev/null)"

if [ "$SRC_TABLES" != "$DST_TABLES" ] || [ "$SRC_TABLES" -eq 0 ]; then
  echo "FAIL: Table count mismatch (source=${SRC_TABLES}, restored=${DST_TABLES})" >&2
  exit 1
fi

SPATIAL_COL="$(docker exec "$CONTAINER" mysql -u root "-p${ROOT_PASS}" -N -e "SELECT SRS_ID FROM information_schema.ST_GEOMETRY_COLUMNS WHERE TABLE_SCHEMA='${VERIFY_DB}' AND TABLE_NAME='incident_locations' AND COLUMN_NAME='coordinates';" 2>/dev/null)"
if [ "$SPATIAL_COL" != "4326" ]; then
  echo "FAIL: Restored spatial column SRID expected 4326, got '${SPATIAL_COL}'" >&2
  exit 1
fi

echo "[5/5] Cleaning up temporary verification database '${VERIFY_DB}'..."
docker exec "$CONTAINER" mysql -u root "-p${ROOT_PASS}" -e "DROP DATABASE IF EXISTS \`${VERIFY_DB}\`;" 2>/dev/null

echo "PASS: Backup and restoration verified (tables=${DST_TABLES}, spatial_srid=${SPATIAL_COL}, dump_sha256=${DUMP_SHA256})"
