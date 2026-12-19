import { BarcodeGraphic } from '@/components/barcode-graphic';
import { EmptyState } from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { formatDateWIB, formatRupiah } from '@/utils/format';
import { Head, Link, router } from '@inertiajs/react';
import { Download, Edit3, History, PackageOpen, Printer, X } from 'lucide-react';
import { useState } from 'react';

interface ProductTier {
    tier: number;
    label: string;
    min_qty: number;
    max_qty: number | null;
    price_per_pcs: number;
    is_default: boolean;
}

interface ProductDetail {
    id: number;
    sku: string;
    name: string;
    category: string | null;
    barcode: string | null;
    photo_url: string | null;
    location_code: string;
    stock_physical: number;
    stock_reserved: number;
    stock_available: number;
    stock_min: number;
    unit: string;
    weight_g: number | null;
    dimensions_cm: string | null;
    packing_notes: string | null;
    hpp: number;
    suggested_price: number;
    is_wholesale: boolean;
    tiers: ProductTier[];
    is_active: boolean;
}

interface ReceiptRow {
    id: number;
    date: string | null;
    type: string;
    type_label: string;
    qty: number;
    buy_hpp: number | null;
    supplier: string | null;
    user_name: string;
    balance_after: number;
    reason: string | null;
}

interface HppHistoryRow {
    id: number;
    date: string | null;
    source: string;
    source_label: string;
    old_hpp: number;
    new_hpp: number;
    status: string;
    reference_note: string | null;
    supplier: string | null;
    recorded_by_name: string;
    applied_by_name: string;
}

interface StockCardRow {
    id: number;
    date: string | null;
    type: string;
    type_label: string;
    qty: number;
    balance_physical_after: number;
    balance_reserved_after: number;
    reason: string | null;
    user_name: string;
}

interface ShowProps {
    product: ProductDetail;
    period: string;
    receiptSummary: {
        total_qty: number;
        total_count: number;
    };
    receiptRows: ReceiptRow[];
    hppHistories: HppHistoryRow[];
    stockCard: StockCardRow[];
    wholesaleHppLimit: number;
    canEdit: boolean;
}

function formatDateOnlyWIB(date: string | null): string {
    if (!date) return '-';
    return new Date(date).toLocaleDateString('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

export default function ProductShow({
    product,
    period,
    receiptSummary,
    receiptRows,
    hppHistories,
    stockCard,
    wholesaleHppLimit,
    canEdit,
}: ShowProps) {
    const [activeTab, setActiveTab] = useState<'receipts' | 'hpp' | 'card'>('receipts');

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Katalog Produk', href: '/produk' },
        { title: product.name, href: `/produk/${product.id}` },
    ];

    const handlePeriodChange = (nextPeriod: string) => {
        router.get(
            `/produk/${product.id}`,
            { period: nextPeriod },
            { preserveState: true, replace: true },
        );
    };

    const handlePrintLabel = () => {
        window.open(`/produk/cetak-label?ids=${product.id}`, '_blank', 'noopener,noreferrer');
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Preview ${product.name}`} />

            <div className="space-y-4 p-4 md:p-6">
                <Card>
                    <CardContent className="space-y-6 p-6">
                        {/* Header */}
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <div className="flex flex-wrap items-baseline gap-2">
                                    <h1 className="text-xl font-bold text-foreground">
                                        {product.name}
                                    </h1>
                                    <span className="font-mono text-sm text-muted-foreground">
                                        {product.sku}
                                    </span>
                                </div>
                                <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                    <span>{product.category || 'Umum'}</span>
                                    <span>·</span>
                                    <span>{product.unit}</span>
                                    <span>·</span>
                                    {product.is_active ? (
                                        <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                                            Aktif
                                        </Badge>
                                    ) : (
                                        <Badge variant="secondary">Nonaktif</Badge>
                                    )}
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <Button type="button" variant="outline" size="sm" onClick={handlePrintLabel}>
                                    <Printer className="mr-1.5 h-4 w-4" />
                                    Cetak label
                                </Button>
                                {canEdit && (
                                    <Button asChild variant="outline" size="sm">
                                        <Link href={`/produk/${product.id}/ubah`}>
                                            <Edit3 className="mr-1.5 h-4 w-4" />
                                            Ubah produk
                                        </Link>
                                    </Button>
                                )}
                                <Button asChild variant="outline" size="sm">
                                    <Link href="/produk">
                                        <X className="mr-1 h-4 w-4" />
                                        Tutup
                                    </Link>
                                </Button>
                            </div>
                        </div>

                        {/* Top Grid: Photo + Barcode | Specifications */}
                        <div className="grid gap-6 lg:grid-cols-[220px_1fr]">
                            <div className="flex flex-col items-center gap-3">
                                {product.photo_url ? (
                                    <img
                                        src={product.photo_url}
                                        alt={product.name}
                                        className="h-40 w-full rounded-lg border object-cover"
                                    />
                                ) : (
                                    <div className="flex h-40 w-full items-center justify-center rounded-lg border border-dashed bg-muted/40 text-xs text-muted-foreground">
                                        [foto produk]
                                    </div>
                                )}
                                <BarcodeGraphic
                                    value={product.barcode || product.sku}
                                    height={34}
                                />
                            </div>

                            <div className="divide-y rounded-lg border text-sm">
                                <div className="grid grid-cols-1 divide-y sm:grid-cols-2 sm:divide-x sm:divide-y-0">
                                    <div className="flex items-center justify-between px-4 py-2.5">
                                        <span className="text-muted-foreground">Lokasi rak</span>
                                        <span className="font-mono font-semibold">
                                            {product.location_code}
                                        </span>
                                    </div>
                                    <div className="flex items-center justify-between px-4 py-2.5">
                                        <span className="text-muted-foreground">Satuan · berat</span>
                                        <span>
                                            {product.unit}
                                            {product.weight_g ? ` · ${product.weight_g} g` : ''}
                                        </span>
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 divide-y sm:grid-cols-2 sm:divide-x sm:divide-y-0">
                                    <div className="flex items-center justify-between px-4 py-2.5">
                                        <span className="text-muted-foreground">Stok fisik</span>
                                        <span className="tabular-nums">{product.stock_physical}</span>
                                    </div>
                                    <div className="flex items-center justify-between px-4 py-2.5">
                                        <span className="text-muted-foreground">Dimensi</span>
                                        <span>{product.dimensions_cm || '-'}</span>
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 divide-y sm:grid-cols-2 sm:divide-x sm:divide-y-0">
                                    <div className="flex items-center justify-between px-4 py-2.5">
                                        <span className="text-muted-foreground">Stok dipesan</span>
                                        <span className="tabular-nums">{product.stock_reserved}</span>
                                    </div>
                                    <div className="flex items-center justify-between px-4 py-2.5">
                                        <span className="text-muted-foreground">HPP</span>
                                        <span className="font-medium tabular-nums">
                                            {formatRupiah(product.hpp)}
                                        </span>
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 divide-y sm:grid-cols-2 sm:divide-x sm:divide-y-0">
                                    <div className="flex items-center justify-between px-4 py-2.5">
                                        <span className="text-muted-foreground">Stok tersedia</span>
                                        <span
                                            className={cn(
                                                'font-bold tabular-nums',
                                                product.stock_available <= 0 && 'text-red-600',
                                            )}
                                        >
                                            {product.stock_available}
                                        </span>
                                    </div>
                                    <div className="flex items-center justify-between px-4 py-2.5">
                                        <span className="text-muted-foreground">Harga saran</span>
                                        <span className="font-semibold tabular-nums">
                                            {formatRupiah(product.suggested_price)}
                                        </span>
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 divide-y sm:grid-cols-2 sm:divide-x sm:divide-y-0">
                                    <div className="flex items-center justify-between px-4 py-2.5">
                                        <span className="text-muted-foreground">Stok minimum</span>
                                        <span className="tabular-nums">{product.stock_min}</span>
                                    </div>
                                    <div className="flex items-center justify-between gap-2 px-4 py-2.5">
                                        <span className="text-muted-foreground">Tier grosir</span>
                                        <span className="text-right text-xs">
                                            {product.is_wholesale
                                                ? product.tiers
                                                      .map(
                                                          (t) =>
                                                              `T${t.tier} (${t.min_qty}+): ${formatRupiah(t.price_per_pcs)}`,
                                                      )
                                                      .join(' · ')
                                                : `Tidak dipakai (HPP di atas ${formatRupiah(wholesaleHppLimit)})`}
                                        </span>
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                                    <span className="text-muted-foreground">Catatan packing</span>
                                    <span className="text-foreground">
                                        {product.packing_notes || '-'}
                                    </span>
                                </div>
                            </div>
                        </div>

                        {/* Bottom Tabs */}
                        <div className="space-y-4 pt-2">
                            <div className="flex flex-wrap gap-6 border-b">
                                <button
                                    type="button"
                                    onClick={() => setActiveTab('receipts')}
                                    className={cn(
                                        'border-b-2 pb-2.5 text-sm font-medium transition-colors',
                                        activeTab === 'receipts'
                                            ? 'border-blue-600 text-blue-600'
                                            : 'border-transparent text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    Riwayat penambahan stok
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setActiveTab('hpp')}
                                    className={cn(
                                        'border-b-2 pb-2.5 text-sm font-medium transition-colors',
                                        activeTab === 'hpp'
                                            ? 'border-blue-600 text-blue-600'
                                            : 'border-transparent text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    Riwayat HPP
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setActiveTab('card')}
                                    className={cn(
                                        'border-b-2 pb-2.5 text-sm font-medium transition-colors',
                                        activeTab === 'card'
                                            ? 'border-blue-600 text-blue-600'
                                            : 'border-transparent text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    Kartu stok
                                </button>
                            </div>

                            {activeTab === 'receipts' && (
                                <div className="space-y-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Select value={period} onValueChange={handlePeriodChange}>
                                                <SelectTrigger className="w-[200px]">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="1m">
                                                        Periode: 1 bulan terakhir
                                                    </SelectItem>
                                                    <SelectItem value="3m">
                                                        Periode: 3 bulan terakhir
                                                    </SelectItem>
                                                    <SelectItem value="6m">
                                                        Periode: 6 bulan terakhir
                                                    </SelectItem>
                                                    <SelectItem value="all">
                                                        Periode: Semua
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>

                                            <Badge className="bg-blue-50 text-blue-700 hover:bg-blue-50">
                                                Total masuk {receiptSummary.total_qty} {product.unit} ·{' '}
                                                {receiptSummary.total_count} kali
                                            </Badge>
                                        </div>

                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => {
                                                window.location.href = `/produk/${product.id}/riwayat-stok/ekspor`;
                                            }}
                                        >
                                            <Download className="mr-1.5 h-3.5 w-3.5" />
                                            Ekspor
                                        </Button>
                                    </div>

                                    {receiptRows.length === 0 ? (
                                        <EmptyState
                                            variant="warehouse"
                                            icon={PackageOpen}
                                            title="Belum ada riwayat penambahan stok"
                                            description="Catatan barang masuk dan penyesuaian stok untuk produk ini akan muncul di sini."
                                        />
                                    ) : (
                                        <div className="overflow-x-auto rounded-lg border">
                                            <table className="w-full text-left text-sm">
                                                <thead className="border-b bg-muted/40 text-xs font-medium text-muted-foreground">
                                                    <tr>
                                                        <th className="px-4 py-2.5">Tanggal</th>
                                                        <th className="px-4 py-2.5">Jenis</th>
                                                        <th className="px-4 py-2.5">Jumlah</th>
                                                        <th className="px-4 py-2.5">HPP beli</th>
                                                        <th className="px-4 py-2.5">Supplier</th>
                                                        <th className="px-4 py-2.5">Petugas</th>
                                                        <th className="px-4 py-2.5">Saldo setelah</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y">
                                                    {receiptRows.map((row) => (
                                                        <tr key={row.id}>
                                                            <td className="px-4 py-2.5 whitespace-nowrap">
                                                                {formatDateOnlyWIB(row.date)}
                                                            </td>
                                                            <td className="px-4 py-2.5">{row.type_label}</td>
                                                            <td
                                                                className={cn(
                                                                    'px-4 py-2.5 font-semibold tabular-nums',
                                                                    row.qty > 0
                                                                        ? 'text-emerald-700'
                                                                        : 'text-red-600',
                                                                )}
                                                            >
                                                                {row.qty > 0 ? `+${row.qty}` : row.qty}
                                                            </td>
                                                            <td className="px-4 py-2.5 tabular-nums">
                                                                {row.buy_hpp !== null
                                                                    ? formatRupiah(row.buy_hpp)
                                                                    : '-'}
                                                            </td>
                                                            <td className="px-4 py-2.5">
                                                                {row.supplier || '-'}
                                                            </td>
                                                            <td className="px-4 py-2.5">{row.user_name}</td>
                                                            <td className="px-4 py-2.5 tabular-nums">
                                                                {row.balance_after}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </div>
                            )}

                            {activeTab === 'hpp' && (
                                <>
                                    {hppHistories.length === 0 ? (
                                        <EmptyState
                                            variant="default"
                                            icon={History}
                                            title="Belum ada riwayat perubahan HPP"
                                            description="Setiap perubahan HPP oleh Admin maupun saran dari barang masuk akan tercatat di sini."
                                        />
                                    ) : (
                                        <div className="overflow-x-auto rounded-lg border">
                                            <table className="w-full text-left text-sm">
                                                <thead className="border-b bg-muted/40 text-xs font-medium text-muted-foreground">
                                                    <tr>
                                                        <th className="px-4 py-2.5">Tanggal (WIB)</th>
                                                        <th className="px-4 py-2.5">Sumber</th>
                                                        <th className="px-4 py-2.5">HPP lama</th>
                                                        <th className="px-4 py-2.5">HPP baru</th>
                                                        <th className="px-4 py-2.5">Status</th>
                                                        <th className="px-4 py-2.5">Referensi</th>
                                                        <th className="px-4 py-2.5">Oleh</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y">
                                                    {hppHistories.map((h) => (
                                                        <tr key={h.id}>
                                                            <td className="px-4 py-2.5 whitespace-nowrap">
                                                                {h.date ? formatDateWIB(h.date) : '-'}
                                                            </td>
                                                            <td className="px-4 py-2.5">{h.source_label}</td>
                                                            <td className="px-4 py-2.5 tabular-nums">
                                                                {formatRupiah(h.old_hpp)}
                                                            </td>
                                                            <td className="px-4 py-2.5 font-semibold tabular-nums">
                                                                {formatRupiah(h.new_hpp)}
                                                            </td>
                                                            <td className="px-4 py-2.5">
                                                                {h.status === 'applied' && (
                                                                    <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                                                                        Diterapkan
                                                                    </Badge>
                                                                )}
                                                                {h.status === 'pending' && (
                                                                    <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100">
                                                                        Menunggu Admin
                                                                    </Badge>
                                                                )}
                                                                {h.status === 'ignored' && (
                                                                    <Badge variant="secondary">Diabaikan</Badge>
                                                                )}
                                                            </td>
                                                            <td className="px-4 py-2.5 text-xs text-muted-foreground">
                                                                {h.reference_note || '-'}
                                                                {h.supplier ? ` · ${h.supplier}` : ''}
                                                            </td>
                                                            <td className="px-4 py-2.5">
                                                                {h.applied_by_name !== '-'
                                                                    ? h.applied_by_name
                                                                    : h.recorded_by_name}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </>
                            )}

                            {activeTab === 'card' && (
                                <>
                                    {stockCard.length === 0 ? (
                                        <EmptyState
                                            variant="warehouse"
                                            title="Kartu stok masih kosong"
                                            description="Semua mutasi stok masuk, reservasi order, pembatalan, serah terima, dan opname akan tampil di sini."
                                        />
                                    ) : (
                                        <div className="overflow-x-auto rounded-lg border">
                                            <table className="w-full text-left text-sm">
                                                <thead className="border-b bg-muted/40 text-xs font-medium text-muted-foreground">
                                                    <tr>
                                                        <th className="px-4 py-2.5">Tanggal (WIB)</th>
                                                        <th className="px-4 py-2.5">Jenis Mutasi</th>
                                                        <th className="px-4 py-2.5">Jumlah</th>
                                                        <th className="px-4 py-2.5">Fisik Setelah</th>
                                                        <th className="px-4 py-2.5">Dipesan Setelah</th>
                                                        <th className="px-4 py-2.5">Keterangan</th>
                                                        <th className="px-4 py-2.5">Petugas</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y">
                                                    {stockCard.map((row) => (
                                                        <tr key={row.id}>
                                                            <td className="px-4 py-2.5 whitespace-nowrap">
                                                                {row.date ? formatDateWIB(row.date) : '-'}
                                                            </td>
                                                            <td className="px-4 py-2.5">{row.type_label}</td>
                                                            <td
                                                                className={cn(
                                                                    'px-4 py-2.5 font-semibold tabular-nums',
                                                                    row.qty > 0
                                                                        ? 'text-emerald-700'
                                                                        : 'text-red-600',
                                                                )}
                                                            >
                                                                {row.qty > 0 ? `+${row.qty}` : row.qty}
                                                            </td>
                                                            <td className="px-4 py-2.5 tabular-nums">
                                                                {row.balance_physical_after}
                                                            </td>
                                                            <td className="px-4 py-2.5 tabular-nums">
                                                                {row.balance_reserved_after}
                                                            </td>
                                                            <td className="px-4 py-2.5 text-xs text-muted-foreground">
                                                                {row.reason || '-'}
                                                            </td>
                                                            <td className="px-4 py-2.5">{row.user_name}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
