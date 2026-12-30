<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->string('sync_mode', 30)->default('manual_only')->after('platform')->index();
            $table->string('external_shop_id', 100)->nullable()->after('sync_mode');
            $table->text('credentials_encrypted')->nullable()->after('external_shop_id');
            $table->timestamp('access_token_expires_at')->nullable()->after('credentials_encrypted');
            $table->timestamp('refresh_token_expires_at')->nullable()->after('access_token_expires_at');
            $table->timestamp('auth_expire_at')->nullable()->after('refresh_token_expires_at');
            $table->timestamp('last_synced_at')->nullable()->after('auth_expire_at');
            $table->string('sync_status', 30)->default('idle')->after('last_synced_at')->index();

            $table->unique(['platform', 'external_shop_id'], 'stores_platform_external_shop_unique');
        });
    }

    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropUnique('stores_platform_external_shop_unique');
            $table->dropIndex(['sync_mode']);
            $table->dropIndex(['sync_status']);
            $table->dropColumn([
                'sync_mode',
                'external_shop_id',
                'credentials_encrypted',
                'access_token_expires_at',
                'refresh_token_expires_at',
                'auth_expire_at',
                'last_synced_at',
                'sync_status',
            ]);
        });
    }
};
