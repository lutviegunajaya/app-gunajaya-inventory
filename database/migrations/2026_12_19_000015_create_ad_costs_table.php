<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->date('ad_date');
            $table->date('input_date');
            $table->decimal('spend', 15, 2)->default(0.00);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('ad_orders')->default(0);
            $table->decimal('marketplace_reported_gmv', 15, 2)->nullable();
            $table->decimal('daily_budget_cap', 15, 2)->nullable();
            $table->string('source', 20)->default('manual'); // manual, csv
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['store_id', 'ad_date']);
            $table->index('ad_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_costs');
    }
};
