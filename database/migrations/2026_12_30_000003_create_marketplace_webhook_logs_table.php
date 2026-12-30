<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketplace_webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 30)->index();
            $table->foreignId('store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->string('event_code', 50)->index();
            $table->string('idempotency_key', 120)->unique();
            $table->string('payload_hash', 64)->index();
            $table->string('status', 30)->default('pending')->index();
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_webhook_logs');
    }
};
