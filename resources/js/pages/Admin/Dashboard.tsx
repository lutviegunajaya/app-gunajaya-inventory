import { ApiStoreNotificationsPanel, type ApiStoreNotificationRow } from '@/components/api-store-notifications-panel';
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
import {
    formatInteger,
    formatPercent,
    formatRoas,
    formatRupiah,
    formatSignedRupiah,
} from '@/utils/format';
import { MaterialKpiCard } from '@/components/material-kpi-card';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Banknote, ChevronRight, Download, Package, Percent, Receipt, RefreshCw, TrendingUp } from 'lucide-react';

interface StoreProfitRow {
    store_id: number;
    store_name: string;
    platform: string;
    cs_name: string;
    operator_name: string;
    order_count: number;
    net_gmv: number;
    net_profit: number;
    margin_pct: number;
}

interface CsRankRow {
    user_id: number;
    name: string;
    store_count: number;
    net_gmv: number;
    net_profit: number;
    margin_pct: number;
}

interface AdsRankRow {
    user_id: number;
    name: string;
    store_count: number;
    ad_spend: number;
    net_gmv: number;
    net_profit: number;
    roas_real: number | null;
    diff_vs_benchmark: number;
    scale_count: number;
    hold_count: number;
    cut_count: number;
}

interface TopProductRow {
    product_id: number;
    sku: string;
    name: string;
    total_qty: number;
    total_sales: number;
    margin_pct: number;
}

interface AdminDashboardProps {
    summary: {
        net_gmv: number;
        total_hpp: number;
        total_costs: number;
        platform_fee: number;
        fixed_fee_total: number;
        ad_spend: number;
        return_loss: number;
        net_profit: number;
        margin_pct: number;
        is_final: boolean;
    };
    storeProfits: StoreProfitRow[];
    totalActiveStores: number;
    apiStoreNotifications?: ApiStoreNotificationRow[];
    attention: {
        negative_profit_orders: number;
        low_margin_products: number;
        low_stock_skus: number;
        pending_returns: number;
        manual_handovers: number;
        pending_hpp_suggestions: number;
    };
    csRanking: {
        rows: CsRankRow[];
        totals: {
            store_count: number;
            net_gmv: number;
            net_profit: number;
            margin_pct: number;
        };
    };
    adsRanking: {
        rows: AdsRankRow[];
        totals: {
            store_count: number;
            ad_spend: number;
            net_gmv: number;
            net_profit: number;
            roas_real: number | null;
            diff_vs_benchmark: number;
        };
    };
    adBenchmarkPct: number;
    topProducts: TopProductRow[];
    inventoryValue: {
        total_value: number;
        active_sku_count: number;
        last_hpp_applied_at: string | null;
    };
    filters: {
        period: string;
        date_from: string;
        date_to: string;
        date_label: string;
        cs_sort: 'profit' | 'gmv';
        ads_sort: 'profit' | 'gmv';
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
];

export default function AdminDashboard({
    summary,
    storeProfits,
    totalActiveStores,
    apiStoreNotifications = [],
    attention,
    csRanking,
    adsRanking,
    adBenchmarkPct,
    topProducts,
    inventoryValue,
    filters,
}: AdminDashboardProps) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const hasFilterError = Object.keys(errors ?? {}).length > 0;

    const applyFilter = (patch: Partial<typeof filters>) => {
        router.get(
            '/dashboard',
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const maxPositiveStoreProfit = Math.max(
        1,
        ...storeProfits.map((s) => (s.net_profit > 0 ? s.net_profit : 0)),
    );

    const buildExportUrl = (format: 'xlsx' | 'csv') => {
        const params = new URLSearchParams({
            period: filters.period,
            date_from: filters.date_from,
            date_to: filters.date_to,
            format,
        });
        return `/dashboard/ekspor?${params.toString()}`;
    };

    const attentionItems = [
        {
            label: 'Order laba negatif',
            count: `${formatInteger(attention.negative_profit_orders)}`,
            tone: attention.negative_profit_orders > 0 ? 'bg-red-100 text-red-700' : 'bg-muted text-muted-foreground',
            href: '/order-peringatan?tab=negative_profit',
        },
        {
            label: 'Produk margin rendah',
            count: `${formatInteger(attention.low_margin_products)}`,
            tone: attention.low_margin_products > 0 ? 'bg-amber-100 text-amber-800' : 'bg-muted text-muted-foreground',
            href: '/order-peringatan?tab=low_margin',
        },
        {
            label: 'Stok menipis',
            count: `${formatInteger(attention.low_stock_skus)} SKU`,
            tone: attention.low_stock_skus > 0 ? 'bg-amber-100 text-amber-800' : 'bg-muted text-muted-foreground',
            href: '/produk?low_stock=1',
        },
        {
            label: 'Retur belum dikonfirmasi gudang',
            count: `${formatInteger(attention.pending_returns)}`,
            tone: attention.pending_returns > 0 ? 'bg-blue-100 text-blue-700' : 'bg-muted text-muted-foreground',
            href: '/gudang/retur-masuk',
        },
        {
            label: 'Serah terima manual (cek)',
            count: `${formatInteger(attention.manual_handovers)}`,
            tone: attention.manual_handovers > 0 ? 'bg-blue-100 text-blue-700' : 'bg-muted text-muted-foreground',
            href: '/laporan/riwayat-serah-terima?method=manual_force',
        },
        {
            label: 'Saran HPP menunggu Terapkan',
            count: `${formatInteger(attention.pending_hpp_suggestions)}`,
            tone: attention.pending_hpp_suggestions > 0 ? 'bg-amber-100 text-amber-800' : 'bg-muted text-muted-foreground',
            href: '/produk',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard Admin" />

            <div className="space-y-5 p-4 md:p-6">
                {/* Header & Filter */}
                <div className="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Dashboard Admin</h1>
                        <p className="text-sm text-muted-foreground">
                            Laba bersih sudah dikurangi spend iklan nyata. Hari terakhir berstatus Sementara ({filters.date_label} · WIB).
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Select
                            value={filters.period}
                            onValueChange={(value) => applyFilter({ period: value })}
                        >
                            <SelectTrigger className="w-[140px]">
                                <SelectValue placeholder="Pilih periode" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="today">Hari ini</SelectItem>
                                <SelectItem value="week">Minggu ini</SelectItem>
                                <SelectItem value="month">Bulan ini</SelectItem>
                                <SelectItem value="custom">Kustom</SelectItem>
                            </SelectContent>
                        </Select>

                        <div className="flex items-center gap-1.5">
                            <Input
                                type="date"
                                value={filters.date_from}
                                onChange={(e) =>
                                    applyFilter({ period: 'custom', date_from: e.target.value })
                                }
                                className="w-[145px]"
                                aria-label="Tanggal awal"
                            />
                            <span className="text-xs text-muted-foreground">s/d</span>
                            <Input
                                type="date"
                                value={filters.date_to}
                                onChange={(e) =>
                                    applyFilter({ period: 'custom', date_to: e.target.value })
                                }
                                className="w-[145px]"
                                aria-label="Tanggal akhir"
                            />
                        </div>

                        <Button
                            variant="outline"
                            onClick={() =>
                                router.get(
                                    '/dashboard',
                                    { ...filters, refresh: 1 },
                                    { preserveState: true, preserveScroll: true, replace: true },
                                )
                            }
                            title="Hitung ulang data terbaru"
                        >
                            <RefreshCw className="mr-2 h-4 w-4" />
                            Refresh Data
                        </Button>

                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="outline">
                                    <Download className="mr-2 h-4 w-4" />
                                    Ekspor CSV / Excel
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

                {hasFilterError && (
                    <ErrorState
                        pattern="validation"
                        message={Object.values(errors)[0]}
                        onRetry={() => applyFilter({ period: 'month' })}
                        retryLabel="Reset ke bulan ini"
                    />
                )}

                {/* 5 KPI Summary Cards */}
                <div className="grid gap-x-4 gap-y-8 pt-6 sm:grid-cols-2 lg:grid-cols-5">
                    <MaterialKpiCard
                        title="Omzet Bersih"
                        value={formatRupiah(summary.net_gmv)}
                        icon={Banknote}
                        variant="blue"
                        footer={<span>Akumulasi periode terpilih</span>}
                    />

                    <MaterialKpiCard
                        title="HPP Terjual"
                        value={formatRupiah(summary.total_hpp)}
                        icon={Package}
                        variant="charcoal"
                        footer={<span>Harga pokok penjualan</span>}
                    />

                    <MaterialKpiCard
                        title="Total Biaya"
                        value={formatRupiah(summary.total_costs)}
                        icon={Receipt}
                        variant="amber"
                        footer={
                            <span className="line-clamp-2 leading-relaxed">
                                platform {formatRupiah(summary.platform_fee)} · tetap {formatRupiah(summary.fixed_fee_total)} · iklan {formatRupiah(summary.ad_spend)} · retur {formatRupiah(summary.return_loss)}
                            </span>
                        }
                    />

                    <MaterialKpiCard
                        title="Laba Bersih"
                        value={formatRupiah(summary.net_profit)}
                        valueClassName={summary.net_profit < 0 ? 'text-red-600 dark:text-red-400' : undefined}
                        icon={TrendingUp}
                        variant={summary.net_profit < 0 ? 'rose' : 'emerald'}
                        footer={
                            <div className="flex items-center justify-between gap-2">
                                <span>Status perhitungan</span>
                                <Badge
                                    variant="secondary"
                                    className={
                                        summary.is_final
                                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300'
                                            : 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300'
                                    }
                                >
                                    {summary.is_final ? 'Final' : 'Sementara'}
                                </Badge>
                            </div>
                        }
                    />

                    <MaterialKpiCard
                        title="Margin"
                        value={formatPercent(summary.margin_pct)}
                        icon={Percent}
                        variant="emerald"
                        footer={<span>Rasio laba terhadap omzet</span>}
                    />
                </div>

                <ApiStoreNotificationsPanel notifications={apiStoreNotifications} isAdmin />

                {/* Row 2: Laba per toko & Perlu perhatian */}
                <div className="grid gap-4 lg:grid-cols-12">
                    <Card className="lg:col-span-8">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">Laba per toko</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {storeProfits.length === 0 ? (
                                <EmptyState
                                    variant="default"
                                    title="Belum ada toko aktif atau transaksi"
                                    description="Data laba per toko akan muncul setelah toko dan order tercatat pada periode ini."
                                    actionLabel="Kelola Pengguna & Toko"
                                    actionHref="/pengaturan/pengguna"
                                />
                            ) : (
                                <>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b text-left text-xs text-muted-foreground">
                                                    <th className="py-2 pr-3 font-medium">Toko</th>
                                                    <th className="py-2 pr-3 font-medium">CS</th>
                                                    <th className="py-2 pr-3 font-medium">Operator iklan</th>
                                                    <th className="py-2 pr-3 text-right font-medium">Omzet</th>
                                                    <th className="py-2 pr-3 text-right font-medium">Laba</th>
                                                    <th className="w-32 py-2 font-medium">Indikator</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {storeProfits.map((row) => {
                                                    const barWidth =
                                                        row.net_profit > 0
                                                            ? Math.max(8, Math.round((row.net_profit / maxPositiveStoreProfit) * 100))
                                                            : 0;
                                                    return (
                                                        <tr key={row.store_id} className="hover:bg-muted/30">
                                                            <td className="py-2.5 pr-3 font-medium">{row.store_name}</td>
                                                            <td className="py-2.5 pr-3 text-muted-foreground">{row.cs_name}</td>
                                                            <td className="py-2.5 pr-3 text-muted-foreground">{row.operator_name}</td>
                                                            <td className="py-2.5 pr-3 text-right tabular-nums">
                                                                {formatRupiah(row.net_gmv)}
                                                            </td>
                                                            <td
                                                                className={`py-2.5 pr-3 text-right font-medium tabular-nums ${
                                                                    row.net_profit < 0 ? 'text-red-600' : ''
                                                                }`}
                                                            >
                                                                {formatRupiah(row.net_profit)}
                                                            </td>
                                                            <td className="py-2.5">
                                                                {row.net_profit < 0 ? (
                                                                    <Badge className="bg-red-100 text-red-700 hover:bg-red-100">
                                                                        Rugi
                                                                    </Badge>
                                                                ) : (
                                                                    <div className="h-2.5 w-full rounded-full bg-muted">
                                                                        <div
                                                                            className="h-2.5 rounded-full bg-blue-600"
                                                                            style={{ width: `${barWidth}%` }}
                                                                        />
                                                                    </div>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                    <p className="mt-3 text-xs text-muted-foreground">
                                        Menampilkan {storeProfits.length} dari {totalActiveStores} toko aktif. Satu toko hanya satu CS dan satu operator iklan.
                                    </p>
                                </>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-4">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">Perlu perhatian</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="divide-y">
                                {attentionItems.map((item) => (
                                    <Link
                                        key={item.label}
                                        href={item.href}
                                        className="flex items-center justify-between gap-2 py-2.5 text-sm transition-colors hover:bg-muted/40"
                                    >
                                        <span className="text-foreground">{item.label}</span>
                                        <span className="flex items-center gap-1.5">
                                            <Badge variant="secondary" className={item.tone}>
                                                {item.count}
                                            </Badge>
                                            <ChevronRight className="h-4 w-4 text-muted-foreground" />
                                        </span>
                                    </Link>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Row 3: Peringkat CS & Peringkat Operator Iklan */}
                <div className="grid gap-4 lg:grid-cols-12">
                    <Card className="lg:col-span-5">
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                            <CardTitle className="text-base">Peringkat CS (akumulasi toko)</CardTitle>
                            <div className="flex items-center gap-1">
                                <span className="mr-1 text-xs text-muted-foreground">Urutkan</span>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={filters.cs_sort === 'profit' ? 'default' : 'outline'}
                                    className="h-7 px-2.5 text-xs"
                                    onClick={() => applyFilter({ cs_sort: 'profit' })}
                                >
                                    Laba
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={filters.cs_sort === 'gmv' ? 'default' : 'outline'}
                                    className="h-7 px-2.5 text-xs"
                                    onClick={() => applyFilter({ cs_sort: 'gmv' })}
                                >
                                    Omzet
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            {csRanking.rows.length === 0 ? (
                                <EmptyState
                                    variant="default"
                                    title="Belum ada data CS"
                                    description="Tambahkan pengguna berperan CS dan tugaskan toko untuk melihat peringkat."
                                />
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-left text-xs text-muted-foreground">
                                                <th className="py-2 pr-2 font-medium">#</th>
                                                <th className="py-2 pr-3 font-medium">CS</th>
                                                <th className="py-2 pr-3 text-right font-medium">Toko</th>
                                                <th className="py-2 pr-3 text-right font-medium">Omzet</th>
                                                <th className="py-2 pr-3 text-right font-medium">Laba</th>
                                                <th className="py-2 text-right font-medium">Margin</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {csRanking.rows.map((row, idx) => (
                                                <tr key={row.user_id}>
                                                    <td className="py-2 pr-2 text-muted-foreground">{idx + 1}</td>
                                                    <td className="py-2 pr-3 font-medium">{row.name}</td>
                                                    <td className="py-2 pr-3 text-right tabular-nums">{row.store_count}</td>
                                                    <td className="py-2 pr-3 text-right tabular-nums">{formatRupiah(row.net_gmv)}</td>
                                                    <td
                                                        className={`py-2 pr-3 text-right tabular-nums ${
                                                            row.net_profit < 0 ? 'text-red-600' : ''
                                                        }`}
                                                    >
                                                        {formatRupiah(row.net_profit)}
                                                    </td>
                                                    <td className="py-2 text-right tabular-nums">{formatPercent(row.margin_pct)}</td>
                                                </tr>
                                            ))}
                                            <tr className="border-t-2 font-semibold">
                                                <td className="py-2 pr-2" />
                                                <td className="py-2 pr-3">Total</td>
                                                <td className="py-2 pr-3 text-right tabular-nums">{csRanking.totals.store_count}</td>
                                                <td className="py-2 pr-3 text-right tabular-nums">{formatRupiah(csRanking.totals.net_gmv)}</td>
                                                <td className="py-2 pr-3 text-right tabular-nums">{formatRupiah(csRanking.totals.net_profit)}</td>
                                                <td className="py-2 text-right tabular-nums">{formatPercent(csRanking.totals.margin_pct)}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-7">
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                            <CardTitle className="text-base">Peringkat Operator Iklan</CardTitle>
                            <div className="flex items-center gap-1">
                                <span className="mr-1 text-xs text-muted-foreground">Urutkan</span>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={filters.ads_sort === 'profit' ? 'default' : 'outline'}
                                    className="h-7 px-2.5 text-xs"
                                    onClick={() => applyFilter({ ads_sort: 'profit' })}
                                >
                                    Laba
                                </Button>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant={filters.ads_sort === 'gmv' ? 'default' : 'outline'}
                                    className="h-7 px-2.5 text-xs"
                                    onClick={() => applyFilter({ ads_sort: 'gmv' })}
                                >
                                    Omzet
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            {adsRanking.rows.length === 0 ? (
                                <EmptyState
                                    variant="ads"
                                    title="Belum ada operator iklan atau spend iklan"
                                    description="Tugaskan operator iklan ke toko dan input spend iklan harian untuk melihat ROAS Real dan selisih patokan."
                                />
                            ) : (
                                <>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b text-left text-xs text-muted-foreground">
                                                    <th className="py-2 pr-2 font-medium">Operator iklan</th>
                                                    <th className="py-2 pr-2 text-right font-medium">Toko</th>
                                                    <th className="py-2 pr-2 text-right font-medium">Spend</th>
                                                    <th className="py-2 pr-2 text-right font-medium">Omzet bersih</th>
                                                    <th className="py-2 pr-2 text-right font-medium">Profit bersih</th>
                                                    <th className="py-2 pr-2 text-right font-medium">ROAS Real</th>
                                                    <th className="py-2 pr-2 text-right font-medium">
                                                        Selisih vs {formatPercent(adBenchmarkPct, 0)}
                                                    </th>
                                                    <th className="py-2 text-center font-medium">Scale · Tahan · Cut</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {adsRanking.rows.map((row, idx) => (
                                                    <tr key={row.user_id}>
                                                        <td className="py-2 pr-2 font-medium">
                                                            {idx + 1} · {row.name}
                                                        </td>
                                                        <td className="py-2 pr-2 text-right tabular-nums">{row.store_count}</td>
                                                        <td className="py-2 pr-2 text-right tabular-nums">{formatRupiah(row.ad_spend)}</td>
                                                        <td className="py-2 pr-2 text-right tabular-nums">{formatRupiah(row.net_gmv)}</td>
                                                        <td className="py-2 pr-2 text-right tabular-nums">{formatRupiah(row.net_profit)}</td>
                                                        <td className="py-2 pr-2 text-right font-medium tabular-nums">
                                                            {formatRoas(row.roas_real)}
                                                        </td>
                                                        <td className="py-2 pr-2 text-right">
                                                            <Badge
                                                                variant="secondary"
                                                                className={
                                                                    row.diff_vs_benchmark > 0
                                                                        ? 'bg-red-100 text-red-700'
                                                                        : 'bg-emerald-100 text-emerald-700'
                                                                }
                                                            >
                                                                {formatSignedRupiah(row.diff_vs_benchmark)}
                                                            </Badge>
                                                        </td>
                                                        <td className="py-2 text-center">
                                                            <div className="inline-flex items-center gap-1">
                                                                <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                                                                    {row.scale_count}
                                                                </Badge>
                                                                <Badge className="bg-blue-100 text-blue-800 hover:bg-blue-100">
                                                                    {row.hold_count}
                                                                </Badge>
                                                                <Badge className="bg-red-100 text-red-800 hover:bg-red-100">
                                                                    {row.cut_count}
                                                                </Badge>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                ))}
                                                <tr className="border-t-2 font-semibold">
                                                    <td className="py-2 pr-2">Total</td>
                                                    <td className="py-2 pr-2 text-right tabular-nums">{adsRanking.totals.store_count}</td>
                                                    <td className="py-2 pr-2 text-right tabular-nums">{formatRupiah(adsRanking.totals.ad_spend)}</td>
                                                    <td className="py-2 pr-2 text-right tabular-nums">{formatRupiah(adsRanking.totals.net_gmv)}</td>
                                                    <td className="py-2 pr-2 text-right tabular-nums">{formatRupiah(adsRanking.totals.net_profit)}</td>
                                                    <td className="py-2 pr-2 text-right tabular-nums">{formatRoas(adsRanking.totals.roas_real)}</td>
                                                    <td className="py-2 pr-2 text-right tabular-nums">
                                                        {formatSignedRupiah(adsRanking.totals.diff_vs_benchmark)}
                                                    </td>
                                                    <td />
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <p className="mt-3 text-xs leading-relaxed text-muted-foreground">
                                        Selisih vs {formatPercent(adBenchmarkPct, 0)} = spend dikurangi patokan {formatPercent(adBenchmarkPct, 0)} dari omzet bersih (hanya patokan laporan, tidak dipotong dari order). Biaya iklan dipotong ke order proporsional omzet toko hari itu; hari dengan spend tanpa penjualan masuk defisit murni.
                                    </p>
                                </>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* Row 4: Produk terlaris & Nilai persediaan */}
                <div className="grid gap-4 lg:grid-cols-12">
                    <Card className="lg:col-span-6">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">Produk terlaris</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {topProducts.length === 0 ? (
                                <EmptyState
                                    variant="default"
                                    title="Belum ada produk terjual pada periode ini"
                                    description="Daftar produk terlaris akan tampil setelah order masuk pada rentang tanggal ini."
                                />
                            ) : (
                                <div className="divide-y">
                                    {topProducts.map((item) => (
                                        <div
                                            key={item.product_id}
                                            className="flex items-center justify-between gap-3 py-2.5 text-sm"
                                        >
                                            <div className="min-w-0">
                                                <Link
                                                    href={`/produk/${item.product_id}`}
                                                    className="font-medium hover:underline"
                                                >
                                                    {item.name}
                                                </Link>
                                                <span className="ml-2 text-xs text-muted-foreground">
                                                    {item.sku}
                                                </span>
                                            </div>
                                            <div className="flex shrink-0 items-center gap-4 tabular-nums">
                                                <span>{formatInteger(item.total_qty)} pcs</span>
                                                <Badge
                                                    variant="secondary"
                                                    className={
                                                        item.margin_pct < 0
                                                            ? 'bg-red-100 text-red-700'
                                                            : 'bg-muted text-foreground'
                                                    }
                                                >
                                                    {formatPercent(item.margin_pct)} margin
                                                </Badge>
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-6">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">Nilai persediaan</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">
                                {formatRupiah(inventoryValue.total_value)}
                            </div>
                            <p className="mt-2 text-xs leading-relaxed text-muted-foreground">
                                stok fisik × HPP aktif (bukan snapshot) · {formatInteger(inventoryValue.active_sku_count)} SKU aktif · bergeser saat admin menerapkan HPP baru.
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Penerapan HPP terakhir:{' '}
                                <span className="font-medium text-foreground">
                                    {inventoryValue.last_hpp_applied_at
                                        ? `${inventoryValue.last_hpp_applied_at} WIB`
                                        : 'Belum ada riwayat penerapan'}
                                </span>
                            </p>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
