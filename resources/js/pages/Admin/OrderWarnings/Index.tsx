import { EmptyState } from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { OrderDetailModal } from '@/Pages/CS/components/OrderDetailModal';
import { formatRupiah } from '@/utils/format';
import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';

interface WarningOrderRow {
    id: number;
    no_pesanan: string;
    store_name: string;
    cs_name: string;
    products_summary: string;
    total_jual: number;
    net_profit: number;
    margin_pct: number;
    warning_type: 'low_margin' | 'negative_profit';
    cs_warning_reason: string | null;
    is_reviewed_by_admin: boolean;
}

interface OrderWarningsProps {
    orders: {
        data: WarningOrderRow[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    summary: {
        total: number;
        negative_profit: number;
        low_margin: number;
        unreviewed: number;
        total_loss_estimate: number;
    };
    stores: Array<{ id: number; name: string }>;
    csUsers: Array<{ id: number; name: string }>;
    filters: {
        store_id: string;
        cs_id: string;
        date_from: string;
        date_to: string;
        tab: string;
    };
}

const formatPercent = (val: number) => `${val.toFixed(1).replace('.', ',')}%`;

export default function OrderWarningsIndex({
    orders,
    summary,
    stores,
    csUsers,
    filters,
}: OrderWarningsProps) {
    const [detailOrderId, setDetailOrderId] = useState<number | null>(null);
    const [detailOpen, setDetailOpen] = useState(false);

    const applyFilter = (patch: Partial<typeof filters>) => {
        router.get(
            '/order-peringatan',
            { ...filters, ...patch },
            { preserveState: true, replace: true }
        );
    };

    const tabs = [
        { key: 'all', label: `Semua ${summary.total}` },
        { key: 'negative_profit', label: `Laba negatif ${summary.negative_profit}` },
        { key: 'low_margin', label: `Margin rendah ${summary.low_margin}` },
        { key: 'unreviewed', label: `Belum ditinjau ${summary.unreviewed}` },
    ];

    return (
        <AppLayout>
            <Head title="Order Bertanda Peringatan" />

            <div className="space-y-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Order Bertanda Peringatan</h1>
                        <p className="text-sm text-muted-foreground">
                            Order dengan laba negatif atau margin di bawah ambang (33% sebelum spend iklan, 22% sesudahnya).
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <a href="/order-peringatan/ekspor">
                            <Download className="mr-2 h-4 w-4" />
                            Ekspor CSV
                        </a>
                    </Button>
                </div>

                {/* Summary Cards */}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="p-4">
                            <div className="text-xs text-muted-foreground">Order bertanda</div>
                            <div className="mt-1 text-2xl font-bold">{summary.total}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <div className="text-xs text-muted-foreground">Laba negatif</div>
                            <div className="mt-1 text-2xl font-bold text-red-600">{summary.negative_profit}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <div className="text-xs text-muted-foreground">Margin di bawah ambang</div>
                            <div className="mt-1 text-2xl font-bold text-amber-600">{summary.low_margin}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <div className="text-xs text-muted-foreground">Total rugi estimasi (Rp)</div>
                            <div className="mt-1 text-2xl font-bold text-red-600">
                                {formatRupiah(summary.total_loss_estimate)}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Tabs */}
                <div className="flex flex-wrap gap-4 border-b text-sm">
                    {tabs.map((t) => (
                        <button
                            key={t.key}
                            type="button"
                            onClick={() => applyFilter({ tab: t.key })}
                            className={`pb-2 font-medium ${
                                filters.tab === t.key
                                    ? 'border-b-2 border-primary text-primary'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            {t.label}
                        </button>
                    ))}
                </div>

                {/* Filters */}
                <div className="grid gap-3 md:grid-cols-4">
                    <Select value={String(filters.store_id)} onValueChange={(v) => applyFilter({ store_id: v })}>
                        <SelectTrigger><SelectValue placeholder="Toko: semua" /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Toko: semua</SelectItem>
                            {stores.map((s) => (
                                <SelectItem key={s.id} value={String(s.id)}>{s.name}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select value={String(filters.cs_id)} onValueChange={(v) => applyFilter({ cs_id: v })}>
                        <SelectTrigger><SelectValue placeholder="CS: semua" /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">CS: semua</SelectItem>
                            {csUsers.map((u) => (
                                <SelectItem key={u.id} value={String(u.id)}>{u.name}</SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Input type="date" value={filters.date_from} onChange={(e) => applyFilter({ date_from: e.target.value })} />
                    <Input type="date" value={filters.date_to} onChange={(e) => applyFilter({ date_to: e.target.value })} />
                </div>

                {/* Table */}
                {orders.data.length === 0 ? (
                    <EmptyState title="Tidak ada order peringatan" description="Semua order pada periode ini memiliki margin aman." />
                ) : (
                    <div className="overflow-x-auto rounded-md border bg-card">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-2.5">No. pesanan</th>
                                    <th className="px-3 py-2.5">Toko · CS</th>
                                    <th className="px-3 py-2.5">Item</th>
                                    <th className="px-3 py-2.5 text-right">Total jual</th>
                                    <th className="px-3 py-2.5 text-right">Laba</th>
                                    <th className="px-3 py-2.5 text-right">Margin</th>
                                    <th className="px-3 py-2.5">Alasan CS</th>
                                    <th className="px-3 py-2.5">Tinjauan</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {orders.data.map((row) => (
                                    <tr
                                        key={row.id}
                                        className={`cursor-pointer hover:bg-muted/40 ${
                                            row.warning_type === 'negative_profit' ? 'bg-red-50/70' : 'bg-amber-50/40'
                                        }`}
                                        onClick={() => {
                                            setDetailOrderId(row.id);
                                            setDetailOpen(true);
                                        }}
                                    >
                                        <td className="px-3 py-2.5 font-mono text-xs font-semibold">{row.no_pesanan}</td>
                                        <td className="px-3 py-2.5">{row.store_name} · {row.cs_name}</td>
                                        <td className="max-w-xs truncate px-3 py-2.5">{row.products_summary}</td>
                                        <td className="px-3 py-2.5 text-right">{formatRupiah(row.total_jual)}</td>
                                        <td className={`px-3 py-2.5 text-right font-semibold ${row.net_profit < 0 ? 'text-red-600' : ''}`}>
                                            {formatRupiah(row.net_profit)}
                                        </td>
                                        <td className={`px-3 py-2.5 text-right ${row.margin_pct < 0 ? 'text-red-600' : ''}`}>
                                            {formatPercent(row.margin_pct)}
                                        </td>
                                        <td className="max-w-xs truncate px-3 py-2.5 text-xs text-muted-foreground">
                                            {row.cs_warning_reason || 'Tidak wajib (laba positif)'}
                                        </td>
                                        <td className="px-3 py-2.5">
                                            <Badge variant={row.is_reviewed_by_admin ? 'default' : 'secondary'}>
                                                {row.is_reviewed_by_admin ? 'Ditinjau' : 'Belum'}
                                            </Badge>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>

            <OrderDetailModal
                orderId={detailOrderId}
                open={detailOpen}
                onOpenChange={setDetailOpen}
                isAdmin={true}
                onUpdated={() => router.reload({ only: ['orders', 'summary'] })}
            />
        </AppLayout>
    );
}
