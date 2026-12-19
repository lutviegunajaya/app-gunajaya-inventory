<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\PrintSetting;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use App\Services\CourierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UsersStoresCouriersPrintersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create([
            'role' => Role::Admin->value,
            'must_change_password' => false,
        ]);
    }

    public function test_admin_can_create_user_reset_password_and_soft_deactivate(): void
    {
        $response = $this->actingAs($this->admin)->post('/pengaturan/pengguna', [
            'name' => 'Agung CS',
            'username' => 'agungcs',
            'role' => Role::Cs->value,
            'temporary_password' => 'TempPass123',
            'store_ids' => [],
        ]);

        $response->assertRedirect();
        $user = User::where('username', 'agungcs')->firstOrFail();
        $this->assertTrue($user->must_change_password);
        $this->assertTrue($user->is_active);

        $this->actingAs($this->admin)
            ->post("/pengaturan/pengguna/{$user->id}/reset-password", [
                'temporary_password' => 'NewTemp456',
            ])
            ->assertRedirect();

        $resetLog = AuditLog::where('action', 'user.password_reset')->where('record_id', $user->id)->first();
        $this->assertNotNull($resetLog);
        $this->assertStringNotContainsString('NewTemp456', json_encode($resetLog->new_values));

        $this->actingAs($this->admin)
            ->post("/pengaturan/pengguna/{$user->id}/toggle")
            ->assertRedirect();

        $this->assertFalse($user->fresh()->is_active);
    }

    public function test_one_store_allows_only_one_cs_and_rejects_duplicate_assignment(): void
    {
        $cs1 = User::factory()->create(['username' => 'cs1', 'role' => Role::Cs->value, 'must_change_password' => false]);
        $cs2 = User::factory()->create(['username' => 'cs2', 'role' => Role::Cs->value, 'must_change_password' => false]);
        $store = Store::create(['name' => 'Arshad Motor', 'platform' => 'shopee', 'is_active' => true]);

        UserStore::create([
            'user_id' => $cs1->id,
            'store_id' => $store->id,
            'role_context' => Role::Cs->value,
        ]);

        $response = $this->actingAs($this->admin)->put("/pengaturan/pengguna/{$cs2->id}", [
            'name' => $cs2->name,
            'username' => $cs2->username,
            'role' => Role::Cs->value,
            'store_ids' => [$store->id],
        ]);

        $response->assertSessionHasErrors('store_ids');
        $this->assertSame(
            $cs1->id,
            (int) UserStore::where('store_id', $store->id)->where('role_context', Role::Cs->value)->value('user_id'),
        );

        $this->actingAs($this->admin)->post("/pengaturan/toko/{$store->id}/penugasan", [
            'cs_id' => $cs2->id,
            'operator_id' => null,
        ])->assertRedirect();

        $this->assertSame(
            $cs2->id,
            (int) UserStore::where('store_id', $store->id)->where('role_context', Role::Cs->value)->value('user_id'),
        );
        $this->assertTrue(AuditLog::where('action', 'store.reassigned')->where('record_id', $store->id)->exists());
    }

    public function test_courier_aliases_must_be_unique_across_couriers_and_resolve_case_insensitively(): void
    {
        $this->actingAs($this->admin)->post('/pengaturan/kurir', [
            'official_name' => 'SPX',
            'aliases' => ['SPX Express', 'Shopee Express'],
            'pickup_sessions' => ['12:00', '16:00'],
            'ready_before_minutes' => 60,
        ])->assertRedirect();

        $duplicateResponse = $this->actingAs($this->admin)->post('/pengaturan/kurir', [
            'official_name' => 'J&T',
            'aliases' => ['spx express'],
            'pickup_sessions' => ['12:00'],
            'ready_before_minutes' => 60,
        ]);

        $duplicateResponse->assertSessionHasErrors('aliases');

        $courierService = app(CourierService::class);
        $resolved = $courierService->resolveCourierByName('  shopee express ');
        $this->assertNotNull($resolved);
        $this->assertSame('SPX', $resolved->official_name);
    }

    public function test_print_settings_enforce_one_default_printer_per_document_type_and_station(): void
    {
        $this->actingAs($this->admin)->post('/pengaturan/printer', [
            'printer_name' => 'Zebra ZD220 (Meja 1)',
            'document_type' => 'label_resi',
            'document_label' => 'Label resi',
            'paper_size' => '100 x 150 mm',
            'orientation' => 'portrait',
            'station' => 'Packing 1',
            'is_default' => true,
        ])->assertRedirect();

        $this->actingAs($this->admin)->post('/pengaturan/printer', [
            'printer_name' => 'Xprinter XP-420B (Meja 1)',
            'document_type' => 'label_resi',
            'document_label' => 'Label resi',
            'paper_size' => '100 x 150 mm',
            'orientation' => 'portrait',
            'station' => 'Packing 1',
            'is_default' => true,
        ])->assertRedirect();

        $first = PrintSetting::where('printer_name', 'Zebra ZD220 (Meja 1)')->firstOrFail();
        $second = PrintSetting::where('printer_name', 'Xprinter XP-420B (Meja 1)')->firstOrFail();

        $this->assertFalse($first->is_default);
        $this->assertTrue($second->is_default);
    }
}
