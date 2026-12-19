<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_settings', function (Blueprint $table) {
            $table->id();
            $table->string('printer_name', 120);
            $table->string('document_type', 80)->index();
            $table->string('document_label', 120);
            $table->string('paper_size', 60);
            $table->string('orientation', 20)->default('portrait');
            $table->string('station', 80);
            $table->string('status', 20)->default('connected');
            $table->boolean('is_default')->default(true);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_settings');
    }
};
