<?php

namespace Database\Seeders;

use App\Models\Store;
use Illuminate\Database\Seeder;

class StoreSeeder extends Seeder
{
    public function run(): void
    {
        $stores = [
            [
                'name' => 'Gunajaya Official Shopee',
                'platform' => 'shopee',
                'is_active' => true,
            ],
            [
                'name' => 'Gunajaya Official TikTok',
                'platform' => 'tiktok_shop',
                'is_active' => true,
            ],
        ];

        foreach ($stores as $store) {
            Store::updateOrCreate(
                ['name' => $store['name']],
                $store
            );
        }
    }
}
