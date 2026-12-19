<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('returns', function (Blueprint $table) {
            $table->text('notes')->nullable()->after('evidence_paths');
            $table->json('draft_data')->nullable()->after('notes');
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('return_id')->constrained('returns')->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->integer('qty_order');
            $table->integer('qty_returned')->default(0);
            $table->string('condition', 30); // sellable, unsellable
            $table->decimal('hpp_snapshot', 15, 2)->default(0.00);
            $table->decimal('hpp_loss', 15, 2)->default(0.00);
            $table->timestamps();

            $table->unique(['return_id', 'order_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_items');

        Schema::table('returns', function (Blueprint $table) {
            $table->dropColumn(['notes', 'draft_data']);
        });
    }
};
