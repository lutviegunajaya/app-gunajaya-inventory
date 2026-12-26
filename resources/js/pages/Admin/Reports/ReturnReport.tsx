import React, { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { EmptyState } from '@/components/empty-state';
import { formatPercent, formatRupiah } from '@/utils/format';
import { Download, RotateCcw } from 'lucide-react';

interface StoreOption {
    id: number;
    name: string;
    platform: string;
}

interface Props {
    report: {
        filters: {
            start_date: string;
            end_date: string;
            store_id: number | null;
            platform: string | null;
        };
        is_provisional: boolean;
        provisional_label: string | null;
        summary: {
            return_count: number;
            total_delivered_orders: number;
            return_rate_pct: number;
            return_value: number;
            hpp_loss: number;
            packing_loss: number;
            avg_packing_fee: number;
            shipping_loss: number;
            missing_shipping_count: number;
            packing_error_count: number;
            packing_error_pct: number;
        };
        condition_counts: {
            sellable: number;
            unsellable: number;
            partial: number;
            lost: number;
            pending: number;
        };
        by_reason: {
            reason: string;
            order_count: number;
            return_value: number;
            shipping_loss: number;
            missing_shipping_count: number;
        }[];
        by_store: {
            store_name: string;
            order_count: number;
            hpp_loss: number;
            packing_loss: number;
            shipping_loss: number;
            total_loss: number;
        }[];
    };
    stores: StoreOption[];
}

export default function ReturnReport({ report, stores }: Props) {
    const [startDate, setStartDate] = useState(report.filters.start_date);
    const [endDate, setEndDate] = useState(report.filters.end_date);
    const [storeId, setStoreId] = useState(report.filters.store_id ? String(report.filters.store_id) : '');
    const [platform, setPlatform] = useState(report.filters.platform || '');

    const applyFilter = (overrides?: Partial<{ start_date: string; end_date: string; store_id: string; platform: string }>) => {
        const params = {
            start_date: overrides?.start_date ?? startDate,
            end_date: overrides?.end_date ?? endDate,
            store_id: overrides?.store_id ?? storeId,
            platform: overrides?.platform ?? platform,
        };
        router.get(route('admin.return-report.index'), params, { preserveState: true, replace: true });
    };

    const exportUrl = route('admin.return-report.export-csv', {
        start_date: startDate,
        end_date: endDate,
        store_id: storeId || undefined,
        platform: platform || undefined,
    });

    const { summary, condition_counts } = report;

    return (
        <AppLayout>
            <Head title="Laporan Retur" />

            <div className="space-y-6">
                {/* Header */}
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900">Laporan Retur</h1>
                        <p className="mt-1 text-sm text-slate-500">
                            Retur per alasan dan per toko, plus ongkir retur yang ditanggung penjual.
                        </p>
                    </div>
                    <div className="flex items-center gap-3">
                        {report.is_provisional && report.provisional_label && (
                            <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100">
                                {report.provisional_label}
                            </Badge>
                        )}
                        <a href={exportUrl}>
                            <Button variant="outline" size="sm" className="gap-1.5">
                                <Download className="h-4 w-4" />
                                Ekspor CSV
                            </Button>
                        </a>
                    </div>
                </div>

                {/* Filter Bar */}
                <div className="flex flex-wrap items-center gap-3">
                    <div className="flex items-center gap-2">
                        <Input
                            type="date"
                            value={startDate}
                            onChange={(e) => {
                                setStartDate(e.target.value);
                                applyFilter({ start_date: e.target.value });
                            }}
                            className="h-9 w-40 bg-background"
                        />
                        <span className="text-sm text-slate-500">s/d</span>
                        <Input
                            type="date"
                            value={endDate}
                            onChange={(e) => {
                                setEndDate(e.target.value);
                                applyFilter({ end_date: e.target.value });
                            }}
                            className="h-9 w-40 bg-background"
                        />
                    </div>
                    <select
                        value={storeId}
                        onChange={(e) => {
                            setStoreId(e.target.value);
                            applyFilter({ store_id: e.target.value });
                        }}
                        className="h-9 rounded-md border border-border bg-background px-3 text-sm text-slate-700"
                    >
                        <option value="">Toko: semua</option>
                        {stores.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name}
                            </option>
                        ))}
                    </select>
                    <select
                        value={platform}
                        onChange={(e) => {
                            setPlatform(e.target.value);
                            applyFilter({ platform: e.target.value });
                        }}
                        className="h-9 rounded-md border border-border bg-background px-3 text-sm text-slate-700"
                    >
                        <option value="">Platform: semua</option>
                        <option value="shopee">Shopee</option>
                        <option value="tiktok_shop">TikTok Shop</option>
                        <option value="other">Lainnya</option>
                    </select>
                </div>

                {/* 6 Kartu Ringkasan */}
                <div className="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-6">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-xs text-slate-500">Order retur</p>
                            <p className="mt-1 text-2xl font-bold text-slate-900">{summary.return_count}</p>
                            <p className="mt-1 text-xs text-slate-500">
                                {formatPercent(summary.return_rate_pct)} dari {summary.total_delivered_orders} order terkirim
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-xs text-slate-500">Nilai retur</p>
                            <p className="mt-1 text-2xl font-bold text-slate-900">
                                {formatRupiah(summary.return_value).replace('Rp ', '')}
                            </p>
                            <p className="mt-1 text-xs text-slate-500">dikeluarkan dari omzet</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-xs text-slate-500">Kerugian HPP retur</p>
                            <p className="mt-1 text-2xl font-bold text-slate-900">
                                {formatRupiah(summary.hpp_loss).replace('Rp ', '')}
                            </p>
                            <p className="mt-1 text-xs text-slate-500">
                                tidak layak jual {condition_counts.unsellable} · tidak sampai {condition_counts.lost}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-xs text-slate-500">Kerugian packing</p>
                            <p className="mt-1 text-2xl font-bold text-slate-900">
                                {formatRupiah(summary.packing_loss).replace('Rp ', '')}
                            </p>
                            <p className="mt-1 text-xs text-slate-500">
                                {summary.return_count} order retur × {formatRupiah(summary.avg_packing_fee)}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-xs text-slate-500">Ongkir ditanggung penjual</p>
                            <p className="mt-1 text-2xl font-bold text-slate-900">
                                {formatRupiah(summary.shipping_loss).replace('Rp ', '')}
                            </p>
                            <p className="mt-1 text-xs text-slate-500">
                                {summary.missing_shipping_count} order belum diisi
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-xs text-slate-500">Salah kirim dan barang kurang</p>
                            <p className="mt-1 text-2xl font-bold text-slate-900">{summary.packing_error_count}</p>
                            <p className="mt-1 text-xs text-slate-500">
                                {formatPercent(summary.packing_error_pct)} · ukuran ketelitian packing
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {summary.return_count === 0 ? (
                    <EmptyState
                        icon={RotateCcw}
                        title="Belum ada data retur pada periode ini"
                        description="Ubah rentang tanggal atau filter toko untuk melihat laporan retur."
                    />
                ) : (
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        {/* Tabel Per alasan retur */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Per alasan retur</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-left text-slate-500">
                                                <th className="pb-2 font-medium">Alasan retur</th>
                                                <th className="pb-2 text-right font-medium">Order</th>
                                                <th className="pb-2 text-right font-medium">Nilai retur</th>
                                                <th className="pb-2 text-right font-medium">Ongkir penjual</th>
                                                <th className="pb-2 text-right font-medium">Belum diisi</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {report.by_reason.map((row) => (
                                                <tr key={row.reason}>
                                                    <td className="py-2.5 text-slate-800">{row.reason}</td>
                                                    <td className="py-2.5 text-right">{row.order_count}</td>
                                                    <td className="py-2.5 text-right">
                                                        {formatRupiah(row.return_value).replace('Rp ', '')}
                                                    </td>
                                                    <td className="py-2.5 text-right">
                                                        {formatRupiah(row.shipping_loss).replace('Rp ', '')}
                                                    </td>
                                                    <td className="py-2.5 text-right">{row.missing_shipping_count}</td>
                                                </tr>
                                            ))}
                                            <tr className="border-t-2 font-semibold text-slate-900">
                                                <td className="pt-2.5">Total</td>
                                                <td className="pt-2.5 text-right">{summary.return_count}</td>
                                                <td className="pt-2.5 text-right">
                                                    {formatRupiah(summary.return_value).replace('Rp ', '')}
                                                </td>
                                                <td className="pt-2.5 text-right">
                                                    {formatRupiah(summary.shipping_loss).replace('Rp ', '')}
                                                </td>
                                                <td className="pt-2.5 text-right">{summary.missing_shipping_count}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Kolom Kanan: Per toko + Kondisi barang */}
                        <div className="space-y-6">
                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-base">Per toko</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b text-left text-slate-500">
                                                    <th className="pb-2 font-medium">Toko</th>
                                                    <th className="pb-2 text-right font-medium">Order</th>
                                                    <th className="pb-2 text-right font-medium">HPP</th>
                                                    <th className="pb-2 text-right font-medium">Packing</th>
                                                    <th className="pb-2 text-right font-medium">Ongkir</th>
                                                    <th className="pb-2 text-right font-medium">Total</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {report.by_store.map((row) => (
                                                    <tr key={row.store_name}>
                                                        <td className="py-2.5 text-slate-800">{row.store_name}</td>
                                                        <td className="py-2.5 text-right">{row.order_count}</td>
                                                        <td className="py-2.5 text-right">
                                                            {formatRupiah(row.hpp_loss).replace('Rp ', '')}
                                                        </td>
                                                        <td className="py-2.5 text-right">
                                                            {formatRupiah(row.packing_loss).replace('Rp ', '')}
                                                        </td>
                                                        <td className="py-2.5 text-right">
                                                            {formatRupiah(row.shipping_loss).replace('Rp ', '')}
                                                        </td>
                                                        <td className="py-2.5 text-right font-semibold">
                                                            {formatRupiah(row.total_loss).replace('Rp ', '')}
                                                        </td>
                                                    </tr>
                                                ))}
                                                <tr className="border-t-2 font-semibold text-slate-900">
                                                    <td className="pt-2.5">Total</td>
                                                    <td className="pt-2.5 text-right">{summary.return_count}</td>
                                                    <td className="pt-2.5 text-right">
                                                        {formatRupiah(summary.hpp_loss).replace('Rp ', '')}
                                                    </td>
                                                    <td className="pt-2.5 text-right">
                                                        {formatRupiah(summary.packing_loss).replace('Rp ', '')}
                                                    </td>
                                                    <td className="pt-2.5 text-right">
                                                        {formatRupiah(summary.shipping_loss).replace('Rp ', '')}
                                                    </td>
                                                    <td className="pt-2.5 text-right">
                                                        {formatRupiah(
                                                            summary.hpp_loss + summary.packing_loss + summary.shipping_loss
                                                        ).replace('Rp ', '')}
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <p className="mt-3 text-xs text-slate-500">
                                        Kerugian per toko dalam Rp. Kolom HPP dan ongkir hanya untuk retur tidak kembali,
                                        tidak layak, atau kesalahan penjual.
                                    </p>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-base">
                                        Kondisi barang setelah dikonfirmasi gudang
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="flex flex-wrap gap-2">
                                    <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                                        Layak jual {condition_counts.sellable}
                                    </Badge>
                                    <Badge className="bg-red-100 text-red-800 hover:bg-red-100">
                                        Tidak layak jual {condition_counts.unsellable}
                                    </Badge>
                                    {condition_counts.partial > 0 && (
                                        <Badge className="bg-blue-100 text-blue-800 hover:bg-blue-100">
                                            Sebagian layak {condition_counts.partial}
                                        </Badge>
                                    )}
                                    <Badge className="bg-orange-100 text-orange-800 hover:bg-orange-100">
                                        Tidak sampai {condition_counts.lost}
                                    </Badge>
                                    <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100">
                                        Menunggu konfirmasi {condition_counts.pending}
                                    </Badge>
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
