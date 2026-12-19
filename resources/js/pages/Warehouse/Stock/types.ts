export interface StockProduct {
    id: number;
    sku: string;
    name: string;
    barcode: string | null;
    hpp: number;
    stock_physical: number;
    stock_reserved: number;
    stock_available: number;
    stock_min: number;
    location_code: string;
    unit: string;
}

export interface StockLocation {
    id: number;
    code: string;
    zone: string;
    rack: string;
    level: string;
}

export interface StockMovementRow {
    id: number;
    created_at_wib: string;
    type: string;
    type_label: string;
    product_id: number;
    sku: string;
    product_name: string;
    qty: number;
    balance_physical_after: number;
    balance_reserved_after: number;
    user_name: string;
    reason: string;
}

export interface StockOpnameHistoryRow {
    id: number;
    opname_date: string | null;
    sku: string | null;
    product_name: string | null;
    system_qty: number;
    physical_qty: number;
    diff_qty: number;
    reason: string | null;
    user_name: string;
}

export interface PaginatedMovements {
    data: StockMovementRow[];
    current_page: number;
    last_page: number;
    total: number;
    links: Array<{ url: string | null; label: string; active: boolean }>;
}
