import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/Layouts/app-layout';
import { formatPercent, formatRupiah } from '@/utils/format';
import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import React from 'react';

interface RecapRow {
    store_id: number;
    store_name: string;
    platform: string;
    order_count: number;
    gross_gmv: number;
    return_count: number;
    return_gmv: number;
    net_gmv: number;
    total_hpp: number;
    platform_fee: number;
    fixed_fee: number;
    packing_fee: number;
    ad_spend: number;
    return_loss: number;
    net_profit: number;
    margin_pct: number;
    roas_real: number;
}

interface Props {
    recap: {
        granularity: string;
        start_date: string;
        end_date: string;
        rows: RecapRow[];
    };
    stores: { id: number; name: string }[];
    selectedStoreId: number | null;
    selectedPlatform: string;
}

export default function StoreRecap({ recap, stores, selectedStoreId, selectedPlatform }: Props) {
    const { rows, granularity, start_date, end_date } = recap;

    const exportCsv = () => {
        const headers = ['Toko', 'Platform', 'Order', 'Omzet Kotor', 'Retur', 'Omzet Bersih', 'HPP', 'Potongan Platform', 'Biaya Tetap', 'Biaya Packing', 'Biaya Iklan', 'Kerugian Retur', 'Laba Bersih', 'ROAS Real'];
        const csvRows = [
            headers.join(','),
            ...rows.map((r) =>
                [
                    `"${r.store_name}"`,
                    r.platform,
                    r.order_count,
                    r.gross_gmv,
                    r.return_gmv,
                    r.net_gmv,
                    r.total_hpp,
                    r.platform_fee,
                    r.fixed_fee,
                    r.packing_fee,
                    r.ad_spend,
                    r.return_loss,
                    r.net_profit,
                    r.roas_real,
                ].join(','),
            ),
        ];
        const blob = new Blob([csvRows.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `rekap-toko-${start_date}.csv`;
        a.click();
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Rekap Toko', href: '/iklan/rekap-toko' }]}>
            <Head title="Rekap Toko" />
            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Rekap Toko</h1>
                        <p className="text-sm text-muted-foreground">
                            Ringkasan performa per toko yang Anda kelola ({start_date} s.d. {end_date}). Hanya baca.
                        </p>
                    </div>
                    <Button onClick={exportCsv}>
                        <Download className="mr-2 h-4 w-4" />
                        Ekspor CSV / Excel
                    </Button>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <div className="flex gap-1">
                        {(['day', 'week', 'month', 'year'] as const).map((g) => (
                            <Button
                                key={g}
                                size="sm"
                                variant={granularity === g ? 'default' : 'outline'}
                                onClick={() =>
                                    router.get('/iklan/rekap-toko', {
                                        granularity: g,
                                        store_id: selectedStoreId ?? undefined,
                                        platform: selectedPlatform,
                                    })
                                }
                            >
                                {g === 'day' ? 'Hari' : g === 'week' ? 'Minggu' : g === 'month' ? 'Bulan' : 'Tahun'}
                            </Button>
                        ))}
                    </div>

                    <Select
                        value={selectedStoreId ? String(selectedStoreId) : 'all'}
                        onValueChange={(v) =>
                            router.get('/iklan/rekap-toko', {
                                granularity,
                                store_id: v === 'all' ? undefined : v,
                                platform: selectedPlatform,
                            })
                        }
                    >
                        <SelectTrigger className="w-48">
                            <SelectValue placeholder="Toko: semua" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Toko: semua milik saya</SelectItem>
                            {stores.map((s) => (
                                <SelectItem key={s.id} value={String(s.id)}>
                                    {s.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select
                        value={selectedPlatform}
                        onValueChange={(v) =>
                            router.get('/iklan/rekap-toko', {
                                granularity,
                                store_id: selectedStoreId ?? undefined,
                                platform: v,
                            })
                        }
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue placeholder="Platform: semua" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Platform: semua</SelectItem>
                            <SelectItem value="shopee">Shopee</SelectItem>
                            <SelectItem value="tiktok_shop">TikTok Shop</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <Card>
                    <CardContent className="overflow-x-auto p-0">
                        <table className="w-full text-sm">
                            <thead className="border-b bg-muted/50">
                                <tr>
                                    <th className="px-4 py-3 text-left font-medium">Toko</th>
                                    <th className="px-4 py-3 font-medium text-right">Order</th>
                                    <th className="px-4 py-3 font-medium text-right">Omzet kotor</th>
                                    <th className="px-4 py-3 font-medium text-right">Retur</th>
                                    <th className="px-4 py-3 font-medium text-right">Omzet bersih</th>
                                    <th className="px-4 py-3 font-medium text-right">HPP</th>
                                    <th className="px-4 py-3 font-medium text-right">Platform</th>
                                    <th className="px-4 py-3 font-medium text-right">Biaya tetap</th>
                                    <th className="px-4 py-3 font-medium text-right">Packing</th>
                                    <th className="px-4 py-3 font-medium text-right">Biaya iklan</th>
                                    <th className="px-4 py-3 font-medium text-right">Kerugian retur</th>
                                    <th className="px-4 py-3 font-medium text-right">Laba bersih</th>
                                    <th className="px-4 py-3 font-medium text-right">ROAS Real</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {rows.map((r) => (
                                    <tr key={r.store_id}>
                                        <td className="px-4 py-3 font-medium">
                                            {r.store_name}
                                            <div className="text-xs text-muted-foreground">{r.platform}</div>
                                        </td>
                                        <td className="px-4 py-3 text-right">{r.order_count}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(r.gross_gmv)}</td>
                                        <td className="px-4 py-3 text-right">
                                            {r.return_count} · {formatRupiah(r.return_gmv)}
                                        </td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(r.net_gmv)}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(r.total_hpp)}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(r.platform_fee)}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(r.fixed_fee)}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(r.packing_fee)}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(r.ad_spend)}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(r.return_loss)}</td>
                                        <td className="px-4 py-3 text-right font-semibold">
                                            {formatRupiah(r.net_profit)}
                                            <div className="text-xs text-muted-foreground">{formatPercent(r.margin_pct, 1)}</div>
                                        </td>
                                        <td className="px-4 py-3 text-right font-semibold">
                                            {formatPercent(r.roas_real, 1).replace('%', 'x')}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
