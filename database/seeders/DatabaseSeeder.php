<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            AdminSeeder::class,
            StoreSeeder::class,
            CourierSeeder::class,
            FeeSettingSeeder::class,
            AppSettingSeeder::class,
            PrintSettingSeeder::class,
        ]);
    }
}
