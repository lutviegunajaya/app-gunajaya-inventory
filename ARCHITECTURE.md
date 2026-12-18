# Arsitektur Sistem — Aplikasi Inventory & Keuangan

**Referensi:** PRD Versi 2.3 (18 Des 2026) & Wireframe Layar 1–49  
**Tech Stack:** Laravel 12 · Inertia.js v2 · React 19 · TypeScript · PostgreSQL 16 · Redis 7 · Docker · Nginx

---

## 1. Gambaran Umum & Prinsip Arsitektur

Aplikasi ini adalah sistem web internal *monolith* modern (Laravel + Inertia.js) yang menyatukan input order CS (Shopee & TikTok Shop tanpa API marketplace), operasional gudang (antrean, *picking*, *packing*, serah terima kurir), manajemen stok, serta perhitungan laba aktual dan iklan secara *real-time*.

### Prinsip Teknis Utama
1. **Single Source of Truth & Snapshot Immutability:** Seluruh tarif, persentase, dan biaya dibaca dari tabel pengaturan (tidak di-*hardcode*). Setiap order menyimpan *snapshot* HPP dan parameter biaya saat dibuat sehingga perubahan HPP/tarif di masa depan tidak mengubah laporan historis.
2. **Concurrency-Safe Stock Management:** Semua mutasi stok (buat order, batal, serah terima, penyesuaian, retur) dijalankan dalam transaksi database PostgreSQL dengan *row-level locking* (`SELECT ... FOR UPDATE`) agar input paralel dari 7 CS tidak pernah menghasilkan stok tersedia negatif.
3. **Server-Side RBAC & Data Scoping:** Otorisasi peran (`admin`, `cs`, `gudang`, `operator_iklan`) dan isolasi data per toko ditegakkan di lapisan *Middleware*, *Policy*, dan *Global/Local Query Scope* di backend—bukan sekadar menyembunyikan elemen UI.
4. **High-Throughput Ready (Target 3.000 Order/Hari):** Menggunakan *composite indexing* PostgreSQL, paginasi 50 baris, Redis *caching/queue* untuk kalkulasi ulang spend iklan massal & impor CSV 2.000 baris, serta tabel ringkasan harian (`daily_store_summaries`) untuk laporan berat.

---

## 2. Tech Stack & Infrastruktur

| Lapisan | Teknologi | Peran & Alasan |
|---------|-----------|----------------|
| **Backend** | Laravel 12 (PHP 8.4) | *Routing*, *Service Layer*, *Policy/RBAC*, *Eloquent ORM*, *Queue Workers* |
| **Bridge** | Inertia.js v2 | SPA *experience* tanpa beban *REST API boilerplate*, *shared props* aman per peran |
| **Frontend** | React 19 + TypeScript + Tailwind CSS | *Type-safe UI*, responsif untuk desktop (Admin/CS/Operator) & HP/tablet (Gudang) |
| **Database** | PostgreSQL 16 | *ACID compliance*, *row-level locking*, *partial unique indexes*, JSONB untuk audit log |
| **Cache & Queue** | Redis 7 | *Session store*, *rate limiting* login (5x gagal = kunci 15 menit), *Horizon queue* (impor CSV, sinkronisasi spend iklan) |
| **Barcode Scanner** | Mode Keyboard (HID) + `zxing-js` / `html5-qrcode` | Mendukung scanner USB/Bluetooth & kamera HP (Chrome Android / Safari iPhone) untuk Code 128, EAN-13, QR |
| **Cetak Dokumen** | Browser Print CSS (`@page`) + PDF (DomPDF / Browsershot) | Label resi (100×150 mm / 80×100 mm), slip packing (80 mm / 58 mm), label produk (58×40, 40×30, 30×20 mm), Rincian Barang (A4) |
| **Deployment** | Docker + Nginx + HTTPS (Let's Encrypt) | VPS min. 4 vCPU, 8 GB RAM. **HTTPS wajib** agar API kamera browser berjalan. *Auto-backup* DB malam hari (retensi 14 hari) |

---

## 3. Struktur Direktori Proyek

```text
app/
├── Actions/                 # Single-purpose actions (e.g., SyncAdSpendToOrdersAction)
├── Enums/                   # Role, WarehouseStatus, MarketplaceStatus, ReturnCondition, HandoverMethod
├── Exports/                 # Maatwebsite/Excel atau Spatie SimpleExcel (CSV/XLSX)
├── Http/
│   ├── Controllers/         # Thin controllers, hanya validasi & delegasi ke Service
│   ├── Middleware/          # RoleMiddleware, EnsurePasswordChanged, StoreAccessMiddleware
│   └── Requests/            # FormRequest dengan validasi ketat per peran & toko
├── Imports/                 # BulkOrderImport, BulkStatusImport, AdSpendImport
├── Jobs/                    # ProcessBulkImportJob, RecalculateDailySummaryJob, CheckOverdueReturnsJob
├── Models/                  # Eloquent models dengan relasi & scopes
├── Policies/                # OrderPolicy, ProductPolicy, StorePolicy, AdCostPolicy
└── Services/
    ├── PricingService.php          # Harga saran & Tier grosir (dinamis dari fee_settings)
    ├── ProfitCalculatorService.php # Laba order, margin, ambang peringatan (33% / 22%)
    ├── StockService.php            # Row-locked stock reservation, deduction, release, opname
    ├── OrderService.php            # Create, edit (immutable snapshot), cancel, admin correction
    ├── HandoverService.php         # Validasi scan, bulk Diterima Kurir, pembatalan admin
    ├── ReturnService.php           # Tandai retur, konfirmasi gudang, kalkulasi kerugian retur
    ├── AdSyncService.php           # Proporsional omzet harian per tanggal_iklan, ROAS Real, rekomendasi
    └── AuditLogService.php         # Pencatatan before/after JSONB ke audit_logs

resources/js/
├── Components/              # Reusable UI (EmptyState, ErrorState, BarcodeScannerModal, PrintPreview)
├── Layouts/                 # AuthenticatedLayout (sidebar dinamis per peran), MobileWarehouseLayout
├── Pages/
│   ├── Auth/                # Login, ChangePassword
│   ├── Admin/               # Dashboard, UsersStores, Settings, Couriers, PrintSettings, Audit, Reports
│   ├── CS/                  # Dashboard, CreateOrder, BulkOrder, Sales, StoreReport
│   ├── Warehouse/           # Dashboard, Queue, Packing, Handover, Stock, Returns
│   └── Ads/                 # Dashboard, SpendInput, StoreRecap, WeeklyReport
├── Types/                   # TypeScript interfaces (Order, Product, FeeSetting, dll.)
└── Utils/                   # Format Rupiah (tanpa desimal), persen (koma), audio beep scanner
```

---

## 4. Desain Skema Database (PostgreSQL)

Semua entitas master tidak dihapus permanen (*soft deactivate* via `is_active = false`).

### 4.1 Pengguna, Toko & Pengaturan
- **`users`**: `id`, `name`, `username` (unique), `password`, `role` (`admin|cs|gudang|operator_iklan`), `is_active`, `must_change_password`, `locked_until`, `timestamps`.
- **`stores`**: `id`, `name`, `platform` (`shopee|tiktok_shop|other`), `is_active`, `timestamps`.
- **`user_stores`**: `id`, `user_id`, `store_id`, `role_context` (`cs|operator_iklan`). **Unique Constraint:** `(store_id, role_context)` menjamin **1 toko hanya 1 CS dan 1 Operator Iklan**.
- **`fee_settings`**: `id`, `store_id` (nullable = global), `marketplace_fixed_fee` (1250), `refund_fixed_fee_on_return` (bool, true), `packing_fee` (600), `platform_fee_pct` (22.50), `ad_benchmark_pct` (11.00), `return_benchmark_pct` (9.00), `target_margin_pct` (13.00), `effective_from`, `created_by`.
- **`app_settings`**: `key` (unique), `value` (JSONB) — menyimpan `wholesale_hpp_limit` (2000), `wholesale_tiers` (n=1,2,5,10 & pembulatan), `monitor_days_limit` (7), `return_lost_days` (14), `return_provisional_days` (20), `daily_return_alert_pct` (10), `cpc_spike_alert_pct` (50), `low_stock_days` (5), `warehouse_can_see_profit` (false).
- **`couriers`**: `id`, `official_name` (unique), `aliases` (JSONB array, divalidasi unik lintas kurir), `pickup_sessions` (JSONB, mis. `["12:00", "16:00"]`), `ready_before_minutes` (60), `is_active`.
- **`print_settings`**: `id`, `document_type`, `printer_name`, `paper_size`, `orientation`, `station`, `is_default`.

### 4.2 Produk & Stok
- **`locations`**: `id`, `code` (unique, format `zona-rak-level`, mis. `A-03-2`), `zone`, `rack`, `level`.
- **`products`**: `id`, `sku` (unique), `name`, `category`, `barcode` (unique), `photo_path`, `hpp` (bigint), `stock_physical` (int, `CHECK >= 0`), `stock_reserved` (int, `CHECK >= 0`), `stock_min` (int), `location_id`, `unit` (`pcs`), `weight_g`, `dimensions_cm`, `packing_notes`, `is_active`. **Constraint:** `CHECK (stock_physical >= stock_reserved)`.
- **`product_price_tiers`**: `id`, `product_id`, `tier_number`, `min_qty`, `price_per_pcs`.
- **`hpp_suggestions`**: `id`, `product_id`, `suggested_hpp`, `current_hpp`, `source_note_no`, `supplier`, `recorded_by`, `status` (`pending|applied|ignored`), `resolved_by`, `resolved_at`.
- **`hpp_histories`**: `id`, `product_id`, `old_hpp`, `new_hpp`, `source` (`manual|goods_receipt`), `reference_note`, `applied_by`, `created_at`.
- **`stock_movements`**: `id`, `product_id`, `type` (`in|reserved|released|out|adjustment|return_in|rack_move`), `qty`, `balance_physical_after`, `reference_type`, `reference_id`, `user_id`, `reason`, `created_at`.
- **`stock_opnames`** *(Fase 2)*: `id`, `opname_date`, `rack_filter`, `status`, `created_by`, `completed_at` + tabel detail `stock_opname_items` (`product_id`, `system_qty`, `physical_qty`, `diff_qty`, `reason`).

### 4.3 Order, Gudang & Retur
- **`orders`**:
  - Identitas: `id`, `store_id`, `cs_id`, `order_no` (**Unique:** `(store_id, order_no)`), `order_date`, `recipient_name`, `courier_id`, `tracking_no` (nullable, unique jika terisi), `notes` (max 200).
  - Status Paralel: `warehouse_status` (`menunggu_packing|proses_packing|diterima_kurir`), `marketplace_status` (`sedang_diproses|sedang_dikirim|pesanan_selesai|retur|dibatalkan`), `pickup_session` (`12:00|16:00`).
  - Keuangan & Snapshot: `total_sales`, `total_hpp`, `platform_fee_pct_snapshot`, `platform_fee_amount`, `marketplace_fixed_fee_snapshot`, `refund_fixed_fee_snapshot`, `packing_fee_snapshot`, `ad_benchmark_pct_snapshot`, `return_benchmark_pct_snapshot`, `target_margin_pct_snapshot`.
  - Laba & Iklan: `ad_cost_allocated` (default 0), `is_ad_synced` (bool), `return_loss_total` (default 0), `net_profit`, `margin_pct`.
  - Peringatan: `warning_type` (`none|low_margin|negative_profit`), `cs_warning_reason`, `is_reviewed_by_admin`, `admin_review_notes`.
  - **Indeks:** `(store_id, order_date)`, `(warehouse_status, created_at)`, `(marketplace_status, order_date)`, `(tracking_no)`.
- **`order_items`**: `id`, `order_id`, `product_id`, `qty`, `selling_price_per_pcs`, `hpp_snapshot`, `subtotal`, `scanned_qty` (untuk progres packing).
- **`order_status_logs`**: `id`, `order_id`, `track` (`warehouse|marketplace`), `old_status`, `new_status`, `user_id`, `reason`, `created_at`.
- **`handover_logs`**: `id`, `order_id`, `courier_id`, `pickup_session`, `handover_date`, `method` (`scan|manual_type|manual_force`), `manual_reason`, `user_id`, `cancelled_by`, `cancelled_at`, `cancel_reason`.
- **`returns`**: `id`, `order_id` (unique), `reason`, `has_marketplace_tag` (bool), `shipping_bearer` (`marketplace|seller`), `return_shipping_cost` (nullable bigint), `is_shipping_cost_missing` (bool), `condition` (`pending|sellable|unsellable|lost`), `hpp_loss`, `packing_loss`, `shipping_loss`, `evidence_paths` (JSONB, Fase 2), `confirmed_by`, `confirmed_at`.

### 4.4 Iklan, Impor, Rekonsiliasi & Audit
- **`ad_costs`**: `id`, `store_id`, `ad_date` (**Unique:** `(store_id, ad_date)`), `input_date`, `spend`, `clicks`, `ad_orders`, `marketplace_reported_gmv` (opsional), `daily_budget_cap`, `source` (`manual|csv`), `user_id`.
- **`bulk_imports`**: `id`, `user_id`, `store_id`, `type` (`bulk_order|bulk_status|ad_spend`), `filename`, `total_rows`, `success_count`, `failed_count`, `error_file_path`, `created_at`.
- **`daily_store_summaries`**: `store_id`, `summary_date`, `order_count`, `gmv`, `return_count`, `return_gmv`, `net_gmv`, `total_hpp`, `platform_fee`, `marketplace_fixed_fee`, `packing_fee`, `ad_spend`, `return_loss`, `net_profit`, `is_final` (bool, `true` setelah > 20 hari).
- **`audit_logs`**: `id`, `user_id`, `action`, `table_name`, `record_id`, `old_values` (JSONB), `new_values` (JSONB), `reason`, `ip_address`, `created_at`.

---

## 5. Mesin Kalkulasi & Alur Bisnis Kritis

### 5.1 Harga Saran & Tier Grosir (`PricingService`)
- Pembagi dinamis: `divisor = 1 - (platform + patokan_iklan + patokan_retur + target_margin)` (awal: `0.445`).
- Jika `HPP >= batas_grosir` (Rp2.000): `Harga Saran = round((HPP + fixed_total) / divisor, -2)` (Rp100 terdekat).
- Jika `HPP < batas_grosir`: hitung 4 tier `(HPP + fixed_total / n) / divisor` dengan `n = 1, 2, 5, 10` (Tier 1 & 2 *round nearest* 100; Tier 3 & 4 *ceil* 100). Default katalog menampilkan Tier 2 (min. 3 pcs).

### 5.2 Laba Order & Sinkronisasi Spend Iklan (`ProfitCalculatorService` & `AdSyncService`)
- Saat order dibuat: `ad_cost_allocated = 0`, `is_ad_synced = false`. Ambang peringatan = `target_margin + patokan_iklan + patokan_retur` (33%).
- Saat Operator Iklan menyimpan `ad_costs` untuk `(store_id, ad_date)`:
  1. Hitung `total_store_gmv` pada `order_date = ad_date` (kecuali order `dibatalkan` & `retur`).
  2. Jika `total_store_gmv > 0`: jalankan *background job* / transaksi untuk memperbarui tiap order di toko & tanggal tersebut:
     - `ad_cost_allocated = round((spend / total_store_gmv) * order.total_sales)`
     - `is_ad_synced = true`, hitung ulang `net_profit`, `margin_pct`, dan evaluasi ulang `warning_type` dengan ambang baru `target_margin + patokan_retur` (22%).
  3. Jika `total_store_gmv == 0`: catat sebagai defisit murni toko-hari di `daily_store_summaries`.

### 5.3 Transaksi Stok Anti-Race Condition (`StockService`)
```php
DB::transaction(function () use ($items) {
    // Kunci baris produk secara terurut berdasarkan ID untuk mencegah deadlock
    $productIds = collect($items)->pluck('product_id')->sort()->values();
    $products = Product::whereIn('id', $productIds)->lockForUpdate()->get()->keyBy('id');

    foreach ($items as $item) {
        $product = $products[$item['product_id']];
        if (($product->stock_physical - $product->stock_reserved) < $item['qty']) {
            throw new InsufficientStockException($product->sku);
        }
        $product->increment('stock_reserved', $item['qty']);
    }
});
```

---

## 6. Keamanan & Penanganan Error

- **Autentikasi:** *Hash* Bcrypt/Argon2id. *Rate limiting* Redis: 5x salah password = kunci 15 menit (`locked_until`). *Session timeout* otomatis saat tidak aktif. Fitur *Logout Other Devices* (`Auth::logoutOtherDevices()`) saat ganti password.
- **Error Handling Standar (Layar 49):** Semua error server (`500`) menghasilkan *Correlation ID* (format `E-YYYYMMDD-XXXX`) yang dicatat di log Laravel dan ditampilkan ke pengguna agar mudah disalin ke Admin.
- **Validasi Offline:** Frontend mendeteksi `navigator.onLine` / *Inertia network error* dan menampilkan banner *"Koneksi terputus — perubahan & scan tidak dicatat selama offline"*.