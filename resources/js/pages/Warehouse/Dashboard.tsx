import { EmptyState } from '@/components/empty-state';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { formatInteger } from '@/utils/format';
import { Head, Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useEffect, useState } from 'react';

interface CourierSessionRow {
    courier_name: string;
    session: string;
    menunggu: number;
    packing: number;
    diterima: number;
}

interface WarehouseDashboardProps {
    counts: {
        menunggu_packing: number;
        proses_packing: number;
        diterima_kurir: number;
    };
    nextSession: {
        label: string;
        target_iso: string;
    };
    courierSessions: CourierSessionRow[];
    tasks: {
        near_session_count: number;
        ready_before_minutes: number;
        pending_returns_count: number;
        low_stock_skus_count: number;
        draft_opnames_count: number;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
];

function formatCountdown(targetIso: string): string {
    const diffMs = Math.max(0, new Date(targetIso).getTime() - Date.now());
    const totalSec = Math.floor(diffMs / 1000);
    const hrs = Math.floor(totalSec / 3600);
    const mins = Math.floor((totalSec % 3600) / 60);
    const secs = totalSec % 60;
    return [hrs, mins, secs].map((n) => String(n).padStart(2, '0')).join(':');
}

export default function WarehouseDashboard({
    counts,
    nextSession,
    courierSessions,
    tasks,
}: WarehouseDashboardProps) {
    const [countdown, setCountdown] = useState(() => formatCountdown(nextSession.target_iso));

    useEffect(() => {
        setCountdown(formatCountdown(nextSession.target_iso));
        const id = window.setInterval(() => {
            setCountdown(formatCountdown(nextSession.target_iso));
        }, 1000);
        return () => window.clearInterval(id);
    }, [nextSession.target_iso]);

    const taskList = [
        {
            show: tasks.near_session_count > 0,
            badge: `${formatInteger(tasks.near_session_count)} paket belum siap`,
            tone: 'bg-amber-100 text-amber-800',
            text: `sesi ${nextSession.label} kurang dari ${tasks.ready_before_minutes} menit`,
            href: '/gudang/antrean',
        },
        {
            show: tasks.pending_returns_count > 0,
            badge: `${formatInteger(tasks.pending_returns_count)} retur`,
            tone: 'bg-blue-100 text-blue-700',
            text: 'menunggu konfirmasi kondisi',
            href: '/gudang/retur-masuk',
        },
        {
            show: tasks.low_stock_skus_count > 0,
            badge: `${formatInteger(tasks.low_stock_skus_count)} SKU`,
            tone: 'bg-amber-100 text-amber-800',
            text: 'stok menipis',
            href: '/produk?low_stock=1',
        },
        {
            show: tasks.draft_opnames_count > 0,
            badge: `${formatInteger(tasks.draft_opnames_count)} opname`,
            tone: 'bg-blue-100 text-blue-700',
            text: 'sesi stock opname masih berjalan',
            href: '/gudang/stok',
        },
    ].filter((t) => t.show);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard Gudang" />

            <div className="space-y-5 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Dashboard Gudang</h1>
                    <p className="text-sm text-muted-foreground">
                        Beban kerja hari ini per kurir dan sesi jemputan (WIB). Harga jual dan laba tidak tampil.
                    </p>
                </div>

                {/* 4 Top KPI Cards */}
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="p-4">
                            <div className="text-2xl font-bold tabular-nums">
                                {formatInteger(counts.menunggu_packing)}
                            </div>
                            <div className="mt-1 text-xs text-muted-foreground">Menunggu Packing</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <div className="text-2xl font-bold tabular-nums">
                                {formatInteger(counts.proses_packing)}
                            </div>
                            <div className="mt-1 text-xs text-muted-foreground">Proses Packing</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-4">
                            <div className="text-2xl font-bold tabular-nums">
                                {formatInteger(counts.diterima_kurir)}
                            </div>
                            <div className="mt-1 text-xs text-muted-foreground">Diterima Kurir (hari ini)</div>
                        </CardContent>
                    </Card>
                    <Card className="border-amber-200 bg-amber-50/70 dark:border-amber-900/50 dark:bg-amber-950/20">
                        <CardContent className="p-4">
                            <div className="font-mono text-2xl font-bold tabular-nums text-amber-900 dark:text-amber-200">
                                {countdown}
                            </div>
                            <div className="mt-1 text-xs text-amber-800 dark:text-amber-300">
                                ke sesi {nextSession.label} WIB
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Per kurir & sesi + Tugas hari ini */}
                <div className="grid gap-4 lg:grid-cols-12">
                    <Card className="lg:col-span-7">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">Per kurir dan sesi</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {courierSessions.length === 0 ? (
                                <EmptyState
                                    variant="warehouse"
                                    title="Antrean gudang kosong"
                                    description="Belum ada pesanan yang perlu dipacking atau diserahkan ke kurir hari ini."
                                    actionLabel="Buka Antrean Gudang"
                                    actionHref="/gudang/antrean"
                                />
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b text-left text-xs text-muted-foreground">
                                                <th className="py-2 pr-3 font-medium">Kurir</th>
                                                <th className="py-2 pr-3 font-medium">Sesi</th>
                                                <th className="py-2 pr-3 text-right font-medium">Menunggu</th>
                                                <th className="py-2 pr-3 text-right font-medium">Packing</th>
                                                <th className="py-2 text-right font-medium">Diterima</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {courierSessions.map((row) => (
                                                <tr key={`${row.courier_name}-${row.session}`}>
                                                    <td className="py-2.5 pr-3 font-medium">{row.courier_name}</td>
                                                    <td className="py-2.5 pr-3 tabular-nums">{row.session}</td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">{row.menunggu}</td>
                                                    <td className="py-2.5 pr-3 text-right tabular-nums">{row.packing}</td>
                                                    <td className="py-2.5 text-right tabular-nums">{row.diterima}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-5">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base">Tugas hari ini</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {taskList.length === 0 ? (
                                <EmptyState
                                    variant="warehouse"
                                    title="Tidak ada tugas mendesak"
                                    description="Retur masuk, stok menipis, dan jadwal sesi jemputan dalam kondisi aman."
                                />
                            ) : (
                                <div className="divide-y">
                                    {taskList.map((task) => (
                                        <Link
                                            key={task.badge}
                                            href={task.href}
                                            className="flex items-center justify-between gap-2 py-2.5 text-sm transition-colors hover:bg-muted/40"
                                        >
                                            <div className="flex items-center gap-2.5">
                                                <Badge variant="secondary" className={task.tone}>
                                                    {task.badge}
                                                </Badge>
                                                <span className="text-muted-foreground">{task.text}</span>
                                            </div>
                                            <ChevronRight className="h-4 w-4 text-muted-foreground" />
                                        </Link>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
