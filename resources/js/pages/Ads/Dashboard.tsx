import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/Layouts/app-layout';
import { formatPercent, formatRupiah } from '@/utils/format';
import { Head, Link, router } from '@inertiajs/react';
import React from 'react';

interface Props {
    dashboard: {
        period: string;
        start_date: string;
        end_date: string;
        store_count: number;
        summary: {
            total_spend: number;
            total_net_gmv: number;
            total_net_profit: number;
            total_roas: number;
            prima_roas: number;
            bep_roas: number;
        };
        recommendations: {
            scale_up: number;
            hold: number;
            cut_loss: number;
        };
        stores: {
            store_id: number;
            store_name: string;
            platform: string;
            spend: number;
            net_gmv: number;
            roas_real: number;
            net_profit: number;
            recommendation: string;
        }[];
    };
    sortBy: string;
}

export default function AdsDashboard({ dashboard, sortBy }: Props) {
    const { summary, recommendations, stores } = dashboard;

    return (
        <AppLayout breadcrumbs={[{ title: 'Dashboard Operator Iklan', href: '/iklan/dashboard' }]}>
            <Head title="Dashboard Operator Iklan" />
            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Dashboard Operator Iklan</h1>
                        <p className="text-sm text-muted-foreground">
                            Akumulasi {dashboard.store_count} toko yang ditugaskan admin kepada Anda.
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Select
                            value={dashboard.period}
                            onValueChange={(v) => router.get('/iklan/dashboard', { period: v, sort_by: sortBy }, { preserveState: true })}
                        >
                            <SelectTrigger className="w-40">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="today">Hari ini</SelectItem>
                                <SelectItem value="week">Minggu ini</SelectItem>
                                <SelectItem value="month">Bulan ini</SelectItem>
                            </SelectContent>
                        </Select>
                        <div className="rounded-md border px-3 py-2 text-sm text-muted-foreground">
                            {dashboard.start_date} s.d. {dashboard.end_date}
                        </div>
                    </div>
                </div>

                {/* KPI */}
                <div className="grid grid-cols-1 gap-4 md:grid-cols-4">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">Spend iklan</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{formatRupiah(summary.total_spend)}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">Omzet bersih</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{formatRupiah(summary.total_net_gmv)}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">Profit bersih</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{formatRupiah(summary.total_net_profit)}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">ROAS Real akumulasi</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{formatPercent(summary.total_roas, 1).replace('%', 'x')}</div>
                            <p className="text-xs text-muted-foreground">
                                prima {formatPercent(summary.prima_roas, 2).replace('%', 'x')} · BEP {formatPercent(summary.bep_roas, 2).replace('%', 'x')}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Rekomendasi */}
                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="text-base">Rekomendasi {dashboard.store_count} toko</CardTitle>
                    </CardHeader>
                    <CardContent className="flex flex-wrap gap-3">
                        <Badge variant="default">Scale Up {recommendations.scale_up}</Badge>
                        <Badge variant="secondary">Pertahankan {recommendations.hold}</Badge>
                        <Badge variant="destructive">Cut Loss {recommendations.cut_loss}</Badge>
                    </CardContent>
                </Card>

                {/* Table */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <CardTitle className="text-base">Toko yang saya kelola</CardTitle>
                        <div className="flex gap-1">
                            {(['profit', 'roas', 'spend'] as const).map((key) => (
                                <Button
                                    key={key}
                                    size="sm"
                                    variant={sortBy === key ? 'default' : 'outline'}
                                    onClick={() => router.get('/iklan/dashboard', { period: dashboard.period, sort_by: key }, { preserveState: true })}
                                >
                                    {key === 'profit' ? 'Profit' : key === 'roas' ? 'ROAS' : 'Spend'}
                                </Button>
                            ))}
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        <table className="w-full text-sm">
                            <thead className="border-b bg-muted/50">
                                <tr>
                                    <th className="px-4 py-3 text-left font-medium">Toko</th>
                                    <th className="px-4 py-3 font-medium text-right">Spend</th>
                                    <th className="px-4 py-3 font-medium text-right">Omzet bersih</th>
                                    <th className="px-4 py-3 font-medium text-right">ROAS Real</th>
                                    <th className="px-4 py-3 font-medium text-right">Profit bersih</th>
                                    <th className="px-4 py-3 text-left font-medium">Rekomendasi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {stores.map((store) => (
                                    <tr key={store.store_id}>
                                        <td className="px-4 py-3 font-medium">{store.store_name}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(store.spend)}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(store.net_gmv)}</td>
                                        <td className="px-4 py-3 text-right font-semibold">
                                            {formatPercent(store.roas_real, 1).replace('%', 'x')}
                                        </td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(store.net_profit)}</td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    store.recommendation === 'Cut Loss'
                                                        ? 'destructive'
                                                        : store.recommendation.startsWith('Scale Up')
                                                          ? 'default'
                                                          : 'outline'
                                                }
                                            >
                                                {store.recommendation}
                                            </Badge>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>

                <div className="flex gap-2">
                    <Button asChild>
                        <Link href="/iklan/input">Input spend hari ini</Link>
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href="/iklan/input?tab=csv">Impor CSV spend</Link>
                    </Button>
                </div>
            </div>
        </AppLayout>
    );
}
