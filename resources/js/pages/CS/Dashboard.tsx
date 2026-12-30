import { ApiStoreNotificationsPanel, type ApiStoreNotificationRow } from '@/components/api-store-notifications-panel';
import { EmptyState } from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { formatInteger, formatPercent, formatRupiah } from '@/utils/format';
import { MaterialKpiCard } from '@/components/material-kpi-card';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, Banknote, ChevronRight, ShoppingBag, TrendingUp } from 'lucide-react';

interface ProfitContribution {
    store_id: number;
    store_name: string;
    share_pct: number;
    is_negative: boolean;
}

interface CsStoreRow {
    store_id: number;
    store_name: string;
    platform: string;
    diproses: number;
    dikirim: number;
    selesai: number;
    retur: number;
    today_net_gmv: number;
    today_profit: number;
    month_net_gmv: number;
    month_profit: number;
}

interface ActionItemRow {
    id: string;
    order_id: number;
    badge: string;
    tone: 'danger' | 'warning';
    no_pesanan: string;
    store_name: string;
    hint: string;
    url: string;
}

interface CsDashboardProps {
    assignedStoreCount: number;
    todaySummary: {
        orders_count: number;
        net_gmv: number;
        uncompleted_profit: number;
        monitor_count: number;
    };
    monthSummary: {
        date_label: string;
        net_gmv: number;
        net_profit: number;
        margin_pct: number;
        order_count: number;
        return_ratio_pct: number;
        is_final: boolean;
        profit_contributions: ProfitContribution[];
    };
    perStore: CsStoreRow[];
    actionItems: ActionItemRow[];
    apiStoreNotifications?: ApiStoreNotificationRow[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
];

export default function CsDashboard({
    assignedStoreCount,
    todaySummary,
    monthSummary,
    perStore,
    actionItems,
    apiStoreNotifications = [],
}: CsDashboardProps) {
    const totals = perStore.reduce(
        (acc, row) => ({
            diproses: acc.diproses + row.diproses,
            dikirim: acc.dikirim + row.dikirim,
            selesai: acc.selesai + row.selesai,
            retur: acc.retur + row.retur,
            today_net_gmv: acc.today_net_gmv + row.today_net_gmv,
            today_profit: acc.today_profit + row.today_profit,
            month_net_gmv: acc.month_net_gmv + row.month_net_gmv,
            month_profit: acc.month_profit + row.month_profit,
        }),
        {
            diproses: 0,
            dikirim: 0,
            selesai: 0,
            retur: 0,
            today_net_gmv: 0,
            today_profit: 0,
            month_net_gmv: 0,
            month_profit: 0,
        },
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard CS" />

            <div className="space-y-5 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Dashboard CS</h1>
                    <p className="text-sm text-muted-foreground">
                        Akumulasi semua toko yang Anda kelola ({assignedStoreCount} toko). Setiap toko hanya dikelola satu CS.
                    </p>
                </div>

                {assignedStoreCount === 0 ? (
                    <EmptyState
                        variant="settings"
                        title="Belum ada toko yang ditugaskan"
                        description="Anda belum terhubung ke toko mana pun. Hubungi Admin untuk penugasan toko sebelum mulai mencatat order."
                    />
                ) : (
                    <>
                        {/* 4 Top KPI Cards */}
                        <ApiStoreNotificationsPanel notifications={apiStoreNotifications} />
                        <div className="grid gap-x-4 gap-y-8 pt-6 sm:grid-cols-2 lg:grid-cols-4">
                            <MaterialKpiCard
                                title="Order Hari Ini"
                                value={formatInteger(todaySummary.orders_count)}
                                icon={ShoppingBag}
                                variant="charcoal"
                                footer={<span>Total pesanan masuk hari ini</span>}
                            />
                            <MaterialKpiCard
                                title="Omzet Hari Ini"
                                value={formatRupiah(todaySummary.net_gmv)}
                                icon={Banknote}
                                variant="blue"
                                footer={<span>Akumulasi {assignedStoreCount} toko</span>}
                            />
                            <MaterialKpiCard
                                title="Laba Hari Ini"
                                value={formatRupiah(todaySummary.uncompleted_profit)}
                                valueClassName={
                                    todaySummary.uncompleted_profit < 0
                                        ? 'text-red-600 dark:text-red-400'
                                        : undefined
                                }
                                icon={TrendingUp}
                                variant={todaySummary.uncompleted_profit < 0 ? 'rose' : 'emerald'}
                                footer={<span>Pesanan belum selesai</span>}
                            />
                            <Link href="/penjualan?tab=perlu_dipantau" className="block">
                                <MaterialKpiCard
                                    title="Perlu Dipantau"
                                    value={formatInteger(todaySummary.monitor_count)}
                                    valueClassName="text-amber-700 dark:text-amber-400"
                                    icon={AlertTriangle}
                                    variant="amber"
                                    footer={
                                        <span className="inline-flex items-center gap-1 font-medium text-primary">
                                            Lihat daftar pesanan <ChevronRight className="h-3.5 w-3.5" />
                                        </span>
                                    }
                                    className="h-full"
                                />
                            </Link>
                        </div>

                        {/* Banner Performa Akumulasi Bulan Ini */}
                        <Card className="bg-slate-50/70 dark:bg-slate-900/40">
                            <CardContent className="p-4 md:p-5">
                                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <h2 className="text-sm font-semibold">
                                        Performa akumulasi bulan ini · {monthSummary.date_label} (WIB)
                                    </h2>
                                    <Badge
                                        variant="secondary"
                                        className={
                                            monthSummary.is_final
                                                ? 'bg-emerald-100 text-emerald-800'
                                                : 'bg-amber-100 text-amber-800'
                                        }
                                    >
                                        {monthSummary.is_final ? 'Final' : 'Sementara'}
                                    </Badge>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                                    <div>
                                        <div className="text-xl font-bold tabular-nums">
                                            {formatRupiah(monthSummary.net_gmv)}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            omzet {assignedStoreCount} toko
                                        </div>
                                    </div>

                                    <div>
                                        <div
                                            className={`text-xl font-bold tabular-nums ${
                                                monthSummary.net_profit < 0 ? 'text-red-600' : ''
                                            }`}
                                        >
                                            {formatRupiah(monthSummary.net_profit)}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            laba bersih (pesanan selesai + sedang dikirim)
                                        </div>
                                    </div>

                                    <div>
                                        <div className="text-xl font-bold tabular-nums">
                                            {formatPercent(monthSummary.margin_pct)}
                                        </div>
                                        <div className="text-xs text-muted-foreground">margin</div>
                                    </div>

                                    <div>
                                        <div className="text-xl font-bold tabular-nums">
                                            {formatInteger(monthSummary.order_count)}
                                        </div>
                                        <div className="text-xs text-muted-foreground">
                                            order · retur {formatPercent(monthSummary.return_ratio_pct)}
                                        </div>
                                    </div>

                                    <div>
                                        <div className="mb-1 text-xs text-muted-foreground">Kontribusi laba</div>
                                        <div className="flex flex-wrap gap-1.5">
                                            {monthSummary.profit_contributions.map((item) => (
                                                <Badge
                                                    key={item.store_id}
                                                    variant="secondary"
                                                    className={
                                                        item.is_negative
                                                            ? 'bg-red-100 text-red-700'
                                                            : 'bg-blue-100 text-blue-800'
                                                    }
                                                >
                                                    {item.store_name} {item.share_pct}%
                                                </Badge>
                                            ))}
                                        </div>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Per toko saya */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Per toko saya</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-left text-xs text-muted-foreground">
                                                <th className="py-2 pr-3 font-medium">Toko</th>
                                                <th className="py-2 pr-3 text-right font-medium">Diproses</th>
                                                <th className="py-2 pr-3 text-right font-medium">Dikirim</th>
                                                <th className="py-2 pr-3 text-right font-medium">Selesai</th>
                                                <th className="py-2 pr-3 text-right font-medium">Retur</th>
                                                <th className="py-2 pr-3 text-right font-medium">Omzet hari ini</th>
                                                <th className="py-2 pr-3 text-right font-medium">Laba hari ini</th>
                                                <th className="py-2 pr-3 text-right font-medium">Omzet bulan ini</th>
                                                <th className="py-2 text-right font-medium">Laba bulan ini</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {perStore.map((row) => (
                                                <tr key={row.store_id} className="hover:bg-muted/30">
                                                    <td className="py-2.5 pr-3 font-medium">{row.store_name}</td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">{row.diproses}</td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">{row.dikirim}</td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">{row.selesai}</td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">{row.retur}</td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">
                                                        {formatRupiah(row.today_net_gmv)}
                                                    </td>
                                                    <td
                                                        className={`py-2.5 pr-3 text-right tabular-nums ${
                                                            row.today_profit < 0 ? 'text-red-600' : ''
                                                        }`}
                                                    >
                                                        {formatRupiah(row.today_profit)}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">
                                                        {formatRupiah(row.month_net_gmv)}
                                                    </td>
                                                    <td
                                                        className={`py-2.5 text-right font-medium tabular-nums ${
                                                            row.month_profit < 0 ? 'text-red-600' : ''
                                                        }`}
                                                    >
                                                        {formatRupiah(row.month_profit)}
                                                    </td>
                                                </tr>
                                            ))}
                                            <tr className="border-t-2 bg-blue-50/60 font-semibold dark:bg-blue-950/20">
                                                <td className="py-2.5 pr-3">Total {assignedStoreCount} toko</td>
                                                <td className="py-2.5 pr-3 text-right tabular-nums">{totals.diproses}</td>
                                                <td className="py-2.5 pr-3 text-right tabular-nums">{totals.dikirim}</td>
                                                <td className="py-2.5 pr-3 text-right tabular-nums">{totals.selesai}</td>
                                                <td className="py-2.5 pr-3 text-right tabular-nums">{totals.retur}</td>
                                                <td className="py-2.5 pr-3 text-right tabular-nums">
                                                    {formatRupiah(totals.today_net_gmv)}
                                                </td>
                                                <td className="py-2.5 pr-3 text-right tabular-nums">
                                                    {formatRupiah(totals.today_profit)}
                                                </td>
                                                <td className="py-2.5 pr-3 text-right tabular-nums">
                                                    {formatRupiah(totals.month_net_gmv)}
                                                </td>
                                                <td className="py-2.5 text-right tabular-nums">
                                                    {formatRupiah(totals.month_profit)}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Perlu tindakan */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Perlu tindakan</CardTitle>
                            </CardHeader>
                            <CardContent>
                                {actionItems.length === 0 ? (
                                    <EmptyState
                                        variant="orders"
                                        title="Tidak ada order yang perlu tindakan"
                                        description="Semua order toko Anda dalam kondisi aman dan nomor resi sudah lengkap."
                                        actionLabel="Buat Order Baru"
                                        actionHref="/order/buat"
                                    />
                                ) : (
                                    <div className="divide-y">
                                        {actionItems.map((item) => (
                                            <Link
                                                key={item.id}
                                                href={item.url}
                                                className="flex flex-wrap items-center justify-between gap-3 py-2.5 text-sm transition-colors hover:bg-muted/40"
                                            >
                                                <div className="flex flex-wrap items-center gap-3">
                                                    <Badge
                                                        variant="secondary"
                                                        className={
                                                            item.tone === 'danger'
                                                                ? 'bg-red-100 text-red-700'
                                                                : 'bg-amber-100 text-amber-800'
                                                        }
                                                    >
                                                        {item.badge}
                                                    </Badge>
                                                    <span className="font-mono font-medium">{item.no_pesanan}</span>
                                                    <span className="text-muted-foreground">{item.store_name}</span>
                                                </div>
                                                <div className="flex items-center gap-1.5 text-muted-foreground">
                                                    <span>{item.hint}</span>
                                                    <ChevronRight className="h-4 w-4" />
                                                </div>
                                            </Link>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
