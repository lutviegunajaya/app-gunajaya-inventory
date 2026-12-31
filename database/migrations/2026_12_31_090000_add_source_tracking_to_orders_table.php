<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('orders', 'last_updated_source')) {
                $table->string('last_updated_source', 50)->nullable()->after('data_source');
            }
            if (! Schema::hasColumn('orders', 'last_source_updated_at')) {
                $table->timestamp('last_source_updated_at')->nullable()->after('last_updated_source');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            if (Schema::hasColumn('orders', 'last_source_updated_at')) {
                $table->dropColumn('last_source_updated_at');
            }
            if (Schema::hasColumn('orders', 'last_updated_source')) {
                $table->dropColumn('last_updated_source');
            }
        });
    }
};
