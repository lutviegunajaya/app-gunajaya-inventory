import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { formatInteger, formatPercent, formatRupiah } from '@/utils/format';
import { Head, router, usePage } from '@inertiajs/react';
import { Download } from 'lucide-react';

interface StoreReportRow {
    store_id: number;
    store_name: string;
    platform: string;
    order_count: number;
    net_gmv: number;
    total_hpp: number;
    return_ratio_pct: number;
    ad_spend: number;
    return_loss: number;
    net_profit: number;
    is_final: boolean;
    missing_shipping_cost_count: number;
}

interface ReturnReasonRow {
    reason: string;
    count: number;
    total_loss: number;
}

interface StoreOption {
    id: number;
    name: string;
    platform: string;
}

interface StoreReportProps {
    summary: {
        net_gmv: number;
        total_hpp: number;
        profit_completed: number;
        profit_in_transit: number;
        return_ratio_pct: number;
        net_profit: number;
        order_count: number;
        return_count: number;
        seller_shipping_cost_total: number;
        missing_shipping_cost_count: number;
        is_final: boolean;
    };
    stores: StoreReportRow[];
    returnByReason: ReturnReasonRow[];
    formulaParams: {
        platform_fee_pct: number;
        marketplace_fixed_fee: number;
        packing_fee: number;
    };
    assignedStores: StoreOption[];
    filters: {
        store_id: string;
        date_from: string;
        date_to: string;
        date_label: string;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Laporan Toko', href: '/laporan/toko' },
];

export default function StoreReport({
    summary,
    stores,
    returnByReason,
    formulaParams,
    assignedStores,
    filters,
}: StoreReportProps) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const hasError = Object.keys(errors ?? {}).length > 0;

    const applyFilter = (patch: Partial<typeof filters>) => {
        router.get(
            '/laporan/toko',
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const buildExportUrl = (format: 'xlsx' | 'csv') => {
        const params = new URLSearchParams({
            store_id: filters.store_id,
            date_from: filters.date_from,
            date_to: filters.date_to,
            format,
        });
        return `/laporan/toko/ekspor?${params.toString()}`;
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Laporan Toko" />

            <div className="space-y-5 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Laporan Toko</h1>
                        <p className="text-sm text-muted-foreground">
                            Hanya toko yang Anda pegang ({filters.date_label} · WIB). Angka Sementara dapat berubah saat retur masuk.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Select
                            value={filters.store_id}
                            onValueChange={(value) => applyFilter({ store_id: value })}
                        >
                            <SelectTrigger className="w-[210px]">
                                <SelectValue placeholder="Toko: semua milik saya" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Toko: semua milik saya</SelectItem>
                                {assignedStores.map((store) => (
                                    <SelectItem key={store.id} value={String(store.id)}>
                                        {store.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <div className="flex items-center gap-1.5">
                            <Input
                                type="date"
                                value={filters.date_from}
                                onChange={(e) => applyFilter({ date_from: e.target.value })}
                                className="w-[145px]"
                                aria-label="Tanggal awal"
                            />
                            <span className="text-xs text-muted-foreground">s/d</span>
                            <Input
                                type="date"
                                value={filters.date_to}
                                onChange={(e) => applyFilter({ date_to: e.target.value })}
                                className="w-[145px]"
                                aria-label="Tanggal akhir"
                            />
                        </div>

                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline">
                                    <Download className="mr-2 h-4 w-4" />
                                    Ekspor
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem asChild>
                                    <a href={buildExportUrl('xlsx')}>Unduh Excel (.xlsx)</a>
                                </DropdownMenuItem>
                                <DropdownMenuItem asChild>
                                    <a href={buildExportUrl('csv')}>Unduh CSV (.csv)</a>
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                </div>

                {hasError && (
                    <ErrorState
                        pattern="validation"
                        message={Object.values(errors)[0]}
                        onRetry={() => router.get('/laporan/toko')}
                        retryLabel="Reset filter"
                    />
                )}

                {assignedStores.length === 0 ? (
                    <EmptyState
                        variant="settings"
                        title="Belum ada toko yang ditugaskan"
                        description="Anda belum memegang toko apa pun. Hubungi Admin untuk penugasan toko."
                    />
                ) : (
                    <>
                        {/* 5 Top KPI Cards */}
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                            <Card>
                                <CardContent className="p-4">
                                    <div className="text-xl font-bold tabular-nums">
                                        {formatRupiah(summary.net_gmv)}
                                    </div>
                                    <div className="mt-1 text-xs text-muted-foreground">
                                        omzet bersih (setelah retur)
                                    </div>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="p-4">
                                    <div className="text-xl font-bold tabular-nums">
                                        {formatRupiah(summary.total_hpp)}
                                    </div>
                                    <div className="mt-1 text-xs text-muted-foreground">
                                        total HPP (barang terjual)
                                    </div>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="p-4">
                                    <div
                                        className={`text-xl font-bold tabular-nums ${
                                            summary.profit_completed < 0 ? 'text-red-600' : ''
                                        }`}
                                    >
                                        {formatRupiah(summary.profit_completed)}
                                    </div>
                                    <div className="mt-1 text-xs text-muted-foreground">
                                        laba pesanan selesai
                                    </div>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="p-4">
                                    <div
                                        className={`text-xl font-bold tabular-nums ${
                                            summary.profit_in_transit < 0 ? 'text-red-600' : ''
                                        }`}
                                    >
                                        {formatRupiah(summary.profit_in_transit)}
                                    </div>
                                    <div className="mt-1 text-xs text-muted-foreground">
                                        laba pesanan sedang dikirim
                                    </div>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="p-4">
                                    <div className="text-xl font-bold tabular-nums">
                                        {formatPercent(summary.return_ratio_pct)}
                                    </div>
                                    <div className="mt-1 text-xs text-muted-foreground">rasio retur</div>
                                </CardContent>
                            </Card>
                        </div>

                        {/* Table Per Toko */}
                        <Card>
                            <CardContent className="p-4 md:p-5">
                                {stores.length === 0 ? (
                                    <EmptyState
                                        variant="filter"
                                        title="Tidak ada data toko pada filter ini"
                                        description="Atur ulang rentang tanggal atau pilih toko lain."
                                        actionLabel="Reset Filter"
                                        onAction={() => router.get('/laporan/toko')}
                                    />
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b text-left text-xs text-muted-foreground">
                                                    <th className="py-2 pr-3 font-medium">Toko</th>
                                                    <th className="py-2 pr-3 text-right font-medium">Order</th>
                                                    <th className="py-2 pr-3 text-right font-medium">Omzet</th>
                                                    <th className="py-2 pr-3 text-right font-medium">HPP</th>
                                                    <th className="py-2 pr-3 text-right font-medium">Retur</th>
                                                    <th className="py-2 pr-3 text-right font-medium">Spend iklan</th>
                                                    <th className="py-2 pr-3 text-right font-medium">Kerugian retur</th>
                                                    <th className="py-2 pr-3 text-right font-medium">Profit bersih</th>
                                                    <th className="py-2 font-medium">Data</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {stores.map((row) => (
                                                    <tr key={row.store_id} className="hover:bg-muted/30">
                                                        <td className="py-2.5 pr-3 font-medium">{row.store_name}</td>
                                                        <td className="py-2.5 pr-3 text-right tabular-nums">
                                                            {formatInteger(row.order_count)}
                                                        </td>
                                                        <td className="py-2.5 pr-3 text-right tabular-nums">
                                                            {formatRupiah(row.net_gmv)}
                                                        </td>
                                                        <td className="py-2.5 pr-3 text-right tabular-nums">
                                                            {formatRupiah(row.total_hpp)}
                                                        </td>
                                                        <td className="py-2.5 pr-3 text-right tabular-nums">
                                                            {formatPercent(row.return_ratio_pct)}
                                                        </td>
                                                        <td className="py-2.5 pr-3 text-right tabular-nums">
                                                            {formatRupiah(row.ad_spend)}
                                                        </td>
                                                        <td className="py-2.5 pr-3 text-right tabular-nums">
                                                            {formatRupiah(row.return_loss)}
                                                        </td>
                                                        <td
                                                            className={`py-2.5 pr-3 text-right font-semibold tabular-nums ${
                                                                row.net_profit < 0 ? 'text-red-600' : ''
                                                            }`}
                                                        >
                                                            {formatRupiah(row.net_profit)}
                                                        </td>
                                                        <td className="py-2.5">
                                                            <div className="flex flex-wrap items-center gap-1">
                                                                <Badge
                                                                    variant="secondary"
                                                                    className={
                                                                        row.is_final
                                                                            ? 'bg-emerald-100 text-emerald-800'
                                                                            : 'bg-amber-100 text-amber-800'
                                                                    }
                                                                >
                                                                    {row.is_final ? 'Final' : 'Sementara'}
                                                                </Badge>
                                                                {row.missing_shipping_cost_count > 0 && (
                                                                    <Badge variant="outline" className="border-amber-300 text-amber-800">
                                                                        Ongkir belum lengkap
                                                                    </Badge>
                                                                )}
                                                            </div>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* Bottom 3 Cards */}
                        <div className="grid gap-4 lg:grid-cols-3">
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-base">Retur per alasan</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    {returnByReason.length === 0 ? (
                                        <EmptyState
                                            variant="returns"
                                            title="Tidak ada retur pada periode ini"
                                            description="Rincian kerugian berdasarkan alasan retur akan tampil jika ada order retur."
                                            className="py-6"
                                        />
                                    ) : (
                                        <div className="divide-y">
                                            {returnByReason.map((item) => (
                                                <div
                                                    key={item.reason}
                                                    className="flex items-center justify-between gap-2 py-2 text-sm"
                                                >
                                                    <span className="text-foreground">{item.reason}</span>
                                                    <div className="flex items-center gap-4 tabular-nums">
                                                        <span className="text-muted-foreground">{item.count}</span>
                                                        <span className="font-medium">{formatRupiah(item.total_loss)}</span>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-base">Rumus profit bersih</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <p className="text-xs leading-relaxed text-muted-foreground">
                                        Profit bersih = omzet bersih − HPP − potongan platform{' '}
                                        {formatPercent(formulaParams.platform_fee_pct)} − biaya tetap marketplace{' '}
                                        {formatRupiah(formulaParams.marketplace_fixed_fee)} dan packing{' '}
                                        {formatRupiah(formulaParams.packing_fee)} per order non-retur − spend iklan
                                        (proporsional omzet, jika sudah diinput) − kerugian retur (HPP bila tidak
                                        kembali/tidak layak + packing {formatRupiah(formulaParams.packing_fee)} + ongkir
                                        bila kesalahan penjual).
                                    </p>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-base">Ongkir retur ditanggung penjual</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <div className="text-2xl font-bold tabular-nums">
                                        {formatRupiah(summary.seller_shipping_cost_total)}
                                    </div>
                                    {summary.missing_shipping_cost_count > 0 ? (
                                        <Badge
                                            variant="secondary"
                                            className="mt-2 bg-amber-100 text-amber-800"
                                        >
                                            {summary.missing_shipping_cost_count} order ongkir belum diisi, profit belum lengkap
                                        </Badge>
                                    ) : (
                                        <p className="mt-2 text-xs text-muted-foreground">
                                            Semua ongkir retur tanggungan penjual sudah terisi lengkap.
                                        </p>
                                    )}
                                </CardContent>
                            </Card>
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
