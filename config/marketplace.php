<?php

return [
    'auth_expire_warning_days' => (int) env('MARKETPLACE_AUTH_EXPIRE_WARNING_DAYS', 14),
    'label_retention_days' => (int) env('MARKETPLACE_LABEL_RETENTION_DAYS', 14),

    'maintenance_window' => [
        'timezone' => 'Asia/Jakarta',
        'start' => '02:30',
        'end' => '03:45',
    ],

    'webhook' => [
        'rate_limit_per_minute' => (int) env('MARKETPLACE_WEBHOOK_RATE_LIMIT', 120),
        'queue' => env('MARKETPLACE_WEBHOOK_QUEUE', 'default'),
    ],

    'shopee' => [
        'partner_id' => env('SHOPEE_PARTNER_ID'),
        'partner_key' => env('SHOPEE_PARTNER_KEY'),
        'base_url' => env('SHOPEE_BASE_URL', 'https://partner.shopeemobile.com'),
        'redirect_uri' => env('SHOPEE_REDIRECT_URI'),
        'webhook_secret' => env('SHOPEE_WEBHOOK_SECRET', env('SHOPEE_PARTNER_KEY')),
        'timeout' => (int) env('SHOPEE_API_TIMEOUT', 15),
    ],

    'tiktok' => [
        'app_key' => env('TIKTOK_APP_KEY'),
        'app_secret' => env('TIKTOK_APP_SECRET'),
        'base_url' => env('TIKTOK_BASE_URL', 'https://open-api.tiktokglobalshop.com'),
        'auth_url' => env('TIKTOK_AUTH_URL', 'https://auth.tiktok-shops.com'),
        'redirect_uri' => env('TIKTOK_REDIRECT_URI'),
        'webhook_secret' => env('TIKTOK_WEBHOOK_SECRET', env('TIKTOK_APP_SECRET')),
        'timeout' => (int) env('TIKTOK_API_TIMEOUT', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Import CSV/XLSX Header Aliases (Shopee Seller Centre & TikTok Seller Center)
    |--------------------------------------------------------------------------
    | Semua kunci dinormalisasi (trim, lowercase, spasi/titik/tanda hubung -> _)
    | sebelum dicocokkan ke field internal bulk order.
    */
    'import_header_aliases' => [
        'toko' => ['toko', 'nama_toko', 'shop_name', 'store', 'store_name'],
        'no_pesanan' => ['no_pesanan', 'nomor_pesanan', 'order_id', 'order_sn', 'no_order', 'order_number'],
        'sku' => ['sku', 'nomor_referensi_sku', 'sku_induk', 'seller_sku', 'sku_reference_no'],
        'qty' => ['qty', 'jumlah', 'quantity', 'jumlah_produk'],
        'harga_jual' => [
            'harga_jual',
            'harga_setelah_diskon',
            'total_harga_produk',
            'sku_subtotal_after_discount',
            'sku_unit_original_price',
            'order_amount',
            'deal_price',
        ],
        'nama_penerima' => ['nama_penerima', 'recipient', 'penerima', 'recipient_name', 'buyer_name'],
        'kurir' => ['kurir', 'opsi_pengiriman', 'shipping_provider_name', 'jasa_kirim', 'shipping_provider'],
        'no_resi' => ['no_resi', 'tracking_id', 'tracking_number', 'nomor_resi', 'awb'],
        'catatan' => ['catatan', 'catatan_dari_pembeli', 'buyer_message', 'note', 'buyer_note'],
    ],
];
