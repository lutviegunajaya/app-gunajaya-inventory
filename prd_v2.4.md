# PRD Aplikasi Inventory dan Keuangan

**Versi 2.4 · 30 Des 2026 · Lutvie**  
Menggantikan PRD versi 2.3 (18 Des 2026). Menambahkan spesifikasi integrasi API Marketplace (**Shopee & TikTok Shop**) dengan arsitektur **Dual-Mode (Manual/CSV Fallback + API)** tanpa mengubah logika bisnis, snapshot, maupun alur operasional yang sudah berjalan.

> **Catatan membaca dokumen ini**
> * Angka contoh di PRD ini dibuat untuk menjelaskan rumus, bukan data nyata.
> * Nilai persentase dan biaya (`22,5%`, `1.250`, `600`, `11%`, `9%`, `13%`, dan lainnya) hanya nilai awal. Semuanya dibaca dari halaman **Pengaturan**, tidak ditulis mati di program.
> * Dokumen ini **belum** memuat prompt eksekusi Antigravity; perubahan kode/migrasi mengikuti persetujuan terpisah atas PRD ini.

---

## 1. Tujuan, Ruang Lingkup, dan Arsitektur Dual-Mode

Satu input order—baik dari **API Marketplace otomatis**, **unggah CSV/XLSX (mode fallback)**, maupun **input manual CS (mode fallback)**—dipakai untuk tiga hal sekaligus: perintah kerja gudang, pemotongan stok, dan pencatatan penjualan serta laba.

| Aspek | Keputusan |
| :--- | :--- |
| Platform | Shopee dan TikTok Shop (toko lain bisa ditambah Admin) |
| Gudang | 1 gudang |
| Skala target | 7 CS, 35 toko (bertahap), < 1.000 SKU, target 3.000 pesanan/hari (bertahap) |
| Hosting | VPS sendiri (Ubuntu + Native aaPanel, PostgreSQL, Redis, PHP 8.3/8.4) |
| Perangkat gudang | HP atau tablet, scanner barcode, printer label |
| Di luar lingkup | Pembayaran online langsung, pajak |

### Prinsip Dual-Mode (Tanpa Bentrok Transisi)
* **Mode API Aktif (per toko):** Order, status, resi, dan label masuk otomatis lewat Webhook/API. Upload order massal/manual CS **dikunci/disembunyikan** untuk toko tersebut agar tidak terjadi input ganda. CS fokus memproses pesanan, memantau kiriman, dan *follow-up* kurir/ekspedisi pada retur agar barang benar-benar kembali.
* **Mode Fallback (Manual / CSV / XLSX):** Dipakai selama masa pengajuan/review API, saat *downtime*/token bermasalah, atau bila Admin mengaktifkan mode darurat per toko.
* **Arah Sinkronisasi API:** Fokus pada **webhook/pull masuk + unduh label/resi** (tidak memaksa aksi *push-back* status yang berisiko memicu *double-trigger* proses gudang).

---

## 2. Peran dan Hak Akses (RBAC)

Empat peran: **Admin**, **CS**, **Tim Gudang**, dan **Operator Iklan**. Satu CS dapat memegang banyak toko; satu toko hanya dipegang satu CS dan satu Operator Iklan.

| Kemampuan | Admin | CS | Tim Gudang | Operator Iklan |
| :--- | :---: | :---: | :---: | :---: |
| Kelola pengguna, toko, parameter biaya & mode API | Ya | Tidak | Tidak | Tidak |
| Lihat katalog, stok, rak | Ya | Ya | Ya | Tidak |
| Lihat HPP per produk | Ya | Ya | Ya | Tidak |
| Ubah HPP, tier grosir, data produk | Ya | Tidak | Tidak | Tidak |
| Buat order manual / bulk CSV | Ya | Hanya saat mode fallback | Tidak | Tidak |
| Batalkan order | Ya | Miliknya, sebelum dipacking | Tidak | Tidak |
| Lihat harga jual & laba per order | Semua toko | Toko miliknya | Tidak (default) | Tidak |
| Antrean order, Rincian Barang, packing, resi | Ya | Lihat status saja | Ya | Tidak |
| Barang masuk, stock opname, penyesuaian stok | Ya | Tidak | Ya | Tidak |
| Laporan keuangan global & audit log | Ya | Tidak | Tidak | Tidak |
| Input biaya iklan nyata (dengan Tanggal iklan) | Ya | Hanya lihat toko miliknya | Tidak | Ya (toko ditugaskan) |
| Rekap Toko (baca saja) | Ya | Laporan toko miliknya | Tidak | Ya (toko ditugaskan) |
| Kelola token API / Re-authorize / Manual Sync | Ya | Tidak | Tidak | Tidak |
| Follow-up retur / RTS & pantau kiriman | Ya | Ya (toko miliknya) | Konfirmasi fisik saja | Tidak |

Aturan keamanan akses:
* Filter data dan otorisasi wajib di server (bukan sekadar menyembunyikan UI).
* Ganti password mandiri tersedia untuk semua peran; perubahan dicatat di audit log tanpa menyimpan password.
* Setiap petugas gudang memakai akun sendiri agar scan, packing, dan serah terima kurir tercatat per petugas.

---

## 3. Aturan Harga Jual, Laba, dan Rekonsiliasi API

### 3.1 Sumber Kebenaran (Source of Truth)
* **Laba Analitik Order & Laporan Operasional (Sumber Kebenaran Utama):** Tetap memakai logika internal aplikasi (snapshot HPP, biaya tetap marketplace, biaya packing, potongan platform, dan alokasi iklan proporsional per tanggal iklan).
* **Data Escrow / Pencairan API (Pembanding & Rekonsiliasi):** Angka pencairan/potongan akhir dari marketplace disimpan di kolom terpisah untuk rekonsiliasi saldo/payout dan menampilkan **indikator selisih** bila berbeda signifikan dari estimasi internal. Perubahan biaya marketplace tidak boleh menimpa laporan periode lama yang sudah ditutup.

### 3.2 Harga Jual Saran & Tier Grosir
* Harga saran = `(HPP + biaya tetap) ÷ (1 − platform − patokan iklan − patokan retur − target margin)` (dibulatkan sesuai aturan di Pengaturan).
* Patokan iklan (`11%`) dan patokan retur (`9%`) hanya dipakai untuk harga saran, laporan, dan ambang peringatan—tidak dipotong langsung dari laba per order.
* Tier grosir (awal batas HPP `Rp2.000`, Tier 2 disarankan minimal 3 pcs) dibaca dari Pengaturan.

### 3.3 Laba Aktual per Order & Ambang Peringatan
* `Laba order = Total jual − Σ(HPP × qty) − Potongan platform − Biaya tetap marketplace − Biaya packing − Potongan biaya iklan (bila spend tersinkron) − Kerugian retur (bila retur)`.
* Potongan biaya iklan dibagi proporsional omzet toko pada **Tanggal iklan** (hari terjadinya spend).
* Ambang peringatan margin dihitung dari parameter (`33%` sebelum spend tersinkron; `22%` setelah spend tersinkron, nilai awal). Laba negatif wajib menyertakan alasan.

### 3.4 Snapshot Parameter & HPP
* Setiap order menyimpan snapshot HPP dan parameter saat dibuat.
* Saat order diedit/dikoreksi: item lama mempertahankan snapshot HPP lama; item baru memakai HPP aktif saat itu; item terhapus tercatat di audit log.

---

## 4. Master Produk & Manajemen Stok

* Varian (warna, ukuran) dibuat sebagai SKU terpisah; seluruh stok dan HPP memakai satuan `pcs`.
* Kebijakan HPP barang masuk: harga terakhir sebagai **saran**; Admin menekan **Terapkan** agar tercatat di riwayat HPP dan audit log.
* Mutasi stok (`stok_fisik`, `stok_dipesan`, `stok_tersedia`) mengikuti status order dan konfirmasi fisik gudang.

---

## 5. Alur Order, Dual-Mode Fallback & Anti-Duplikasi

### 5.1 Mode API (Normal)
* Order masuk otomatis dari Webhook/API per toko (`shop_id` + `order_sn` sebagai kunci unik idempoten).
* CS tidak mengunggah CSV/order manual untuk toko yang sudah aktif API; CS fokus memproses pesanan, memantau status pengiriman, dan *follow-up* retur.

### 5.2 Mode Fallback (Manual & Bulk CSV/XLSX)
* Satu impor hanya untuk **satu toko** yang dipilih di dropdown.
* Satu baris = satu item; baris dengan nomor pesanan sama digabung menjadi satu order utuh.
* Format template backup mengikuti kolom inti ekspor marketplace (dinormalkan ke kolom internal): `no_pesanan`, `sku`, `qty`, `harga_jual`, `nama_penerima`, `kurir`, `no_resi`, `catatan` (mendukung `.csv` koma/titik koma & `.xlsx`, UTF-8, maksimal 2.000 baris).

### 5.3 Aturan Upsert & Field Lock (API vs CSV/Manual)
* Kunci anti-duplikasi: kombinasi unik **`(channel, shop_id, order_sn)`**.
* **Kolom yang boleh diperbarui oleh API/Webhook:** `marketplace_status`, `tracking_no`, `shipping_label_ref`, `ship_by_date`, `escrow_amount_ref`, `raw_webhook_payload_log`.
* **Kolom yang dikunci (tidak boleh ditimpa API maupun CSV ulang):** `cs_id` (penugasan internal), `hpp_snapshot`, `parameter_snapshot`, `admin_correction_notes`, `warehouse_handover_status`, `handover_by_user_id`, `handover_method` (`SCAN`/`MANUAL`), serta `rts_physical_confirmed_at`.

---

## 6. Alur Gudang, Scan Barcode & Serah Terima

* Tab Antrean Gudang: `Semua`, `Menunggu Packing`, `Proses Packing`, `Diterima Kurir`.
* **Rincian Barang (Picking List):** akumulasi per lokasi rak, cetak/PDF, tombol `Mulai Packing`.
* **Packing:** validasi scan barcode SKU & qty, cetak label/slip, isi/scan resi.
* **Serah Terima Kurir:** scan nomor pesanan/resi per sesi jemputan; tombol massal `Tandai Diterima Kurir (n)`; fallback ketik 4 digit terakhir atau manual dengan alasan wajib (muncul di laporan audit Admin). Pembatalan serah terima hanya oleh Admin.

---

## 7. Status Order, Arsip Evaluasi & Retur (RTS)

### 7.1 Arsip `UNPAID` dan `CANCELLED`
* Order `UNPAID` atau `CANCELLED` dari API **tetap disimpan** ke tabel/arsip order sebagai bahan evaluasi tim (rasio batal, performa toko, kampanye).
* Status `UNPAID` dan `CANCELLED` **tidak** memotong `stok_tersedia` maupun `stok_fisik` dan **tidak** masuk antrean packing aktif.

### 7.2 Retur / RTS & Follow-Up CS
* Ketika API/webhook melaporkan `RTS` / retur, sistem menandai order untuk **follow-up CS** (memantau & menagih kurir/ekspedisi agar paket benar-benar dikirim balik ke gudang, termasuk alert keterlambatan sesuai parameter hari).
* **Penambahan stok fisik & status layak jual/rusak wajib menunggu konfirmasi fisik Gudang** di menu **Retur Masuk**.
* Aturan retur final tetap berlaku: omzet batal, HPP dipotong bila barang tidak kembali/tidak layak jual, biaya packing tetap rugi, ongkir retur sesuai kesalahan penjual.

---

## 8. Kontrak Teknis Integrasi API Marketplace

### 8.1 Arsitektur & Manajemen Token
* Kredensial aplikasi disimpan di `.env` (terenkripsi di DB per toko bila diperlukan); verifikasi signature webhook dan antrean Redis + idempotency key wajib aktif.
* **Shopee (Seller In-House System / Individual Seller):** `access_token` (4 jam) & `refresh_token` (30 hari) diperbarui otomatis via Cron/Scheduler berkala; otorisasi toko (365 hari) menampilkan indikator `auth_expire_time` + peringatan H-14 + tombol Re-Authorize.
* **TikTok Shop:** siklus token & `shop_cipher` dikelola terpisah per toko dengan jadwal refresh otomatis dan alert kedaluwarsa.

### 8.2 Referensi Endpoint & Webhook (Kontrak Modul)
* **Shopee Open Platform (v2):**
  * Webhook: Push Code `3` (Order Status), Code `4` (TrackingNo), Code `15` (Shipping Document Status).
  * REST: `v2.order.get_order_detail`, `v2.logistics.get_shipping_parameter`, `v2.logistics.ship_order` (opsional/terbatas), `v2.logistics.create_shipping_document`, `v2.logistics.download_shipping_document`, `v2.logistics.get_tracking_info`, `v2.payment.get_escrow_detail`.
* **TikTok Shop Open API:**
  * Webhook: notifikasi status pesanan, pemenuhan/resi, dan pembatalan/retur.
  * REST: detail pesanan, pembuatan/unduh label pengiriman, pelacakan paket, dan rincian penyelesaian/keuangan pesanan.

### 8.3 Penyimpanan Label PDF & Audit
* Label pengiriman diunduh on-demand atau di-cache sementara di storage dengan pembersihan terjadwal.
* Setiap sinkronisasi API, import fallback, koreksi manual, dan konfirmasi retur tercatat di **Audit Log**.

---

## Lampiran A: Pemetaan Template Import Backup (CSV/XLSX)

| Kolom Template | Wajib | Aturan Validasi & Mapping |
| :--- | :---: | :--- |
| `no_pesanan` | Ya | Dipetakan ke `order_sn`; unik per toko; gabungan multi-item per pesanan |
| `sku` | Ya | Harus terdaftar & aktif (mendukung alias/mapping SKU di Pengaturan) |
| `qty` | Ya | Integer > 0; tidak melebihi stok tersedia saat mode fallback |
| `harga_jual` | Ya* | Angka per pcs tanpa simbol/titik; bisa diisi harga saran jika opsi aktif |
| `nama_penerima` | Ya | Konsisten untuk seluruh baris dalam satu `no_pesanan` |
| `kurir` | Ya | Cocok dengan nama resmi atau alias di **Kurir & Alias** |
| `no_resi` | Tidak | Unik per toko/kurir bila diisi |
| `catatan` | Tidak | Maksimal 200 karakter; tidak menimpa catatan audit internal |