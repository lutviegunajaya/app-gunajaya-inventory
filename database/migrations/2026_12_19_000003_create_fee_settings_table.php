<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->decimal('marketplace_fixed_fee', 15, 2)->default(1250.00);
            $table->boolean('refund_fixed_fee_on_return')->default(true);
            $table->decimal('packing_fee', 15, 2)->default(600.00);
            $table->decimal('platform_fee_pct', 5, 2)->default(22.50);
            $table->decimal('ad_benchmark_pct', 5, 2)->default(11.00);
            $table->decimal('return_benchmark_pct', 5, 2)->default(9.00);
            $table->decimal('target_margin_pct', 5, 2)->default(13.00);
            $table->decimal('wholesale_hpp_limit', 15, 2)->default(2000.00);
            $table->date('effective_from')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['store_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_settings');
    }
};
