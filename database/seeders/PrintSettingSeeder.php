<?php

namespace Database\Seeders;

use App\Models\PrintSetting;
use Illuminate\Database\Seeder;

class PrintSettingSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            [
                'printer_name' => 'Zebra ZD220 (label)',
                'document_type' => 'label_resi',
                'document_label' => 'Label resi',
                'paper_size' => '100 x 150 mm',
                'orientation' => 'portrait',
                'station' => 'Packing 1, 2, 3',
                'status' => 'connected',
                'is_default' => true,
                'is_active' => true,
            ],
            [
                'printer_name' => 'Zebra ZD220 (label)',
                'document_type' => 'label_barcode',
                'document_label' => 'Label barcode produk',
                'paper_size' => '50 x 30 mm',
                'orientation' => 'landscape',
                'station' => 'Stok',
                'status' => 'connected',
                'is_default' => true,
                'is_active' => true,
            ],
            [
                'printer_name' => 'Xprinter XP-80 (thermal)',
                'document_type' => 'slip_packing',
                'document_label' => 'Slip Rincian Barang',
                'paper_size' => '80 mm (roll)',
                'orientation' => 'portrait',
                'station' => 'Antrean',
                'status' => 'connected',
                'is_default' => true,
                'is_active' => true,
            ],
            [
                'printer_name' => 'HP LaserJet (kantor)',
                'document_type' => 'laporan_rekap',
                'document_label' => 'Laporan, rekap',
                'paper_size' => 'A4',
                'orientation' => 'portrait',
                'station' => 'Admin',
                'status' => 'offline',
                'is_default' => true,
                'is_active' => true,
            ],
        ];

        foreach ($defaults as $item) {
            PrintSetting::updateOrCreate(
                [
                    'document_type' => $item['document_type'],
                    'station' => $item['station'],
                ],
                $item
            );
        }
    }
}
