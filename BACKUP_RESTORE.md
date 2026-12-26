# Panduan Backup & Restore (VPS Ubuntu + aaPanel + Docker)

Dokumen ini menjelaskan cara memasang script backup otomatis (`scripts/backup-vps.sh`), menghubungkan penyimpanan cloud dengan `rclone`, serta prosedur *restore* database PostgreSQL dan file storage jika terjadi kerusakan server.

---

## 1. Persiapan Script Backup di VPS

Pastikan script memiliki izin eksekusi:

```bash
chmod +x /www/wwwroot/app-gunajaya-inventory/scripts/backup-vps.sh
```

Uji coba jalankan secara manual terlebih dahulu:

```bash
bash /www/wwwroot/app-gunajaya-inventory/scripts/backup-vps.sh
```

Hasil backup akan tersimpan di `/www/backup/gunajaya-inventory/` dengan format:
- `db_YYYYMMDD_HHMMSS.sql.gz`
- `storage_YYYYMMDD_HHMMSS.tar.gz`

File backup lokal yang lebih tua dari **14 hari** akan dihapus otomatis.

---

## 2. Memasang Cron Job di aaPanel

1. Buka dashboard **aaPanel** -> menu **Cron**.
2. Pilih **Task Type**: `Shell Script`.
3. **Name**: `Backup Gunajaya Inventory`.
4. **Execute Cycle**: `Every Day` pada jam `02:00` WIB (pastikan timezone VPS/aaPanel sudah disetel ke `Asia/Jakarta` / WIB; script `backup-vps.sh` juga sudah memaksa `TZ="Asia/Jakarta"`).
5. **Script Content**:
   ```bash
   /bin/bash /www/wwwroot/app-gunajaya-inventory/scripts/backup-vps.sh
   ```
6. Klik **Add Task** dan uji dengan tombol **Execute** untuk memastikan log berjalan tanpa error.

---

## 3. Menghubungkan `rclone` ke Google Drive (Opsional)

Untuk keamanan ekstra (*off-site backup*), Anda dapat mengunggah hasil backup ke Google Drive atau Cloudflare R2:

1. **Install rclone di VPS Ubuntu**:
   ```bash
   curl https://rclone.org/install.sh | sudo bash
   ```
2. **Konfigurasi remote Google Drive**:
   ```bash
   rclone config
   ```
   - Pilih `n` (New remote), beri nama `gdrive`.
   - Pilih tipe storage `drive` (Google Drive).
   - Ikuti instruksi autentikasi OAuth (jika VPS headless, gunakan `rclone authorize "drive"` di komputer lokal lalu tempel token-nya).
3. **Aktifkan sinkronisasi di `scripts/backup-vps.sh`**:
   Buka komentar (`#`) pada bagian `# 4. Opsional: Sinkronisasi ke Cloud Storage` di `scripts/backup-vps.sh`.

---

## 4. Prosedur Restore Database & Storage

### A. Restore Database PostgreSQL (`.sql.gz`)

> **Perhatian:** Proses ini akan menimpa data pada database target. Pastikan aplikasi dalam mode maintenance (`php artisan down`) jika diperlukan.

1. Masuk ke direktori proyek:
   ```bash
   cd /www/wwwroot/app-gunajaya-inventory
   ```
2. (Opsional) Hentikan sementara worker queue & scheduler agar tidak ada tulis data saat restore:
   ```bash
   docker compose stop queue scheduler
   ```
3. Restore file `.sql.gz` ke container PostgreSQL (`gunajaya-postgres`):
   ```bash
   gunzip -c /www/backup/gunajaya-inventory/db_YYYYMMDD_HHMMSS.sql.gz | docker exec -i gunajaya-postgres psql -U gunajaya -d gunajaya_inventory
   ```
4. Jalankan kembali container:
   ```bash
   docker compose start queue scheduler
   ```

### B. Restore File Storage (`storage/app/public`)

```bash
tar -xzf /www/backup/gunajaya-inventory/storage_YYYYMMDD_HHMMSS.tar.gz -C /www/wwwroot/app-gunajaya-inventory/storage/app/
```

Pastikan permission folder tetap sesuai untuk web server/container:

```bash
chown -R www:www /www/wwwroot/app-gunajaya-inventory/storage/app/public
```
