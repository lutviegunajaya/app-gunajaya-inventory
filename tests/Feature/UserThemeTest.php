<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_update_theme(): void
    {
        $this->patch('/user/theme', ['theme' => 'dark'])
            ->assertRedirect('/login');
    }

    public function test_each_role_can_update_their_own_theme_independently(): void
    {
        $admin = User::factory()->create(['role' => Role::Admin->value, 'theme' => 'light']);
        $cs = User::factory()->create(['role' => Role::Cs->value, 'theme' => 'light']);
        $operator = User::factory()->create(['role' => Role::OperatorIklan->value, 'theme' => 'light']);
        $gudang = User::factory()->create(['role' => Role::Gudang->value, 'theme' => 'light']);

        $this->actingAs($admin)
            ->patch('/user/theme', ['theme' => 'dark'])
            ->assertRedirect();

        $this->assertSame('dark', $admin->fresh()->theme);
        $this->assertSame('light', $cs->fresh()->theme);
        $this->assertSame('light', $operator->fresh()->theme);
        $this->assertSame('light', $gudang->fresh()->theme);

        $this->actingAs($gudang)
            ->patch('/user/theme', ['theme' => 'dark'])
            ->assertRedirect();

        $this->assertSame('dark', $gudang->fresh()->theme);
        $this->assertSame('light', $cs->fresh()->theme);
    }

    public function test_theme_validation_rejects_invalid_values(): void
    {
        $user = User::factory()->create(['role' => Role::Cs->value, 'theme' => 'light']);

        $this->actingAs($user)
            ->patch('/user/theme', ['theme' => 'system'])
            ->assertSessionHasErrors('theme');

        $this->assertSame('light', $user->fresh()->theme);
    }
}
