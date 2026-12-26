#!/usr/bin/env bash
set -euo pipefail
export TZ="Asia/Jakarta"

# ==============================================================================
# Script Backup Otomatis Gunajaya Inventory (aaPanel + Docker)
# - Dump PostgreSQL dari container Docker -> .sql.gz
# - Backup terkompresi storage/app/public -> .tar.gz
# - Retensi lokal 14 hari
# - Opsional: Sinkronisasi ke Google Drive / Cloudflare R2 via rclone
# ==============================================================================

# Konfigurasi (sesuaikan dengan environment VPS Anda)
PROJECT_DIR="${PROJECT_DIR:-/www/wwwroot/app-gunajaya-inventory}"
BACKUP_DIR="${BACKUP_DIR:-/www/backup/gunajaya-inventory}"
CONTAINER_NAME="${CONTAINER_NAME:-gunajaya-postgres}"
DB_NAME="${DB_DATABASE:-gunajaya_inventory}"
DB_USER="${DB_USERNAME:-gunajaya}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"

TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
DB_BACKUP_FILE="${BACKUP_DIR}/db_${TIMESTAMP}.sql.gz"
STORAGE_BACKUP_FILE="${BACKUP_DIR}/storage_${TIMESTAMP}.tar.gz"

mkdir -p "${BACKUP_DIR}"

echo "[$(date '+%Y-%m-%d %H:%M:%S')] Memulai backup Gunajaya Inventory..."

# 1. Dump database PostgreSQL dari container Docker dan kompres langsung
echo "-> Dumping database PostgreSQL (${DB_NAME})..."
docker exec "${CONTAINER_NAME}" pg_dump -U "${DB_USER}" -d "${DB_NAME}" --no-owner --no-acl | gzip > "${DB_BACKUP_FILE}"

# 2. Backup terkompresi folder storage/app/public (foto produk, bukti retur)
PUBLIC_STORAGE="${PROJECT_DIR}/storage/app/public"
if [ -d "${PUBLIC_STORAGE}" ]; then
    echo "-> Mengarsipkan storage/app/public..."
    tar -czf "${STORAGE_BACKUP_FILE}" -C "${PROJECT_DIR}/storage/app" public
else
    echo "-> Peringatan: ${PUBLIC_STORAGE} tidak ditemukan, melewati backup storage."
fi

# 3. Retensi otomatis: hapus file backup lokal lebih tua dari 14 hari
echo "-> Menghapus backup lokal lebih tua dari ${RETENTION_DAYS} hari..."
find "${BACKUP_DIR}" -type f \( -name "db_*.sql.gz" -o -name "storage_*.tar.gz" \) -mtime "+${RETENTION_DAYS}" -delete

# 4. Opsional: Sinkronisasi ke Cloud Storage (Google Drive / Cloudflare R2) menggunakan rclone
# Aktifkan baris di bawah ini setelah Anda mengonfigurasi remote rclone (lihat BACKUP_RESTORE.md).
#
# RCLONE_REMOTE="gdrive:gunajaya-backups"
# echo "-> Mengunggah backup ke ${RCLONE_REMOTE}..."
# rclone copy "${DB_BACKUP_FILE}" "${RCLONE_REMOTE}/db/" --transfers 2
# if [ -f "${STORAGE_BACKUP_FILE}" ]; then
#     rclone copy "${STORAGE_BACKUP_FILE}" "${RCLONE_REMOTE}/storage/" --transfers 2
# fi

echo "[$(date '+%Y-%m-%d %H:%M:%S')] Backup selesai!"
echo "   Database : ${DB_BACKUP_FILE}"
[ -f "${STORAGE_BACKUP_FILE}" ] && echo "   Storage  : ${STORAGE_BACKUP_FILE}"
