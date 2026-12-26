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
import { formatPercent, formatRupiah } from '@/utils/format';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Download, RefreshCw, Search } from 'lucide-react';
import { useState } from 'react';

interface PlatformRow {
    platform: string;
    label: string;
    net_gmv: number;
    net_profit: number;
    order_count: number;
}

interface BenchmarkStoreRow {
    store_id: number;
    store_name: string;
    return_benchmark_status: 'below' | 'above' | 'no_data';
    ad_benchmark_status: 'below' | 'above' | 'pure_deficit' | 'no_data';
    return_realization_pct: number;
    return_loss: number;
    ad_spend: number;
    is_final: boolean;
}

interface AuditLogRow {
    id: number;
    time_wib: string;
    user_name: string;
    action: string;
    action_label: string;
    table_name: string;
    record_id: number | null;
    before_summary: string;
    after_summary: string;
    reason: string | null;
}

interface ReturnRow {
    id: number;
    order_id: number;
    no_pesanan: string;
    store_name: string;
    tanggal: string | null;
    reason: string;
    shipping_bearer: string;
    is_shipping_cost_missing: boolean;
    condition: string;
    hpp_loss: number;
    packing_loss: number;
    shipping_loss: number;
    total_loss: number;
    confirmed_by: string | null;
}

interface ManualHandoverRow {
    id: number;
    time_wib: string;
    pickup_session: string;
    no_pesanan: string;
    store_name: string;
    courier_name: string;
    user_name: string;
    manual_reason: string;
    is_cancelled: boolean;
}

interface WarningOrderRow {
    id: number;
    no_pesanan: string;
    store_name: string;
    cs_name: string;
    tanggal: string | null;
    total_jual: number;
    net_profit: number;
    margin_pct: number;
    warning_type: string;
    cs_warning_reason: string | null;
    is_reviewed_by_admin: boolean;
}

interface FinancialAuditProps {
    tab: string;
    summary: {
        net_gmv: number;
        net_profit: number;
        profit_completed: number;
        profit_in_transit: number;
        return_loss: number;
        return_hpp_loss: number;
        return_packing_loss: number;
        return_shipping_loss: number;
        is_final: boolean;
    };
    byPlatform: PlatformRow[];
    benchmarkComparison: {
        return_benchmark_pct: number;
        ad_benchmark_pct: number;
        stores: BenchmarkStoreRow[];
        zero_sales_ad_days: Array<{
            store_id: number;
            store_name: string;
            ad_date: string;
            spend: number;
        }>;
    };
    auditPreview: AuditLogRow[];
    auditLogs: {
        data: AuditLogRow[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    returnsList: ReturnRow[];
    returnByReason: Array<{ reason: string; count: number; total_loss: number }>;
    manualHandovers: ManualHandoverRow[];
    warningOrders: WarningOrderRow[];
    monthOptions: Array<{ value: string; label: string }>;
    auditActions: string[];
    auditUsers: Array<{ id: number; name: string }>;
    filters: {
        tab: string;
        month: string;
        date_from: string;
        date_to: string;
        date_label: string;
        audit_user_id: string;
        audit_action: string;
        audit_search: string;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Laporan & Audit', href: '/laporan/keuangan' },
];

const CONDITION_LABEL: Record<string, string> = {
    pending: 'Menunggu konfirmasi',
    sellable: 'Layak jual',
    unsellable: 'Tidak layak jual',
    lost: 'Tidak sampai',
};

export default function FinancialAudit({
    tab,
    summary,
    byPlatform,
    benchmarkComparison,
    auditPreview,
    auditLogs,
    returnsList,
    manualHandovers,
    warningOrders,
    monthOptions,
    auditActions,
    auditUsers,
    filters,
}: FinancialAuditProps) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const hasError = Object.keys(errors ?? {}).length > 0;
    const [auditSearch, setAuditSearch] = useState(filters.audit_search ?? '');

    const applyFilter = (patch: Partial<typeof filters>) => {
        router.get(
            '/laporan/keuangan',
            { ...filters, ...patch },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const buildExportUrl = (format: 'xlsx' | 'csv') => {
        const params = new URLSearchParams({
            month: filters.month,
            date_from: filters.date_from,
            date_to: filters.date_to,
            format,
        });
        return `/laporan/keuangan/ekspor?${params.toString()}`;
    };

    const tabs = [
        { key: 'keuangan', label: 'Laporan keuangan' },
        { key: 'audit', label: 'Audit log' },
        { key: 'retur', label: `Retur (${returnsList.length})` },
        { key: 'serah_terima_manual', label: `Serah terima manual (${manualHandovers.length})` },
        { key: 'peringatan', label: `Order bertanda peringatan (${warningOrders.length})` },
    ];

    const renderBenchmarkBadge = (status: string) => {
        switch (status) {
            case 'below':
                return (
                    <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                        Di bawah patokan
                    </Badge>
                );
            case 'above':
                return (
                    <Badge className="bg-red-100 text-red-700 hover:bg-red-100">
                        Di atas patokan
                    </Badge>
                );
            case 'pure_deficit':
                return (
                    <Badge className="bg-red-100 text-red-700 hover:bg-red-100">
                        Defisit murni
                    </Badge>
                );
            default:
                return (
                    <Badge variant="secondary" className="text-muted-foreground">
                        Belum ada data
                    </Badge>
                );
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Laporan Keuangan dan Audit" />

            <div className="space-y-5 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Laporan Keuangan dan Audit
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Laba pesanan selesai dipisah dari laba pesanan sedang dikirim ({filters.date_label} · WIB). Perubahan HPP, stok, parameter, dan status tercatat.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Select
                            value={filters.month}
                            onValueChange={(value) =>
                                applyFilter({ month: value, date_from: '', date_to: '' })
                            }
                        >
                            <SelectTrigger className="w-[175px]">
                                <SelectValue placeholder="Pilih bulan" />
                            </SelectTrigger>
                            <SelectContent>
                                {monthOptions.map((opt) => (
                                    <SelectItem key={opt.value} value={opt.value}>
                                        {opt.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <Button
                            variant="outline"
                            onClick={() =>
                                router.get(
                                    '/laporan/keuangan',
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
                                    Ekspor Excel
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
                        onRetry={() => router.get('/laporan/keuangan')}
                        retryLabel="Reset filter"
                    />
                )}

                {/* Sub-tabs */}
                <div className="flex flex-wrap gap-1 border-b pb-0">
                    {tabs.map((t) => (
                        <button
                            key={t.key}
                            type="button"
                            onClick={() => applyFilter({ tab: t.key })}
                            className={`border-b-2 px-3 py-2 text-sm font-medium transition-colors ${
                                tab === t.key
                                    ? 'border-primary text-primary'
                                    : 'border-transparent text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            {t.label}
                        </button>
                    ))}
                </div>

                {/* TAB 1: Laporan Keuangan */}
                {tab === 'keuangan' && (
                    <>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <Card>
                                <CardContent className="p-4">
                                    <div className="text-xl font-bold tabular-nums">
                                        {formatRupiah(summary.net_gmv)}
                                    </div>
                                    <div className="mt-1 text-xs text-muted-foreground">omzet bersih</div>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardContent className="p-4">
                                    <div
                                        className={`text-xl font-bold tabular-nums ${
                                            summary.net_profit < 0 ? 'text-red-600' : ''
                                        }`}
                                    >
                                        {formatRupiah(summary.net_profit)}
                                    </div>
                                    <div className="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground">
                                        <span>laba bersih (pesanan selesai + sedang dikirim)</span>
                                        <Badge
                                            variant="secondary"
                                            className={
                                                summary.is_final
                                                    ? 'bg-emerald-100 text-emerald-800'
                                                    : 'bg-amber-100 text-amber-800'
                                            }
                                        >
                                            {summary.is_final ? 'Final' : 'Sementara'}
                                        </Badge>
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
                                    <div className="text-xl font-bold tabular-nums">
                                        {formatRupiah(summary.return_loss)}
                                    </div>
                                    <div className="mt-1 text-xs text-muted-foreground">
                                        kerugian retur (HPP + packing + ongkir)
                                    </div>
                                </CardContent>
                            </Card>
                        </div>

                        <div className="grid gap-4 lg:grid-cols-12">
                            {/* Left: Per platform + Realisasi retur & iklan vs patokan */}
                            <div className="space-y-4 lg:col-span-6">
                                <Card>
                                    <CardHeader className="pb-3">
                                        <CardTitle className="text-base">Per platform</CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b text-left text-xs text-muted-foreground">
                                                    <th className="py-2 pr-3 font-medium">Platform</th>
                                                    <th className="py-2 pr-3 text-right font-medium">Omzet</th>
                                                    <th className="py-2 text-right font-medium">Laba</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {byPlatform.map((row) => (
                                                    <tr key={row.platform}>
                                                        <td className="py-2.5 pr-3 font-medium">{row.label}</td>
                                                        <td className="py-2.5 pr-3 text-right tabular-nums">
                                                            {formatRupiah(row.net_gmv)}
                                                        </td>
                                                        <td
                                                            className={`py-2.5 text-right font-medium tabular-nums ${
                                                                row.net_profit < 0 ? 'text-red-600' : ''
                                                            }`}
                                                        >
                                                            {formatRupiah(row.net_profit)}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </CardContent>
                                </Card>

                                <Card>
                                    <CardHeader className="pb-3">
                                        <CardTitle className="text-base">
                                            Realisasi retur dan iklan vs patokan
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        {benchmarkComparison.stores.length === 0 ? (
                                            <EmptyState
                                                variant="default"
                                                title="Belum ada toko aktif"
                                                description="Data perbandingan patokan retur dan iklan akan muncul di sini."
                                            />
                                        ) : (
                                            <div className="overflow-x-auto">
                                                <table className="w-full text-sm">
                                                    <thead>
                                                        <tr className="border-b text-left text-xs text-muted-foreground">
                                                            <th className="py-2 pr-3 font-medium">Toko</th>
                                                            <th className="py-2 pr-3 font-medium">
                                                                Kerugian retur vs patokan {formatPercent(benchmarkComparison.return_benchmark_pct, 0)}
                                                            </th>
                                                            <th className="py-2 font-medium">
                                                                Patokan iklan {formatPercent(benchmarkComparison.ad_benchmark_pct, 0)}
                                                            </th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y">
                                                        {benchmarkComparison.stores.map((row) => (
                                                            <tr key={row.store_id}>
                                                                <td className="py-2.5 pr-3 font-medium">
                                                                    {row.store_name}
                                                                </td>
                                                                <td className="py-2.5 pr-3">
                                                                    {renderBenchmarkBadge(row.return_benchmark_status)}
                                                                </td>
                                                                <td className="py-2.5">
                                                                    {renderBenchmarkBadge(row.ad_benchmark_status)}
                                                                </td>
                                                            </tr>
                                                        ))}
                                                        {benchmarkComparison.zero_sales_ad_days.length > 0 && (
                                                            <tr>
                                                                <td className="py-2.5 pr-3 font-medium">
                                                                    Hari spend tanpa penjualan ({benchmarkComparison.zero_sales_ad_days.length} hari)
                                                                </td>
                                                                <td className="py-2.5 pr-3" />
                                                                <td className="py-2.5">
                                                                    <Badge className="bg-red-100 text-red-700 hover:bg-red-100">
                                                                        Defisit murni
                                                                    </Badge>
                                                                </td>
                                                            </tr>
                                                        )}
                                                    </tbody>
                                                </table>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            </div>

                            {/* Right: Audit log preview */}
                            <Card className="lg:col-span-6">
                                <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                                    <CardTitle className="text-base">Audit log</CardTitle>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => applyFilter({ tab: 'audit' })}
                                    >
                                        Lihat semua
                                    </Button>
                                </CardHeader>
                                <CardContent>
                                    {auditPreview.length === 0 ? (
                                        <EmptyState
                                            variant="default"
                                            title="Belum ada catatan audit log"
                                            description="Perubahan HPP, stok, parameter biaya, serah terima, dan status order tercatat otomatis di sini."
                                        />
                                    ) : (
                                        <div className="overflow-x-auto">
                                            <table className="w-full text-sm">
                                                <thead>
                                                    <tr className="border-b text-left text-xs text-muted-foreground">
                                                        <th className="py-2 pr-2 font-medium">Waktu (WIB)</th>
                                                        <th className="py-2 pr-2 font-medium">Pengguna</th>
                                                        <th className="py-2 pr-2 font-medium">Aksi</th>
                                                        <th className="py-2 pr-2 font-medium">Sebelum</th>
                                                        <th className="py-2 font-medium">Sesudah</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y">
                                                    {auditPreview.map((log) => (
                                                        <tr key={log.id} className="align-top">
                                                            <td className="whitespace-nowrap py-2.5 pr-2 text-xs text-muted-foreground">
                                                                {log.time_wib}
                                                            </td>
                                                            <td className="py-2.5 pr-2 font-medium">{log.user_name}</td>
                                                            <td className="py-2.5 pr-2">{log.action_label}</td>
                                                            <td className="max-w-[160px] break-words py-2.5 pr-2 text-xs text-muted-foreground">
                                                                {log.before_summary}
                                                            </td>
                                                            <td className="max-w-[160px] break-words py-2.5 text-xs">
                                                                {log.after_summary}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        </div>
                    </>
                )}

                {/* TAB 2: Full Audit Log */}
                {tab === 'audit' && (
                    <Card>
                        <CardHeader className="pb-3">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <CardTitle className="text-base">Riwayat Audit Log</CardTitle>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Select
                                        value={filters.audit_user_id}
                                        onValueChange={(value) => applyFilter({ audit_user_id: value })}
                                    >
                                        <SelectTrigger className="w-[170px]">
                                            <SelectValue placeholder="Semua pengguna" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">Semua pengguna</SelectItem>
                                            {auditUsers.map((u) => (
                                                <SelectItem key={u.id} value={String(u.id)}>
                                                    {u.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>

                                    <Select
                                        value={filters.audit_action}
                                        onValueChange={(value) => applyFilter({ audit_action: value })}
                                    >
                                        <SelectTrigger className="w-[200px]">
                                            <SelectValue placeholder="Semua aksi" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">Semua aksi</SelectItem>
                                            {auditActions.map((act) => (
                                                <SelectItem key={act} value={act}>
                                                    {act}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>

                                    <form
                                        className="flex items-center gap-1"
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            applyFilter({ audit_search: auditSearch });
                                        }}
                                    >
                                        <Input
                                            value={auditSearch}
                                            onChange={(e) => setAuditSearch(e.target.value)}
                                            placeholder="Cari aksi / alasan..."
                                            className="w-[190px]"
                                        />
                                        <Button type="submit" size="sm" variant="outline">
                                            <Search className="h-4 w-4" />
                                        </Button>
                                    </form>
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent>
                            {auditLogs.data.length === 0 ? (
                                <EmptyState
                                    variant="filter"
                                    title="Tidak ada catatan audit log yang cocok"
                                    description="Atur ulang filter pengguna, aksi, atau kata kunci pencarian."
                                    actionLabel="Reset Filter"
                                    onAction={() =>
                                        applyFilter({
                                            audit_user_id: 'all',
                                            audit_action: 'all',
                                            audit_search: '',
                                        })
                                    }
                                />
                            ) : (
                                <>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b text-left text-xs text-muted-foreground">
                                                    <th className="py-2 pr-3 font-medium">Waktu (WIB)</th>
                                                    <th className="py-2 pr-3 font-medium">Pengguna</th>
                                                    <th className="py-2 pr-3 font-medium">Aksi</th>
                                                    <th className="py-2 pr-3 font-medium">Sebelum</th>
                                                    <th className="py-2 pr-3 font-medium">Sesudah</th>
                                                    <th className="py-2 font-medium">Alasan</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {auditLogs.data.map((log) => (
                                                    <tr key={log.id} className="align-top">
                                                        <td className="whitespace-nowrap py-2.5 pr-3 text-xs text-muted-foreground">
                                                            {log.time_wib}
                                                        </td>
                                                        <td className="py-2.5 pr-3 font-medium">{log.user_name}</td>
                                                        <td className="py-2.5 pr-3">
                                                            <div>{log.action_label}</div>
                                                            <div className="text-xs text-muted-foreground">
                                                                {log.table_name}
                                                                {log.record_id ? ` #${log.record_id}` : ''}
                                                            </div>
                                                        </td>
                                                        <td className="max-w-[220px] break-words py-2.5 pr-3 text-xs text-muted-foreground">
                                                            {log.before_summary}
                                                        </td>
                                                        <td className="max-w-[220px] break-words py-2.5 pr-3 text-xs">
                                                            {log.after_summary}
                                                        </td>
                                                        <td className="max-w-[200px] break-words py-2.5 text-xs text-muted-foreground">
                                                            {log.reason || '-'}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>

                                    {auditLogs.links.length > 3 && (
                                        <div className="mt-4 flex flex-wrap gap-1">
                                            {auditLogs.links.map((link, i) => (
                                                <Button
                                                    key={i}
                                                    type="button"
                                                    size="sm"
                                                    variant={link.active ? 'default' : 'outline'}
                                                    disabled={!link.url}
                                                    onClick={() => link.url && router.visit(link.url)}
                                                    dangerouslySetInnerHTML={{ __html: link.label }}
                                                />
                                            ))}
                                        </div>
                                    )}
                                </>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* TAB 3: Retur */}
                {tab === 'retur' && (
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">
                                Rincian Kerugian Retur (HPP {formatRupiah(summary.return_hpp_loss)} · Packing{' '}
                                {formatRupiah(summary.return_packing_loss)} · Ongkir{' '}
                                {formatRupiah(summary.return_shipping_loss)})
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            {returnsList.length === 0 ? (
                                <EmptyState
                                    variant="returns"
                                    title="Tidak ada order retur pada periode ini"
                                    description="Semua pesanan pada periode terpilih berjalan tanpa retur."
                                />
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-left text-xs text-muted-foreground">
                                                <th className="py-2 pr-3 font-medium">No. Pesanan</th>
                                                <th className="py-2 pr-3 font-medium">Toko</th>
                                                <th className="py-2 pr-3 font-medium">Alasan</th>
                                                <th className="py-2 pr-3 font-medium">Penanggung Ongkir</th>
                                                <th className="py-2 pr-3 font-medium">Kondisi</th>
                                                <th className="py-2 text-right font-medium">Total Kerugian</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {returnsList.map((ret) => (
                                                <tr key={ret.id}>
                                                    <td className="py-2.5 pr-3 font-mono font-medium">
                                                        {ret.no_pesanan}
                                                    </td>
                                                    <td className="py-2.5 pr-3">{ret.store_name}</td>
                                                    <td className="py-2.5 pr-3">{ret.reason}</td>
                                                    <td className="py-2.5 pr-3">
                                                        {ret.shipping_bearer === 'seller' ? 'Penjual' : 'Marketplace'}
                                                        {ret.is_shipping_cost_missing && (
                                                            <Badge className="ml-2 bg-amber-100 text-amber-800 hover:bg-amber-100">
                                                                Ongkir belum diisi
                                                            </Badge>
                                                        )}
                                                    </td>
                                                    <td className="py-2.5 pr-3">
                                                        {CONDITION_LABEL[ret.condition] ?? ret.condition}
                                                    </td>
                                                    <td className="py-2.5 text-right font-medium tabular-nums">
                                                        {formatRupiah(ret.total_loss)}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* TAB 4: Serah Terima Manual */}
                {tab === 'serah_terima_manual' && (
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                            <CardTitle className="text-base">Serah Terima Manual (Perlu Dicek)</CardTitle>
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/laporan/riwayat-serah-terima?method=manual_force">
                                    Buka Riwayat Serah Terima
                                </Link>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            {manualHandovers.length === 0 ? (
                                <EmptyState
                                    variant="warehouse"
                                    title="Tidak ada serah terima manual"
                                    description="Semua serah terima kurir pada periode ini dilakukan lewat scan atau ketik resi."
                                />
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-left text-xs text-muted-foreground">
                                                <th className="py-2 pr-3 font-medium">Waktu (WIB)</th>
                                                <th className="py-2 pr-3 font-medium">Sesi</th>
                                                <th className="py-2 pr-3 font-medium">No. Pesanan</th>
                                                <th className="py-2 pr-3 font-medium">Kurir</th>
                                                <th className="py-2 pr-3 font-medium">Petugas</th>
                                                <th className="py-2 pr-3 font-medium">Alasan Manual</th>
                                                <th className="py-2 font-medium">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {manualHandovers.map((row) => (
                                                <tr key={row.id}>
                                                    <td className="py-2.5 pr-3 text-xs text-muted-foreground">
                                                        {row.time_wib}
                                                    </td>
                                                    <td className="py-2.5 pr-3 tabular-nums">{row.pickup_session}</td>
                                                    <td className="py-2.5 pr-3 font-mono font-medium">
                                                        {row.no_pesanan}
                                                    </td>
                                                    <td className="py-2.5 pr-3">{row.courier_name}</td>
                                                    <td className="py-2.5 pr-3">{row.user_name}</td>
                                                    <td className="py-2.5 pr-3 text-muted-foreground">
                                                        {row.manual_reason}
                                                    </td>
                                                    <td className="py-2.5">
                                                        <Badge
                                                            variant="secondary"
                                                            className={
                                                                row.is_cancelled
                                                                    ? 'bg-red-100 text-red-700'
                                                                    : 'bg-blue-100 text-blue-700'
                                                            }
                                                        >
                                                            {row.is_cancelled ? 'Dibatalkan' : 'Diserahkan'}
                                                        </Badge>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* TAB 5: Order Bertanda Peringatan */}
                {tab === 'peringatan' && (
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-3">
                            <CardTitle className="text-base">Order Bertanda Peringatan</CardTitle>
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/order-peringatan">Buka Halaman Order Peringatan</Link>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            {warningOrders.length === 0 ? (
                                <EmptyState
                                    variant="orders"
                                    title="Tidak ada order bertanda peringatan"
                                    description="Semua order pada periode terpilih berada di atas ambang margin aman."
                                />
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-left text-xs text-muted-foreground">
                                                <th className="py-2 pr-3 font-medium">No. Pesanan</th>
                                                <th className="py-2 pr-3 font-medium">Toko</th>
                                                <th className="py-2 pr-3 font-medium">CS</th>
                                                <th className="py-2 pr-3 text-right font-medium">Total Jual</th>
                                                <th className="py-2 pr-3 text-right font-medium">Laba</th>
                                                <th className="py-2 pr-3 text-right font-medium">Margin</th>
                                                <th className="py-2 pr-3 font-medium">Peringatan</th>
                                                <th className="py-2 font-medium">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {warningOrders.map((order) => (
                                                <tr key={order.id}>
                                                    <td className="py-2.5 pr-3 font-mono font-medium">
                                                        {order.no_pesanan}
                                                    </td>
                                                    <td className="py-2.5 pr-3">{order.store_name}</td>
                                                    <td className="py-2.5 pr-3 text-muted-foreground">{order.cs_name}</td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">
                                                        {formatRupiah(order.total_jual)}
                                                    </td>
                                                    <td
                                                        className={`py-2.5 pr-3 text-right font-medium tabular-nums ${
                                                            order.net_profit < 0 ? 'text-red-600' : ''
                                                        }`}
                                                    >
                                                        {formatRupiah(order.net_profit)}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">
                                                        {formatPercent(order.margin_pct)}
                                                    </td>
                                                    <td className="py-2.5 pr-3">
                                                        <Badge
                                                            variant="secondary"
                                                            className={
                                                                order.warning_type === 'negative_profit'
                                                                    ? 'bg-red-100 text-red-700'
                                                                    : 'bg-amber-100 text-amber-800'
                                                            }
                                                        >
                                                            {order.warning_type === 'negative_profit'
                                                                ? 'Laba negatif'
                                                                : 'Margin rendah'}
                                                        </Badge>
                                                    </td>
                                                    <td className="py-2.5">
                                                        <Link
                                                            href={`/koreksi-order/${order.id}`}
                                                            className="text-xs font-medium text-primary hover:underline"
                                                        >
                                                            Koreksi
                                                        </Link>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
