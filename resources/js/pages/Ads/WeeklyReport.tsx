import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatPercent, formatRupiah } from '@/utils/format';
import { Head } from '@inertiajs/react';
import { Download } from 'lucide-react';
import React from 'react';

interface Props {
    report: {
        start_date: string;
        end_date: string;
        summary: {
            total_spend: number;
            total_gmv: number;
            total_net_gmv: number;
            total_net_profit: number;
            total_roas: number;
            prima_roas: number;
            bep_roas: number;
            ad_benchmark_pct: number;
            ad_benchmark_amount: number;
            ad_variance: number;
            return_benchmark_pct: number;
            return_benchmark_amount: number;
            total_return_loss: number;
            return_variance: number;
        };
        daily_chart: {
            date: string;
            label: string;
            net_gmv: number;
            spend: number;
            roas_real: number;
            is_final: boolean;
        }[];
        stores: {
            store_id: number;
            store_name: string;
            platform: string;
            spend: number;
            gmv: number;
            return_gmv: number;
            net_gmv: number;
            roas_real: number;
            net_profit: number;
            recommendation: string;
        }[];
    };
}

export default function WeeklyReport({ report }: Props) {
    const { summary, daily_chart, stores } = report;

    const exportCsv = () => {
        const headers = ['Toko', 'Platform', 'Spend', 'GMV', 'Omzet Retur', 'Omzet Bersih', 'ROAS Real', 'Profit Bersih', 'Rekomendasi'];
        const rows = [
            headers.join(','),
            ...stores.map((s) =>
                [`"${s.store_name}"`, s.platform, s.spend, s.gmv, s.return_gmv, s.net_gmv, s.roas_real, s.net_profit, `"${s.recommendation}"`].join(','),
            ),
        ];
        const blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `laporan-mingguan-iklan-${report.start_date}.csv`;
        a.click();
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Iklan', href: '/iklan' },
                { title: 'Laporan Mingguan Iklan', href: '/iklan/laporan-mingguan' },
            ]}
        >
            <Head title="Laporan Mingguan Iklan" />
            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Laporan Mingguan Iklan</h1>
                        <p className="text-sm text-muted-foreground">
                            {report.start_date} s.d. {report.end_date}, dihasilkan otomatis dari data iklan dan order.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button variant="outline" onClick={exportCsv}>
                            <Download className="mr-2 h-4 w-4" />
                            Unduh CSV
                        </Button>
                        <Button onClick={() => window.print()}>Unduh PDF</Button>
                    </div>
                </div>

                {/* KPI */}
                <div className="grid grid-cols-1 gap-4 md:grid-cols-6">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs text-muted-foreground">Spend iklan</CardTitle>
                        </CardHeader>
                        <CardContent className="text-lg font-bold">{formatRupiah(summary.total_spend)}</CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs text-muted-foreground">Omzet bersih</CardTitle>
                        </CardHeader>
                        <CardContent className="text-lg font-bold">{formatRupiah(summary.total_net_gmv)}</CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs text-muted-foreground">Profit bersih</CardTitle>
                        </CardHeader>
                        <CardContent className="text-lg font-bold">{formatRupiah(summary.total_net_profit)}</CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs text-muted-foreground">ROAS Real</CardTitle>
                        </CardHeader>
                        <CardContent className="text-lg font-bold">{formatPercent(summary.total_roas, 2).replace('%', 'x')}</CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs text-muted-foreground">
                                Retur vs patokan {formatPercent(summary.return_benchmark_pct, 0)}
                            </CardTitle>
                        </CardHeader>
                        <CardContent className={`text-lg font-bold ${summary.return_variance >= 0 ? 'text-green-600' : 'text-red-600'}`}>
                            {formatRupiah(summary.return_variance)}
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs text-muted-foreground">
                                Varian iklan (patokan {formatPercent(summary.ad_benchmark_pct, 0)})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className={`text-lg font-bold ${summary.ad_variance >= 0 ? 'text-green-600' : 'text-red-600'}`}>
                            {formatRupiah(summary.ad_variance)}
                        </CardContent>
                    </Card>
                </div>

                {/* Daily Bar Summary */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Omzet bersih per hari dan ROAS Real</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="grid grid-cols-7 gap-2">
                            {daily_chart.map((d) => (
                                <div
                                    key={d.date}
                                    className={`rounded-md border p-3 text-center ${d.is_final ? 'bg-blue-50/60' : 'border-dashed bg-muted/20'}`}
                                >
                                    <div className="text-xs font-medium">{d.label}</div>
                                    <div className="mt-1 text-sm font-bold">{formatRupiah(d.net_gmv)}</div>
                                    <div className="text-xs text-muted-foreground">{formatPercent(d.roas_real, 2).replace('%', 'x')}</div>
                                </div>
                            ))}
                        </div>
                    </CardContent>
                </Card>

                {/* Store Table */}
                <Card>
                    <CardContent className="p-0">
                        <table className="w-full text-sm">
                            <thead className="border-b bg-muted/50">
                                <tr>
                                    <th className="px-4 py-3 text-left font-medium">Toko</th>
                                    <th className="px-4 py-3 text-left font-medium">Platform</th>
                                    <th className="px-4 py-3 font-medium text-right">Spend</th>
                                    <th className="px-4 py-3 font-medium text-right">GMV</th>
                                    <th className="px-4 py-3 font-medium text-right">Omzet retur</th>
                                    <th className="px-4 py-3 font-medium text-right">Omzet bersih</th>
                                    <th className="px-4 py-3 font-medium text-right">ROAS Real</th>
                                    <th className="px-4 py-3 font-medium text-right">Profit bersih</th>
                                    <th className="px-4 py-3 text-left font-medium">Rekomendasi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {stores.map((s) => (
                                    <tr key={s.store_id}>
                                        <td className="px-4 py-3 font-medium">{s.store_name}</td>
                                        <td className="px-4 py-3">{s.platform}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(s.spend)}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(s.gmv)}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(s.return_gmv)}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(s.net_gmv)}</td>
                                        <td className="px-4 py-3 text-right font-semibold">{formatPercent(s.roas_real, 2).replace('%', 'x')}</td>
                                        <td className="px-4 py-3 text-right">{formatRupiah(s.net_profit)}</td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    s.recommendation === 'Cut Loss'
                                                        ? 'destructive'
                                                        : s.recommendation.startsWith('Scale Up')
                                                          ? 'default'
                                                          : 'outline'
                                                }
                                            >
                                                {s.recommendation}
                                            </Badge>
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
