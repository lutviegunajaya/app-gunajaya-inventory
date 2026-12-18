<?php

namespace Tests\Feature\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_change_password_page_can_be_rendered(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/ganti-password');

        $response->assertStatus(200);
    }

    public function test_user_can_change_password_and_audit_log_is_recorded(): void
    {
        $user = User::factory()->create([
            'username' => 'admin_utama',
            'role' => 'admin',
            'must_change_password' => true,
        ]);

        $response = $this->actingAs($user)->put('/ganti-password', [
            'current_password' => 'password',
            'password' => 'Rahasia123',
            'password_confirmation' => 'Rahasia123',
            'logout_other_devices' => true,
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));

        $user->refresh();
        $this->assertTrue(Hash::check('Rahasia123', $user->password));
        $this->assertFalse($user->must_change_password);
        $this->assertEquals(0, $user->failed_login_attempts);

        $log = AuditLog::where('table_name', 'users')
            ->where('record_id', $user->id)
            ->where('action', 'change_password')
            ->first();

        $this->assertNotNull($log);
        $this->assertArrayNotHasKey('password', $log->new_values ?? []);
        $this->assertTrue($log->new_values['logout_other_devices'] ?? false);
    }

    public function test_password_must_meet_complexity_and_not_match_username(): void
    {
        $user = User::factory()->create([
            'username' => 'csuser123',
        ]);

        // Too short & missing number
        $this->actingAs($user)->put('/ganti-password', [
            'current_password' => 'password',
            'password' => 'abcdefg',
            'password_confirmation' => 'abcdefg',
        ])->assertSessionHasErrors('password');

        // Same as username
        $this->actingAs($user)->put('/ganti-password', [
            'current_password' => 'password',
            'password' => 'csuser123',
            'password_confirmation' => 'csuser123',
        ])->assertSessionHasErrors('password');

        // Same as old password
        $this->actingAs($user)->put('/ganti-password', [
            'current_password' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('password');
    }

    public function test_wrong_current_password_5_times_locks_account_and_logs_out(): void
    {
        $user = User::factory()->create();

        for ($i = 1; $i <= 4; $i++) {
            $this->actingAs($user)->put('/ganti-password', [
                'current_password' => 'salah-terus',
                'password' => 'Baru12345',
                'password_confirmation' => 'Baru12345',
            ])->assertSessionHasErrors('current_password');
        }

        $fifth = $this->actingAs($user)->put('/ganti-password', [
            'current_password' => 'salah-terus',
            'password' => 'Baru12345',
            'password_confirmation' => 'Baru12345',
        ]);

        $fifth->assertRedirect(route('login', absolute: false));
        $this->assertGuest();

        $user->refresh();
        $this->assertNotNull($user->locked_until);
        $this->assertTrue($user->locked_until->isFuture());
    }
}
