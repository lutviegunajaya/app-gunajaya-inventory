<?php

use App\Http\Controllers\Admin\CourierController;
use App\Http\Controllers\Admin\FeeSettingController;
use App\Http\Controllers\Admin\FinancialReportController;
use App\Http\Controllers\Admin\HandoverHistoryController;
use App\Http\Controllers\Admin\OrderCorrectionController;
use App\Http\Controllers\Admin\OrderWarningController;
use App\Http\Controllers\Admin\PrintSettingController;
use App\Http\Controllers\Admin\ReconciliationController;
use App\Http\Controllers\Admin\MarketplaceOAuthController;
use App\Http\Controllers\Admin\UserStoreController;
use App\Http\Controllers\Ads\AdsController;
use App\Http\Controllers\CS\BulkOrderController;
use App\Http\Controllers\CS\BulkStatusController;
use App\Http\Controllers\CS\OrderController;
use App\Http\Controllers\CS\StoreReportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataTransferController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SalesController;
use App\Http\Controllers\Warehouse\HandoverController;
use App\Http\Controllers\Warehouse\QueueController;
use App\Http\Controllers\Admin\ReturnReportController as AdminReturnReportController;
use App\Http\Controllers\Warehouse\ReturnController as WarehouseReturnController;
use App\Http\Controllers\Warehouse\StockController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'password.changed'])->group(function () {
    // Modul 10: Dashboard & Laporan Awal (Layar 8, 14, 15, 19, 20)
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::middleware('role:admin')->get('dashboard/ekspor', [DashboardController::class, 'export'])->name('dashboard.export');

    Route::prefix('data-transfers')->name('data-transfers.')->group(function () {
        Route::get('/', [DataTransferController::class, 'index'])->name('index');
        Route::get('{dataTransfer}', [DataTransferController::class, 'show'])->name('show');
        Route::get('{dataTransfer}/download', [DataTransferController::class, 'download'])->name('download');
    });

    // Modul 3: Master Produk & Katalog (Layar 10, 16, 24)
    Route::middleware('role:admin,cs,gudang')->prefix('produk')->name('products.')->group(function () {
        Route::get('/', [ProductController::class, 'index'])->name('index');
        Route::get('ekspor', [ProductController::class, 'export'])->name('export');
        Route::get('cetak-label', [ProductController::class, 'printLabels'])->name('print-labels');

        Route::middleware('role:admin')->group(function () {
            Route::get('tambah', [ProductController::class, 'create'])->name('create');
            Route::post('/', [ProductController::class, 'store'])->name('store');
            Route::post('barcode-otomatis', [ProductController::class, 'generateBarcode'])->name('generate-barcode');
            Route::get('{product}/ubah', [ProductController::class, 'edit'])->name('edit');
            Route::put('{product}', [ProductController::class, 'update'])->name('update');
            Route::post('{product}/toggle', [ProductController::class, 'toggleActive'])->name('toggle');
            Route::post('{product}/saran-hpp/{hppHistory}/terapkan', [ProductController::class, 'applyHppSuggestion'])->name('hpp.apply');
            Route::post('{product}/saran-hpp/{hppHistory}/abaikan', [ProductController::class, 'ignoreHppSuggestion'])->name('hpp.ignore');
            Route::post('hapus-massal', [ProductController::class, 'bulkDestroy'])->name('bulk-destroy');
        });

        Route::get('{product}', [ProductController::class, 'show'])->name('show');
        Route::get('{product}/riwayat-stok/ekspor', [ProductController::class, 'exportStockHistory'])->name('stock-history.export');
    });

    // Modul 5: Input Order CS (Layar 1, 40, 35, 6)
    Route::middleware('role:admin,cs')->prefix('order')->name('orders.')->group(function () {
        Route::get('buat', [OrderController::class, 'create'])->name('create');
        Route::post('/', [OrderController::class, 'store'])->name('store');
        Route::get('cari-produk', [OrderController::class, 'lookupProducts'])->name('lookup-products');
        Route::get('cek-nomor', [OrderController::class, 'checkOrderNo'])->name('check-no');
        Route::get('{order}/edit', [OrderController::class, 'edit'])->name('edit');
        Route::put('{order}', [OrderController::class, 'update'])->name('update');

        Route::get('bulk', [BulkOrderController::class, 'index'])->name('bulk.index');
        Route::get('bulk/template', [BulkOrderController::class, 'downloadTemplate'])->name('bulk.template');
        Route::post('bulk/pratinjau', [BulkOrderController::class, 'preview'])->name('bulk.preview');
        Route::post('bulk/konfirmasi', [BulkOrderController::class, 'confirm'])->name('bulk.confirm');
        Route::get('bulk/pratinjau-gagal', [BulkOrderController::class, 'downloadPreviewErrors'])->name('bulk.preview-errors');
        Route::get('bulk/{bulkImport}/status', [BulkOrderController::class, 'status'])->name('bulk.status');
        Route::get('bulk/{bulkImport}/baris-gagal', [BulkOrderController::class, 'downloadErrors'])->name('bulk.errors');
    });

    // Modul 4: Manajemen Stok Gudang (Layar 11, 37, 33)
    Route::middleware('role:admin,gudang')->prefix('gudang/stok')->name('warehouse.stock.')->group(function () {
        Route::get('/', [StockController::class, 'index'])->name('index');
        Route::get('barang-masuk', [StockController::class, 'goodsReceiptForm'])->name('goods-receipt.create');
        Route::post('barang-masuk', [StockController::class, 'storeGoodsReceipt'])->name('goods-receipt.store');
        Route::get('penyesuaian', [StockController::class, 'adjustmentPage'])->name('adjustment.index');
        Route::post('penyesuaian', [StockController::class, 'storeAdjustment'])->name('adjustment.store');
        Route::post('pindah-rak', [StockController::class, 'moveRack'])->name('rack-move.store');
        Route::post('opname', [StockController::class, 'storeOpname'])->name('opname.store');
        Route::get('cari-produk', [StockController::class, 'lookupProduct'])->name('lookup');
        Route::get('kartu-stok/ekspor', [StockController::class, 'exportMovements'])->name('movements.export');
    });

    // Modul 6: Antrean Gudang & Packing (Layar 2, 3, 7, 25, 31)
    Route::middleware('role:admin,gudang')->prefix('gudang/antrean')->name('warehouse.queue.')->group(function () {
        Route::get('/', [QueueController::class, 'index'])->name('index');
        Route::post('rincian-barang', [QueueController::class, 'pickingList'])->name('picking-list');
        Route::post('mulai-packing', [QueueController::class, 'startPacking'])->name('start-packing');
        Route::get('{order}/packing', [QueueController::class, 'showPacking'])->name('packing');
        Route::post('{order}/scan', [QueueController::class, 'scanItem'])->name('scan');
        Route::post('{order}/resi', [QueueController::class, 'updateTracking'])->name('tracking');
        Route::post('{order}/selesai-packing', [QueueController::class, 'completePacking'])->name('complete-packing');
        Route::get('{order}/cetak', [QueueController::class, 'printPreview'])->name('print');
        Route::get('{order}/label-pdf', [QueueController::class, 'downloadLabel'])->name('label-pdf');
        Route::post('batch-label-pdf', [QueueController::class, 'downloadBatchLabels'])->name('batch-label-pdf');
    });

    // Modul 7: Serah Terima Kurir (Layar 5 & 21)
    Route::middleware('role:admin,gudang')->prefix('gudang/serah-terima')->name('warehouse.handover.')->group(function () {
        Route::get('/', [HandoverController::class, 'index'])->name('index');
        Route::get('hp', [HandoverController::class, 'mobile'])->name('mobile');
        Route::post('validasi-scan', [HandoverController::class, 'validateScan'])->name('validate-scan');
        Route::post('/', [HandoverController::class, 'store'])->name('store');
    });

    // Modul 8: Penjualan, Rincian Order, Ubah Status Massal, Order Peringatan & Koreksi Order
    Route::middleware('role:admin,cs')->prefix('penjualan')->name('sales.')->group(function () {
        Route::get('/', [SalesController::class, 'index'])->name('index');
        Route::get('ekspor', [SalesController::class, 'export'])->name('export');
        Route::get('ubah-status-massal', [BulkStatusController::class, 'index'])->name('bulk-status.index');
        Route::get('ubah-status-massal/template', [BulkStatusController::class, 'downloadTemplate'])->name('bulk-status.template');
        Route::post('ubah-status-massal/pratinjau', [BulkStatusController::class, 'preview'])->name('bulk-status.preview');
        Route::post('ubah-status-massal/konfirmasi', [BulkStatusController::class, 'confirm'])->name('bulk-status.confirm');
        Route::get('ubah-status-massal/{bulkImport}/baris-gagal', [BulkStatusController::class, 'downloadErrors'])->name('bulk-status.errors');

        Route::post('ubah-status-massal-pilihan', [SalesController::class, 'bulkUpdateStatus'])->name('bulk-update');
        Route::get('orders/{order}/label-pdf', [SalesController::class, 'downloadLabel'])->name('orders.label-pdf');
        Route::post('batch-label-pdf', [SalesController::class, 'downloadBatchLabels'])->name('batch-label-pdf');
        Route::post('hapus-massal', [SalesController::class, 'bulkDestroy'])->name('bulk-destroy');
        Route::get('{order}/rincian', [SalesController::class, 'show'])->name('show');
        Route::post('{order}/status', [SalesController::class, 'updateStatus'])->name('update-status');
        Route::post('{order}/retur', [SalesController::class, 'markReturn'])->name('mark-return');
        Route::post('{order}/rts-followup', [SalesController::class, 'updateRtsFollowup'])->name('rts-followup');
        Route::post('orders/{order}/arrange-shipment', [SalesController::class, 'arrangeShipment'])->name('orders.arrange-shipment');
        Route::post('orders/bulk-arrange-shipment', [SalesController::class, 'bulkArrangeShipment'])->name('orders.bulk-arrange-shipment');
    });

    Route::middleware('role:admin')->group(function () {
        Route::prefix('order-peringatan')->name('admin.order-warnings.')->group(function () {
            Route::get('/', [OrderWarningController::class, 'index'])->name('index');
            Route::post('{order}/tinjau', [OrderWarningController::class, 'review'])->name('review');
            Route::get('ekspor', [OrderWarningController::class, 'exportCsv'])->name('export');
        });

        Route::prefix('koreksi-order')->name('admin.order-correction.')->group(function () {
            Route::get('{order}', [OrderCorrectionController::class, 'show'])->name('show');
            Route::post('{order}', [OrderCorrectionController::class, 'store'])->name('store');
        });

        Route::prefix('rekonsiliasi')->name('admin.reconciliation.')->group(function () {
            Route::get('/', [ReconciliationController::class, 'index'])->name('index');
            Route::post('unggah', [ReconciliationController::class, 'upload'])->name('upload');
            Route::post('simpan', [ReconciliationController::class, 'store'])->name('store');
            Route::post('ekspor', [ReconciliationController::class, 'export'])->name('export');
        });
    });

    // Modul 9: Retur Masuk Gudang (Layar 12)
    Route::middleware('role:admin,gudang')->prefix('gudang/retur-masuk')->name('warehouse.returns.')->group(function () {
        Route::get('/', [WarehouseReturnController::class, 'index'])->name('index');
        Route::post('{orderReturn}/konfirmasi', [WarehouseReturnController::class, 'confirm'])->name('confirm');
        Route::get('{orderReturn}/periksa', [WarehouseReturnController::class, 'inspect'])->name('inspect');
        Route::post('{orderReturn}/periksa', [WarehouseReturnController::class, 'storeInspection'])->name('store-inspection');
    });

    // Modul 7: Riwayat Serah Terima & Pembatalan (Layar 46)
    Route::middleware('role:admin')->prefix('laporan/riwayat-serah-terima')->name('admin.handover-history.')->group(function () {
        Route::get('/', [HandoverHistoryController::class, 'index'])->name('index');
        Route::get('ekspor', [HandoverHistoryController::class, 'exportCsv'])->name('export');
        Route::post('{handoverLog}/batalkan', [HandoverHistoryController::class, 'cancel'])->name('cancel');
    });

    // Modul 10: Laporan Toko CS (Layar 19) & Laporan Keuangan & Audit Admin (Layar 20)
    Route::middleware('role:cs,admin')->prefix('laporan/toko')->name('cs.store-report.')->group(function () {
        Route::get('/', [StoreReportController::class, 'index'])->name('index');
        Route::get('ekspor', [StoreReportController::class, 'export'])->name('export');
    });

    Route::middleware('role:admin')->prefix('laporan/keuangan')->name('admin.financial-report.')->group(function () {
        Route::get('/', [FinancialReportController::class, 'index'])->name('index');
        Route::get('ekspor', [FinancialReportController::class, 'export'])->name('export');
    });

    // Modul 11: Laporan Retur Admin (Layar 30)
    Route::middleware('role:admin')->prefix('laporan/retur')->name('admin.return-report.')->group(function () {
        Route::get('/', [AdminReturnReportController::class, 'index'])->name('index');
        Route::get('ekspor-csv', [AdminReturnReportController::class, 'exportCsv'])->name('export-csv');
    });

    Route::middleware('role:admin')->prefix('pengaturan')->name('admin.')->group(function () {
        // Layar 13: Pengaturan Biaya & Parameter
        Route::get('biaya', [FeeSettingController::class, 'index'])->name('settings.index');
        Route::post('biaya', [FeeSettingController::class, 'updateFee'])->name('settings.fee.update');
        Route::post('biaya/salin', [FeeSettingController::class, 'copyFee'])->name('settings.fee.copy');
        Route::post('biaya/global', [FeeSettingController::class, 'updateGlobal'])->name('settings.global.update');

        // Layar 18: Pengguna & Toko
        Route::get('pengguna', [UserStoreController::class, 'index'])->name('users.index');
        Route::post('pengguna', [UserStoreController::class, 'storeUser'])->name('users.store');
        Route::put('pengguna/{user}', [UserStoreController::class, 'updateUser'])->name('users.update');
        Route::post('pengguna/{user}/toggle', [UserStoreController::class, 'toggleUserActive'])->name('users.toggle');
        Route::post('pengguna/{user}/reset-password', [UserStoreController::class, 'resetUserPassword'])->name('users.reset-password');

        Route::post('toko', [UserStoreController::class, 'storeStore'])->name('stores.store');
        Route::put('toko/{store}', [UserStoreController::class, 'updateStore'])->name('stores.update');
        Route::post('toko/{store}/toggle', [UserStoreController::class, 'toggleStoreActive'])->name('stores.toggle');
        Route::post('toko/{store}/penugasan', [UserStoreController::class, 'reassignStore'])->name('stores.reassign');
        Route::post('toko/{store}/sync-mode', [UserStoreController::class, 'updateSyncMode'])->name('stores.sync-mode');
        Route::post('toko/{store}/arrange-shipment', [UserStoreController::class, 'toggleArrangeShipment'])->name('stores.arrange-shipment');
        Route::post('toko/{store}/bulk-arrange-shipment', [UserStoreController::class, 'toggleBulkArrangeShipment'])->name('stores.bulk-arrange-shipment');
        Route::post('toko/{store}/reauthorize', [UserStoreController::class, 'reauthorizeStore'])->name('stores.reauthorize');
        Route::get('toko/{store}/oauth/authorize', [MarketplaceOAuthController::class, 'authorize'])->name('stores.oauth.authorize');
        Route::get('oauth/{platform}/callback', [MarketplaceOAuthController::class, 'callback'])
            ->whereIn('platform', ['shopee', 'tiktok'])
            ->name('oauth.callback');
        Route::post('toko/{store}/manual-sync', [UserStoreController::class, 'triggerManualSync'])->name('stores.manual-sync');

        // Layar 45: Kurir & Alias Nama
        Route::get('kurir', [CourierController::class, 'index'])->name('couriers.index');
        Route::post('kurir', [CourierController::class, 'store'])->name('couriers.store');
        Route::put('kurir/{courier}', [CourierController::class, 'update'])->name('couriers.update');
        Route::post('kurir/{courier}/toggle', [CourierController::class, 'toggleActive'])->name('couriers.toggle');

        // Layar 39: Pengaturan Printer & Ukuran Cetak
        Route::get('printer', [PrintSettingController::class, 'index'])->name('printers.index');
        Route::post('printer', [PrintSettingController::class, 'store'])->name('printers.store');
        Route::put('printer/{printSetting}', [PrintSettingController::class, 'update'])->name('printers.update');
        Route::post('printer/{printSetting}/toggle', [PrintSettingController::class, 'toggleActive'])->name('printers.toggle');
        Route::post('printer/{printSetting}/cetak-tes', [PrintSettingController::class, 'testPrint'])->name('printers.test');
    });

    // Modul 12: Biaya Iklan Nyata & Operator Iklan
    Route::middleware(['role:admin,operator_iklan'])->prefix('iklan')->name('ads.')->group(function () {
        Route::get('/', [AdsController::class, 'index'])->name('index');
        Route::get('/dashboard', [AdsController::class, 'dashboard'])->name('dashboard');
        Route::get('/input', [AdsController::class, 'spendInput'])->name('spend-input');
        Route::post('/input', [AdsController::class, 'storeSpend'])->name('store-spend');
        Route::post('/preview', [AdsController::class, 'previewImpact'])->name('preview');
        Route::post('/impor-csv', [AdsController::class, 'importCsv'])->name('import-csv');
        Route::post('/hapus-massal', [AdsController::class, 'bulkDestroy'])->name('bulk-destroy');
        Route::get('/template-csv', [AdsController::class, 'downloadTemplate'])->name('template-csv');
        Route::get('/rekap-toko', [AdsController::class, 'storeRecap'])->name('store-recap');
        Route::get('/laporan-mingguan', [AdsController::class, 'weeklyReport'])->middleware('role:admin')->name('weekly-report');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
