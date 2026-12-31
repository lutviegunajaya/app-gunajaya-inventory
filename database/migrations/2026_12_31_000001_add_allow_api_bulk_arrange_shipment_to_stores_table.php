<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('stores', 'allow_api_bulk_arrange_shipment')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->boolean('allow_api_bulk_arrange_shipment')->default(false)->after('allow_api_arrange_shipment');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('stores', 'allow_api_bulk_arrange_shipment')) {
            Schema::table('stores', function (Blueprint $table) {
                $table->dropColumn('allow_api_bulk_arrange_shipment');
            });
        }
    }
};
