<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['username' => 'admin'],
            [
                'name' => 'Administrator',
                'email' => 'admin@gunajaya.local',
                'password' => Hash::make('password123'),
                'role' => 'admin',
                'is_active' => true,
                'must_change_password' => false,
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ]
        );
    }
}
