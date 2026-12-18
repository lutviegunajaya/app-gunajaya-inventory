<?php

namespace Database\Seeders;

use App\Models\Courier;
use Illuminate\Database\Seeder;

class CourierSeeder extends Seeder
{
    public function run(): void
    {
        $couriers = [
            [
                'official_name' => 'SPX',
                'aliases' => ['SPX Express', 'Shopee Express', 'SPX Standard', 'SPX Hemat'],
                'pickup_sessions' => ['12:00', '16:00'],
                'ready_before_minutes' => 60,
                'is_active' => true,
            ],
            [
                'official_name' => 'JNE',
                'aliases' => ['JNE Express', 'JNE Reguler', 'JNE YES', 'JNE Trucking', 'JTR'],
                'pickup_sessions' => ['12:00', '16:00'],
                'ready_before_minutes' => 60,
                'is_active' => true,
            ],
            [
                'official_name' => 'J&T',
                'aliases' => ['J&T Express', 'JNT', 'J&T Cargo', 'J&T Economy'],
                'pickup_sessions' => ['12:00', '16:00'],
                'ready_before_minutes' => 60,
                'is_active' => true,
            ],
            [
                'official_name' => 'SiCepat',
                'aliases' => ['SiCepat Ekspres', 'SiCepat Reg', 'SiCepat HALU', 'SiCepat Gokil'],
                'pickup_sessions' => ['16:00'],
                'ready_before_minutes' => 60,
                'is_active' => true,
            ],
            [
                'official_name' => 'AnterAja',
                'aliases' => ['Anter Aja', 'AnterAja Reguler', 'AnterAja Economy'],
                'pickup_sessions' => ['16:00'],
                'ready_before_minutes' => 60,
                'is_active' => true,
            ],
            [
                'official_name' => 'Ninja Xpress',
                'aliases' => ['Ninja Van', 'Ninja'],
                'pickup_sessions' => ['16:00'],
                'ready_before_minutes' => 60,
                'is_active' => true,
            ],
            [
                'official_name' => 'ID Express',
                'aliases' => ['IDE', 'IDExpress'],
                'pickup_sessions' => ['16:00'],
                'ready_before_minutes' => 60,
                'is_active' => true,
            ],
            [
                'official_name' => 'Pos Indonesia',
                'aliases' => ['Pos Aja', 'Pos Kilat Khusus'],
                'pickup_sessions' => ['16:00'],
                'ready_before_minutes' => 60,
                'is_active' => true,
            ],
            [
                'official_name' => 'GoSend',
                'aliases' => ['Go-Send', 'GoSend Instant', 'GoSend Same Day'],
                'pickup_sessions' => ['12:00', '16:00'],
                'ready_before_minutes' => 30,
                'is_active' => true,
            ],
            [
                'official_name' => 'GrabExpress',
                'aliases' => ['Grab Express', 'Grab Instant', 'Grab Same Day'],
                'pickup_sessions' => ['12:00', '16:00'],
                'ready_before_minutes' => 30,
                'is_active' => true,
            ],
        ];

        foreach ($couriers as $courier) {
            Courier::updateOrCreate(
                ['official_name' => $courier['official_name']],
                $courier
            );
        }
    }
}
