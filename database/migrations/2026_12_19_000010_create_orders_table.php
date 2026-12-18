<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->restrictOnDelete();
            $table->foreignId('cs_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('courier_id')->nullable()->constrained('couriers')->nullOnDelete();

            $table->string('no_pesanan', 100);
            $table->date('tanggal');
            $table->string('nama_penerima');
            $table->string('no_resi', 100)->nullable();
            $table->string('catatan', 200)->nullable();

            // Status paralel (PRD Bagian 7 & 9)
            $table->string('status_gudang', 30)->default('menunggu_packing'); // menunggu_packing, proses_packing, diterima_kurir
            $table->string('status_pesanan', 30)->default('sedang_diproses'); // sedang_diproses, sedang_dikirim, pesanan_selesai, retur, dibatalkan
            $table->string('pickup_session', 10)->nullable(); // 12:00, 16:00
            $table->timestamp('warehouse_status_changed_at')->nullable();
            $table->timestamp('marketplace_status_changed_at')->nullable();

            // Nominal & Snapshot parameter saat order dibuat (semua decimal, bukan float/double)
            $table->decimal('total_jual', 15, 2)->default(0.00);
            $table->decimal('total_hpp', 15, 2)->default(0.00);
            $table->decimal('platform_fee_pct_snapshot', 5, 2)->default(22.50);
            $table->decimal('platform_fee_amount', 15, 2)->default(0.00);
            $table->decimal('marketplace_fixed_fee_snapshot', 15, 2)->default(1250.00);
            $table->boolean('refund_fixed_fee_snapshot')->default(true);
            $table->decimal('packing_fee_snapshot', 15, 2)->default(600.00);
            $table->decimal('ad_benchmark_pct_snapshot', 5, 2)->default(11.00);
            $table->decimal('return_benchmark_pct_snapshot', 5, 2)->default(9.00);
            $table->decimal('target_margin_pct_snapshot', 5, 2)->default(13.00);

            // Biaya iklan tersinkron, retur, dan laba
            $table->decimal('ad_cost_allocated', 15, 2)->default(0.00);
            $table->boolean('is_ad_synced')->default(false);
            $table->decimal('return_loss_total', 15, 2)->default(0.00);
            $table->decimal('net_profit', 15, 2)->default(0.00);
            $table->decimal('margin_pct', 6, 2)->default(0.00);

            // Peringatan margin & tinjauan admin
            $table->string('warning_type', 30)->default('none'); // none, low_margin, negative_profit
            $table->text('cs_warning_reason')->nullable();
            $table->boolean('is_reviewed_by_admin')->default(false);
            $table->text('admin_review_notes')->nullable();

            $table->timestamps();

            // Unique & Indexes (PRD Bagian 9 & 10)
            $table->unique(['store_id', 'no_pesanan']);
            $table->index('store_id');
            $table->index('no_pesanan');
            $table->index('status_gudang');
            $table->index('status_pesanan');
            $table->index('tanggal');
            $table->index('no_resi');
            $table->index(['store_id', 'tanggal']);
            $table->index(['status_gudang', 'created_at']);
            $table->index(['status_pesanan', 'tanggal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
