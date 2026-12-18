<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('couriers', function (Blueprint $table) {
            $table->id();
            $table->string('official_name', 100)->unique();
            $table->json('aliases')->nullable();
            $table->json('pickup_sessions')->nullable(); // e.g., ["12:00", "16:00"]
            $table->unsignedSmallInteger('ready_before_minutes')->default(60);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('couriers');
    }
};
