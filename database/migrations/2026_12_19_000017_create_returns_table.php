<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->cascadeOnDelete();
            $table->string('reason');
            $table->boolean('has_marketplace_tag')->default(false);
            $table->string('shipping_bearer', 20); // marketplace, seller
            $table->decimal('return_shipping_cost', 15, 2)->nullable();
            $table->boolean('is_shipping_cost_missing')->default(false);
            $table->string('condition', 30)->default('pending'); // pending, sellable, unsellable, lost
            $table->decimal('hpp_loss', 15, 2)->default(0.00);
            $table->decimal('packing_loss', 15, 2)->default(0.00);
            $table->decimal('shipping_loss', 15, 2)->default(0.00);
            $table->json('evidence_paths')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index('condition');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('returns');
    }
};
