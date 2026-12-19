<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('platform', 30); // shopee | tiktok_shop
            $table->string('filename');
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('matched_count')->default(0);
            $table->unsignedInteger('mismatch_count')->default(0);
            $table->unsignedInteger('held_return_count')->default(0);
            $table->unsignedInteger('missing_in_app_count')->default(0);
            $table->bigInteger('total_sales')->default(0);
            $table->bigInteger('total_estimated_payout')->default(0);
            $table->bigInteger('total_reported_payout')->default(0);
            $table->bigInteger('total_diff')->default(0);
            $table->timestamps();
        });

        Schema::create('reconciliation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reconciliation_id')->constrained('reconciliations')->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->string('order_no', 100);
            $table->string('store_label')->nullable();
            $table->bigInteger('total_sales')->nullable();
            $table->bigInteger('estimated_payout')->nullable();
            $table->bigInteger('reported_payout')->default(0);
            $table->bigInteger('diff')->default(0);
            $table->string('status', 40); // cocok | selisih | ditahan_retur | tidak_ada_di_aplikasi
            $table->timestamps();

            $table->index(['reconciliation_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_items');
        Schema::dropIfExists('reconciliations');
    }
};
