<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'label_print_count')) {
                $table->unsignedInteger('label_print_count')->default(0)->after('label_locked');
            }
            if (! Schema::hasColumn('orders', 'label_last_printed_at')) {
                $table->timestamp('label_last_printed_at')->nullable()->after('label_print_count');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('orders', 'label_print_count') ? 'label_print_count' : null,
                Schema::hasColumn('orders', 'label_last_printed_at') ? 'label_last_printed_at' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
