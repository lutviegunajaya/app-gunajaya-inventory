<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_stores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('role_context', 30); // cs, operator_iklan
            $table->timestamps();

            // 1 toko hanya dipegang 1 CS dan 1 Operator Iklan
            $table->unique(['store_id', 'role_context']);
            $table->unique(['user_id', 'store_id', 'role_context']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_stores');
    }
};
