<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_with_username_and_password(): void
    {
        $user = User::factory()->create([
            'username' => 'cs_budi',
            'role' => 'cs',
        ]);

        $response = $this->post('/login', [
            'username' => 'cs_budi',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_inactive_users_cannot_authenticate(): void
    {
        User::factory()->create([
            'username' => 'nonaktif',
            'is_active' => false,
        ]);

        $response = $this->post('/login', [
            'username' => 'nonaktif',
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('username');
    }

    public function test_account_is_locked_for_15_minutes_after_5_failed_attempts(): void
    {
        $user = User::factory()->create([
            'username' => 'gudang_andi',
            'role' => 'gudang',
        ]);

        for ($i = 1; $i <= 5; $i++) {
            $response = $this->post('/login', [
                'username' => 'gudang_andi',
                'password' => 'wrong-password',
            ]);
            $response->assertSessionHasErrors('username');
        }

        $user->refresh();
        $this->assertEquals(5, $user->failed_login_attempts);
        $this->assertNotNull($user->locked_until);
        $this->assertTrue($user->locked_until->isFuture());

        // Even with the correct password, login is blocked while locked
        $lockedResponse = $this->post('/login', [
            'username' => 'gudang_andi',
            'password' => 'password',
        ]);

        $this->assertGuest();
        $lockedResponse->assertSessionHasErrors('username');
    }

    public function test_user_with_temporary_password_is_redirected_to_change_password(): void
    {
        $user = User::factory()->create([
            'username' => 'iklan_siti',
            'role' => 'operator_iklan',
            'must_change_password' => true,
        ]);

        $response = $this->post('/login', [
            'username' => 'iklan_siti',
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('password.change', absolute: false));

        $dashboardResponse = $this->get('/dashboard');
        $dashboardResponse->assertRedirect(route('password.change', absolute: false));
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }
}
