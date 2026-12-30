export interface StoreFeeSetting {
    platform_fee_pct: number;
    marketplace_fixed_fee: number;
    packing_fee: number;
    ad_benchmark_pct: number;
    return_benchmark_pct: number;
    target_margin_pct: number;
}

export interface StoreWithFees {
    id: number;
    name: string;
    platform: string;
    sync_mode?: string;
    fee_setting: StoreFeeSetting;
    thresholds: {
        before_ad_sync: number;
        after_ad_sync: number;
    };
}

export interface CourierOption {
    id: number;
    official_name: string;
    pickup_sessions?: string[];
}

export interface WholesaleTier {
    tier: number;
    label: string;
    min_qty: number;
    max_qty: number | null;
    display_qty: string;
    price_per_pcs: number;
    is_default: boolean;
}

export interface LookupProduct {
    id: number;
    sku: string;
    name: string;
    barcode: string | null;
    photo_path: string | null;
    location_code: string;
    hpp: number;
    stock_physical: number;
    stock_reserved: number;
    stock_available: number;
    suggested_price: number;
    is_wholesale: boolean;
    default_min_qty: number;
    tiers: WholesaleTier[];
}

export interface OrderCartItem {
    product_id: number;
    sku: string;
    name: string;
    photo_path: string | null;
    location_code: string;
    stock_available: number;
    hpp_snapshot: number;
    qty: number;
    harga_jual_per_pcs: number;
    suggested_price: number;
    is_wholesale?: boolean;
    default_min_qty?: number;
    is_existing?: boolean;
}
