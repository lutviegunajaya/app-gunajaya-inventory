import { type NavGroup, type UserRole } from '@/types';
import {
    AlertTriangle,
    BarChart3,
    Boxes,
    ClipboardList,
    FileSpreadsheet,
    History,
    LayoutGrid,
    Megaphone,
    Package,
    PlusCircle,
    Printer,
    RotateCcw,
    Settings,
    ShoppingBag,
    Store,
    Truck,
    Users,
    Warehouse,
} from 'lucide-react';

export function getNavigationForRole(role: UserRole): NavGroup[] {
    switch (role) {
        case 'admin':
            return [
                {
                    title: 'Utama',
                    items: [
                        { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid },
                        { title: 'Penjualan', url: '/penjualan', icon: ShoppingBag },
                        { title: 'Order Peringatan', url: '/order-peringatan', icon: AlertTriangle },
                        { title: 'Katalog Produk', url: '/produk', icon: Package },
                    ],
                },
                {
                    title: 'Gudang & Stok',
                    items: [
                        { title: 'Antrean Gudang', url: '/gudang/antrean', icon: ClipboardList },
                        { title: 'Serah Terima Kurir', url: '/gudang/serah-terima', icon: Truck },
                        { title: 'Stok', url: '/gudang/stok', icon: Warehouse },
                        { title: 'Retur Masuk', url: '/gudang/retur-masuk', icon: RotateCcw },
                    ],
                },
                {
                    title: 'Iklan & Laporan',
                    items: [
                        { title: 'Iklan', url: '/iklan', icon: Megaphone },
                        { title: 'Laporan & Audit', url: '/laporan/keuangan', icon: BarChart3 },
                        { title: 'Riwayat Serah Terima', url: '/laporan/riwayat-serah-terima', icon: History },
                        { title: 'Laporan Mingguan Iklan', url: '/iklan/laporan-mingguan', icon: FileSpreadsheet },
                        { title: 'Laporan Retur', url: '/laporan/retur', icon: RotateCcw },
                    ],
                },
                {
                    title: 'Pengaturan',
                    items: [
                        { title: 'Pengguna & Toko', url: '/pengaturan/pengguna', icon: Users },
                        { title: 'Pengaturan Biaya', url: '/pengaturan/biaya', icon: Settings },
                        { title: 'Kurir & Alias', url: '/pengaturan/kurir', icon: Truck },
                        { title: 'Pengaturan Printer', url: '/pengaturan/printer', icon: Printer },
                    ],
                },
            ];

        case 'cs':
            return [
                {
                    title: 'Menu CS',
                    items: [
                        { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid },
                        { title: 'Katalog Produk', url: '/produk', icon: Package },
                        { title: 'Buat Order', url: '/order/buat', icon: PlusCircle },
                        { title: 'Bulk Order', url: '/order/bulk', icon: FileSpreadsheet },
                        { title: 'Penjualan', url: '/penjualan', icon: ShoppingBag },
                        { title: 'Laporan Toko', url: '/laporan/toko', icon: Store },
                    ],
                },
            ];

        case 'gudang':
            return [
                {
                    title: 'Operasional Gudang',
                    items: [
                        { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid },
                        { title: 'Antrean Gudang', url: '/gudang/antrean', icon: ClipboardList },
                        { title: 'Serah Terima Kurir', url: '/gudang/serah-terima', icon: Truck },
                        { title: 'Stok', url: '/gudang/stok', icon: Boxes },
                        { title: 'Retur Masuk', url: '/gudang/retur-masuk', icon: RotateCcw },
                        { title: 'Katalog Produk', url: '/produk', icon: Package },
                    ],
                },
            ];

        case 'operator_iklan':
            return [
                {
                    title: 'Menu Operator Iklan',
                    items: [
                        { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid },
                        { title: 'Iklan', url: '/iklan', icon: Megaphone },
                        { title: 'Rekap Toko', url: '/iklan/rekap-toko', icon: Store },
                    ],
                },
            ];
    }
}
