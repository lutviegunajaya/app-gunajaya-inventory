export interface QueueOrderItem {
    id: number;
    product_id: number;
    qty: number;
    scanned_qty: number;
    product: {
        id: number;
        sku: string;
        name: string;
        barcode: string | null;
        photo_path: string | null;
        packing_notes: string | null;
        location?: {
            id: number;
            code: string;
        } | null;
    } | null;
}

export interface QueueOrder {
    id: number;
    no_pesanan: string;
    no_resi: string | null;
    nama_penerima: string | null;
    catatan: string | null;
    status_gudang: 'menunggu_packing' | 'proses_packing' | 'diterima_kurir';
    status_pesanan: string;
    pickup_session: string | null;
    tanggal: string;
    created_at: string;
    store: {
        id: number;
        name: string;
        platform: string;
        sync_mode?: string;
    } | null;
    courier: {
        id: number;
        official_name: string;
    } | null;
    items: QueueOrderItem[];
}

export interface PickingListItem {
    product_id: number;
    sku: string;
    name: string;
    photo_path: string | null;
    rack_code: string;
    total_qty: number;
}

export interface PickingListPerOrder {
    id: number;
    no_pesanan: string;
    store_name: string;
    courier_name: string;
    status_gudang: string;
    items: {
        sku: string;
        name: string;
        rack_code: string;
        qty: number;
    }[];
}

export interface PickingListData {
    items: PickingListItem[];
    per_order: PickingListPerOrder[];
    summary: {
        order_count: number;
        unique_sku_count: number;
        total_pcs: number;
    };
}
