<?php

namespace Tests\Feature\DualMode;

use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StoreCredentialEncryptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_api_credentials_are_encrypted_in_database_and_hidden_from_serialization(): void
    {
        $secretPayload = [
            'access_token' => 'shp_live_access_token_secret_12345',
            'refresh_token' => 'shp_live_refresh_token_secret_67890',
            'partner_key' => 'super_secret_partner_key',
        ];

        $store = Store::create([
            'name' => 'Toko API Terenkripsi',
            'platform' => 'shopee',
            'sync_mode' => 'api_active',
            'external_shop_id' => '123456789',
            'credentials_encrypted' => $secretPayload,
            'is_active' => true,
        ]);

        // Raw value in DB must be ciphertext, never plaintext JSON or secret substrings
        $rawColumn = DB::table('stores')->where('id', $store->id)->value('credentials_encrypted');

        $this->assertIsString($rawColumn);
        $this->assertStringNotContainsString('shp_live_access_token_secret_12345', $rawColumn);
        $this->assertStringNotContainsString('shp_live_refresh_token_secret_67890', $rawColumn);
        $this->assertStringNotContainsString('super_secret_partner_key', $rawColumn);

        // Decryption via model attribute works transparently
        $freshStore = Store::findOrFail($store->id);
        $this->assertSame($secretPayload, $freshStore->credentials_encrypted);

        // Serialization (toArray / toJson) must NOT leak credentials_encrypted
        $arrayOutput = $freshStore->toArray();
        $jsonOutput = $freshStore->toJson();

        $this->assertArrayNotHasKey('credentials_encrypted', $arrayOutput);
        $this->assertStringNotContainsString('shp_live_access_token_secret_12345', $jsonOutput);
        $this->assertStringNotContainsString('shp_live_refresh_token_secret_67890', $jsonOutput);
        $this->assertStringNotContainsString('super_secret_partner_key', $jsonOutput);
    }
}
