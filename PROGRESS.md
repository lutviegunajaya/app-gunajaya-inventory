# Pelacakan Progres Pembangunan — Aplikasi Inventory & Keuangan

**Acuan:** PRD Versi 2.3 (Bagian 11.1 Fase Rilis & Lampiran A: Layar 1–49)  
**Tech Stack:** Laravel 12 · Inertia.js · React · TypeScript · PostgreSQL · Redis  
**Legenda:** `[ ]` Belum mulai · `[~]` Sedang dikerjakan · `[x]` Selesai & teruji

---

## FASE 1 — MVP (Core Inventory, Order, Gudang, Laba & Audit)

### 1.1 Fondasi, Auth, RBAC & Master Pengaturan
- [~] Setup proyek Laravel 12 + Inertia.js + React + TypeScript + PostgreSQL + Redis + Docker/Nginx (HTTPS) *(Starter Kit, 21 migrasi, 19 model, & seeder tersedia)*
- [x] Desain komponen global: Layout Dashboard responsif per peran (`admin`, `cs`, `gudang`, `operator_iklan`), Breadcrumb (halaman anak menu), `AppModal` pop-up (tanpa breadcrumb), `OfflineBanner`, dan utilitas Format Rupiah/Persen WIB *(Teruji `tsc --noEmit` & `npm run build`)*
- [x] Middleware & Policy 4 peran (`RoleMiddleware`, `EnsurePasswordChanged`, `StoreAccessMiddleware`, `StorePolicy`, `OrderPolicy`, `ProductPolicy`, `AdCostPolicy`) + filter otomatis `user_stores` (`ScopedByStore`) *(Teruji PHPUnit)*
- [x] **Layar 17 — Login:** Username/password, *rate limit* 5x gagal (kunci 15 menit), cek `is_active`, paksa ganti password sementara *(Teruji PHPUnit)*
- [x] **Layar 47 — Ganti Password:** Validasi 8 karakter + huruf/angka + beda dari password lama & username, salah password lama 5x kunci 15 menit, opsi *logout* perangkat lain, tercatat di `audit_logs` tanpa menyimpan password *(Teruji PHPUnit)*
- [x] **Layar 48 — Kondisi Kosong:** 8 pola *empty state* standar *(Komponen `EmptyState` teruji `tsc` & `npm run build`)*
- [x] **Layar 49 — Kondisi Error:** 8 pola *error state* (403, 404, 419, 500 + Correlation ID `E-YYYYMMDD-XXXX`, scan/impor gagal) *(`ErrorState`, `Errors/ErrorPage`, & exception handler di `bootstrap/app.php`)*
- [x] **Layar 18 — Pengguna & Toko (Admin):** CRUD user (4 peran), CRUD toko, penugasan 1 toko = 1 CS & 1 Operator Iklan (tolak ganda), *soft deactivate* *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 13 — Pengaturan Biaya & Parameter (Admin):** Biaya tetap marketplace (1.250), packing (600), platform (22,5%), patokan iklan (11%), patokan retur (9%), target margin (13%), tier grosir, ambang peringatan (33%/22%), salin ke toko lain *(Teruji PHPUnit 12 harga grosir & `npm run build`)*
- [x] **Layar 45 — Kurir & Alias Nama (Admin):** Nama resmi, alias unik lintas kurir (untuk CSV), jadwal jemputan (12.00/16.00), batas siap (1 jam) *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 39 — Pengaturan Printer & Ukuran Cetak (Admin):** Mapping printer default per dokumen & stasiun gudang *(Teruji PHPUnit & `npm run build`)*

### 1.2 Master Produk & Manajemen Stok Dasar
- [x] **Layar 10 — Katalog Produk (Admin/CS/Gudang):** Pencarian nama/SKU/barcode, filter kategori/rak/menipis, harga saran & Tier 2 otomatis, kontrol visibilitas per peran *(Teruji PHPUnit, `tsc --noEmit` & `npm run build`)*
- [x] **Layar 16 — Preview Produk:** Foto besar, tier grosir, riwayat HPP, riwayat penambahan stok, kartu stok *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 24 — Ubah Produk (Admin):** Edit data, HPP (satuan pcs / konversi kemasan), terapkan/abaikan saran HPP dari barang masuk, nonaktifkan produk *(Teruji PHPUnit, `tsc --noEmit` & `npm run build`)*
- [x] **Layar 11 — Stok (Gudang):** Tab Barang Masuk, Stock Opname, Penyesuaian, Pindah Rak, Kartu Stok (scan kamera HP & scanner HID) *(Teruji PHPUnit, `tsc --noEmit` & `npm run build`)*
- [x] **Layar 37 — Barang Masuk (Gudang):** Input nota supplier multi-item, tambah stok fisik, kirim saran HPP (harga terakhir) ke antrean Admin tanpa ubah HPP aktif otomatis *(Teruji PHPUnit, `tsc --noEmit` & `npm run build`)*
- [x] **Layar 33 — Penyesuaian Stok & Pindah Rak (Gudang):** Rusak/hilang/koreksi (alasan wajib, cek stok tersedia >= 0 dengan `lockForUpdate`), pindah rak, mutasi kartu stok & audit log *(Teruji PHPUnit, `tsc --noEmit` & `npm run build`)*

### 1.3 Order CS & Penjualan
- [x] **Layar 1 — Buat Order (CS):** Pilih toko milik sendiri, cek duplikat `no_pesanan`, panel kalkulasi laba *live* (snapshot HPP & parameter), peringatan kuning (<33%) & merah (rugi + alasan wajib), *row-locked* reservasi stok *(Teruji PHPUnit, `tsc --noEmit` & `npm run build`)*
- [x] **Layar 40 — Buat Order dengan Scan (Pop up CS):** Pencarian cepat via scanner HID / kamera HP *(Teruji `tsc --noEmit` & `npm run build`)*
- [x] **Layar 35 — Edit Order (CS):** Hanya sebelum `Proses Packing`; HPP item lama tetap *snapshot*, item baru pakai HPP aktif; alasan edit wajib *(Teruji PHPUnit, `tsc --noEmit` & `npm run build`)*
- [x] **Layar 6 — Bulk Order CSV/XLSX (CS):** 1 impor = 1 toko, auto-detect koma/titik koma, maks 2.000 baris, *all-or-nothing* per `no_pesanan`, opsi isi harga saran, unduh baris gagal + riwayat impor *(Teruji PHPUnit, `tsc --noEmit` & `npm run build`)*
- [x] **Layar 4 — Penjualan (CS & Admin):** Kartu ringkasan (laba pesanan selesai vs sedang dikirim), tab status + `Perlu Dipantau` (>7 hari / lewat sesi), kelompokkan per toko/CS *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 32 — Ubah Status Massal CSV/XLSX (CS):** Per toko, tolak status `Sedang Dikirim` & order luar toko, riwayat impor *(Teruji PHPUnit Queue & `npm run build`)*
- [x] **Layar 22 — Rincian Order (Pop up CS):** Detail item, rincian biaya & laba estimasi, riwayat status paralel *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 28 — Tandai Retur (Pop up CS — Retur Sederhana):** Alasan retur, default penanggung ongkir (per platform), input ongkir penjual (opsional + penanda belum diisi) *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 23 — Order Peringatan (Admin):** Daftar order rugi & margin rendah, filter, tandai ditinjau *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 42 — Rincian Order (Pop up Admin):** Detail order + tindak lanjut tinjauan admin + tombol ke Koreksi Order *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 29 — Koreksi Order (Admin, Breadcrumb):** Buka kunci `Pesanan Selesai`, ubah item/harga pasca-packing, koreksi status & ongkir retur, alasan wajib + pratinjau audit log *(Teruji PHPUnit & `npm run build`)*

### 1.4 Operasional Gudang (Desktop & HP)
- [x] **Layar 2 — Antrean Gudang:** Tab status (`Semua`, `Menunggu Packing`, `Proses Packing`, `Diterima Kurir`), kolom `Produk (ringkas)`, hitung mundur sesi jemputan, *select all* lintas filter *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 3 — Rincian Barang / Picking List (Pop up):** Akumulasi urut rak, tab Per Pesanan, hitung ulang saat dibuka (abaikan order batal), salin WhatsApp, cetak/PDF A4, tombol Mulai Packing massal *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 7 — Packing Desktop (Breadcrumb):** Scan barcode barang (cocokkan SKU & qty, alarm salah barang), input/scan resi, cetak label/slip, Selesai Packing *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 25 — Packing HP:** Tampilan responsif kamera HP (ZXing/HTTPS) untuk scan barang & resi *(Teruji `npm run build`)*
- [x] **Layar 31 — Pratinjau Cetak (Gudang):** Label resi (A6 / 80×100), slip packing (80/58 mm), label barcode produk, Rincian Barang A4 *(Teruji `npm run build`)*
- [x] **Layar 5 — Serah Terima Kurir (Desktop):** Per kurir & sesi, scan beruntun nomor pesanan/resi, validasi status/kurir/resi/duplikat, tombol massal `Tandai Diterima Kurir (n)` (potong stok fisik & ubah status ke `Sedang Dikirim`), cadangan Ketik & Tandai Manual (alasan wajib) *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 21 — Scan Serah Terima (HP):** Mode kamera beruntun + senter + suara/kilat warna (uji Android & iPhone) *(Teruji `npm run build`)*
- [x] **Layar 46 — Riwayat Serah Terima & Pembatalan (Admin):** Filter cara (Scan/Ketik/Manual), ekspor CSV, fitur Batalkan Serah Terima (alasan wajib, kembalikan stok & status) *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 12 — Retur Masuk (Gudang — Retur Sederhana):** Konfirmasi kondisi barang (`Layak jual` -> stok +1, `Tidak layak`, `Tidak sampai` >14 hari), tanpa tampilkan harga jual/laba *(Teruji PHPUnit & `npm run build`)*

### 1.5 Dashboard Dasar & Audit Log (Fase 1)
- [x] **Layar 8 — Dashboard Admin (Dasar):** Omzet bersih, HPP, rincian biaya, laba bersih, margin, peringkat CS & Operator Iklan, perlu perhatian, produk terlaris, nilai persediaan (HPP aktif), ekspor CSV/XLSX *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 14 — Dashboard CS:** Ringkasan hari ini & bulan ini (akumulasi toko milik sendiri), kontribusi laba, tabel per toko, daftar Perlu Tindakan *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 15 — Dashboard Gudang:** Beban kerja per kurir & sesi jemputan, hitung mundur sesi WIB, tugas hari ini (tanpa harga jual/laba) *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 19 — Laporan Toko (CS):** Performa per toko milik CS, rasio retur, rincian alasan retur, rumus profit bersih, penanda ongkir retur belum diisi, ekspor CSV/XLSX *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 20 — Laporan Keuangan & Audit Log (Admin):** Pemisahan laba selesai vs sedang dikirim, per platform, realisasi retur & iklan vs patokan, tabel audit log (before/after), tab retur/serah terima manual/order peringatan, ekspor Excel/CSV *(Teruji PHPUnit & `npm run build`)*

---

## FASE 2 — Iklan Nyata, Retur Lengkap, Opname & Rekonsiliasi

### 2.1 Biaya Iklan Nyata & Operator Iklan
- [x] **Layar 9 — Iklan (Admin & Operator):** Daftar harian per toko, pagu budget, ROAS Real, rekomendasi otomatis (`Scale Up`, `Pertahankan`, `Cut Loss`), peringatan otomatis (rugi 2 hari, CPC >50%, retur >10%, stok <5 hari) *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 43 — Input Manual Spend dengan Tanggal Iklan:** Pilih `tanggal_iklan` terpisah dari `tanggal_input`, pratinjau dampak proporsional omzet, sinkronisasi otomatis ke order tanggal tersebut, defisit murni jika tanpa penjualan *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 36 — Impor CSV Spend (Operator Iklan):** Validasi toko milik operator, timpa dengan konfirmasi, hitung ulang order *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 41 — Rincian Order Tersinkron (Pop up CS):** Tampilkan potongan biaya iklan proporsional & label "spend iklan tgl xx tersinkron" + evaluasi ulang ambang 22% *(Teruji PHPUnit)*
- [x] **Layar 34 — Dashboard Operator Iklan:** Akumulasi toko yang ditugaskan, ROAS Real akumulasi, peringatan otomatis *(Teruji `npm run build`)*
- [x] **Layar 44 — Rekap Toko (Operator Iklan):** Baca-saja, 1 baris per toko (Hari/Minggu/Bulan/Tahun), total HPP & laba bersih tanpa HPP per produk, ekspor CSV/Excel *(Teruji `npm run build`)*
- [x] **Layar 26 — Laporan Mingguan Iklan (Admin):** Rekap 7 hari (Final vs Sementara 20 hari), perbandingan Shopee vs TikTok Shop, pengecekan silang omzet marketplace, unduh CSV/PDF *(Teruji `npm run build`)*
- [ ] Pembaruan **Layar 8 (Dashboard Admin):** Tambah tabel Peringkat Operator Iklan & selisih vs patokan 11%

### 2.2 Retur Lengkap, Stock Opname & Laporan Lanjutan
- [x] **Layar 38 — Retur Lengkap (Gudang):** Pemeriksaan per item (sebagian layak/tidak layak), unggah bukti foto/video wajib untuk barang tidak layak, simpan draf *(Teruji PHPUnit & `npm run build`)*
- [x] **Layar 30 — Laporan Retur (Admin):** Per alasan retur, per toko (rincian HPP, packing, ongkir), metrik ketelitian packing (salah kirim & kurang), ekspor CSV *(Teruji PHPUnit & `npm run build`)*
- [ ] **Layar 11 (Tab Stock Opname Lengkap):** Sesi opname per rak, input fisik vs sistem, selisih wajib alasan, mutasi massal ke kartu stok & audit log
- [ ] **Layar 20 (Pembaruan Audit & Laporan):** Tambah bagian Realisasi Retur vs Patokan 9% & ekspor Excel lengkap

### 2.3 Rekonsiliasi Pencairan Dana
- [x] **Layar 27 — Rekonsiliasi Pencairan Dana (Admin):** Unggah CSV/XLSX laporan penghasilan Shopee/TikTok Shop, pencocokan otomatis (Cocok, Selisih, Ditahan Retur, Tidak ada di aplikasi), ekspor selisih CSV *(Teruji PHPUnit & `npm run build`)*

---

## FASE 3 — Backlog (Pasca-Fase 2)
- [ ] Bundle produk (1 SKU paket memotong multi-SKU komponen)
- [ ] Notifikasi *in-app* (*real-time* via Laravel Reverb / WebSockets)
- [ ] Target penjualan & komisi CS
- [ ] Dukungan multi-gudang (pemindahan stok antar gudang)