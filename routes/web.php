<?php

use App\Http\Controllers\Admin\CourierController;
use App\Http\Controllers\Admin\FeeSettingController;
use App\Http\Controllers\Admin\PrintSettingController;
use App\Http\Controllers\Admin\UserStoreController;
use App\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

Route::middleware(['auth', 'password.changed'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('dashboard');
    })->name('dashboard');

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
        });

        Route::get('{product}', [ProductController::class, 'show'])->name('show');
        Route::get('{product}/riwayat-stok/ekspor', [ProductController::class, 'exportStockHistory'])->name('stock-history.export');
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
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
