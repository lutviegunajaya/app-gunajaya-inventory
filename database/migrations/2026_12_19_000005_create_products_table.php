<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 100)->unique();
            $table->string('name');
            $table->string('category', 100)->nullable()->index();
            $table->string('barcode', 100)->nullable()->unique();
            $table->string('photo_path')->nullable();
            $table->decimal('hpp', 15, 2)->default(0.00);
            $table->unsignedInteger('stock_physical')->default(0);
            $table->unsignedInteger('stock_reserved')->default(0);
            $table->unsignedInteger('stock_min')->default(0);
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('unit', 20)->default('pcs');
            $table->unsignedInteger('weight_g')->nullable();
            $table->string('dimensions_cm', 50)->nullable();
            $table->text('packing_notes')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
