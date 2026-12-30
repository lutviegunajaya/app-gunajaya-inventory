<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('data_source', 30)->default('manual_input')->after('catatan')->index();
            $table->string('marketplace_status', 50)->nullable()->after('data_source')->index();
            $table->string('shipping_label_path', 255)->nullable()->after('no_resi');
            $table->timestamp('ship_by_date')->nullable()->after('shipping_label_path');

            $table->boolean('rts_flag')->default(false)->after('marketplace_status_changed_at')->index();
            $table->timestamp('rts_detected_at')->nullable()->after('rts_flag');
            $table->string('rts_followup_status', 30)->nullable()->after('rts_detected_at')->index();

            // Kolom rekonsiliasi escrow API terpisah (tidak menimpa laba analitik internal)
            $table->decimal('escrow_gross', 15, 2)->nullable()->after('margin_pct');
            $table->decimal('escrow_fees', 15, 2)->nullable()->after('escrow_gross');
            $table->decimal('escrow_payout_actual', 15, 2)->nullable()->after('escrow_fees');
            $table->decimal('escrow_diff_amount', 15, 2)->nullable()->after('escrow_payout_actual');
            $table->timestamp('escrow_reconciled_at')->nullable()->after('escrow_diff_amount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['data_source']);
            $table->dropIndex(['marketplace_status']);
            $table->dropIndex(['rts_flag']);
            $table->dropIndex(['rts_followup_status']);
            $table->dropColumn([
                'data_source',
                'marketplace_status',
                'shipping_label_path',
                'ship_by_date',
                'rts_flag',
                'rts_detected_at',
                'rts_followup_status',
                'escrow_gross',
                'escrow_fees',
                'escrow_payout_actual',
                'escrow_diff_amount',
                'escrow_reconciled_at',
            ]);
        });
    }
};
