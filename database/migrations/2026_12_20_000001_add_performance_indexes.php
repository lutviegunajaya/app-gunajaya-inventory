<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index('courier_id', 'orders_courier_id_index');
            $table->index(['courier_id', 'created_at'], 'orders_courier_id_created_at_index');
            $table->index(['store_id', 'status_pesanan', 'created_at'], 'orders_store_status_created_index');
            $table->index(['cs_id', 'status_pesanan', 'created_at'], 'orders_cs_status_created_index');
            $table->index('warehouse_status_changed_at', 'orders_warehouse_status_changed_at_index');
            $table->index('marketplace_status_changed_at', 'orders_marketplace_status_changed_at_index');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->index('product_id', 'order_items_product_id_index');
        });

        Schema::table('returns', function (Blueprint $table) {
            $table->index('confirmed_at', 'returns_confirmed_at_index');
        });

        Schema::table('reconciliation_items', function (Blueprint $table) {
            $table->index('order_no', 'reconciliation_items_order_no_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
            DB::statement('CREATE INDEX IF NOT EXISTS orders_no_resi_trgm_idx ON orders USING gin (no_resi gin_trgm_ops)');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS orders_no_resi_trgm_idx');
        }

        Schema::table('reconciliation_items', function (Blueprint $table) {
            $table->dropIndex('reconciliation_items_order_no_index');
        });

        Schema::table('returns', function (Blueprint $table) {
            $table->dropIndex('returns_confirmed_at_index');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropIndex('order_items_product_id_index');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_courier_id_index');
            $table->dropIndex('orders_courier_id_created_at_index');
            $table->dropIndex('orders_store_status_created_index');
            $table->dropIndex('orders_cs_status_created_index');
            $table->dropIndex('orders_warehouse_status_changed_at_index');
            $table->dropIndex('orders_marketplace_status_changed_at_index');
        });
    }
};
