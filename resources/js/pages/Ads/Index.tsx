import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatPercent, formatRupiah } from '@/utils/format';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, FileSpreadsheet, Megaphone, Trash2 } from 'lucide-react';
import React, { useState } from 'react';

interface AdRow {
    ad_cost_id: number | null;
    store_id: number;
    store_name: string;
    platform: string;
    operator_name: string;
    spend: number;
    clicks: number;
    ad_orders: number;
    cpc: number;
    net_gmv: number;
    roas_real: number;
    net_profit: number;
    is_final: boolean;
    recommendation: string;
    is_cut_loss: boolean;
}

interface Props {
    adDate: string;
    operatorId: number | null;
    operators: { id: number; name: string }[];
    stores: { id: number; name: string; platform: string }[];
    rows: AdRow[];
    summary: {
        total_spend: number;
        total_budget_cap: number;
        total_roas: number;
        prima_roas: number;
        bep_roas: number;
    };
    alerts: string[];
}

export default function AdsIndex({ adDate, operatorId, operators, stores, rows, summary, alerts }: Props) {
    const [selectedIds, setSelectedIds] = useState<number[]>([]);
    const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const selectableIds = rows.map((r) => r.ad_cost_id).filter((id): id is number => id !== null);
    const allSelected = selectableIds.length > 0 && selectableIds.every((id) => selectedIds.includes(id));

    const toggleSelectAll = (checked: boolean) => {
        setSelectedIds(checked ? selectableIds : []);
    };

    const toggleSelect = (id: number, checked: boolean) => {
        setSelectedIds((prev) => (checked ? [...prev, id] : prev.filter((item) => item !== id)));
    };

    const form = useForm({
        store_id: stores[0]?.id ? String(stores[0].id) : '',
        ad_date: adDate,
        spend: '',
        clicks: '',
        ad_orders: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/iklan/input', { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Iklan', href: '/iklan' }]}>
            <Head title="Iklan" />
            <div className="space-y-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Iklan</h1>
                        <p className="text-sm text-muted-foreground">
                            Input harian spend, klik, pesanan iklan. Keputusan memakai ROAS Real, bukan ROAS Gross.
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        {operators.length > 0 && (
                            <Select
                                value={operatorId ? String(operatorId) : 'all'}
                                onValueChange={(v) =>
                                    router.get('/iklan', { ad_date: adDate, operator_id: v === 'all' ? undefined : v }, { preserveState: true })
                                }
                            >
                                <SelectTrigger className="w-48">
                                    <SelectValue placeholder="Operator: semua" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Operator: semua</SelectItem>
                                    {operators.map((op) => (
                                        <SelectItem key={op.id} value={String(op.id)}>
                                            {op.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}
                        <Button variant="outline" asChild>
                            <Link href="/iklan/input?tab=csv">
                                <FileSpreadsheet className="mr-2 h-4 w-4" />
                                Impor CSV spend
                            </Link>
                        </Button>
                    </div>
                </div>

                {/* Quick Input Form */}
                <Card>
                    <CardContent className="pt-6">
                        <form onSubmit={handleSubmit} className="grid grid-cols-1 gap-4 md:grid-cols-6">
                            <div>
                                <Label>Toko</Label>
                                <Select value={form.data.store_id} onValueChange={(v) => form.setData('store_id', v)}>
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih toko" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {stores.map((s) => (
                                            <SelectItem key={s.id} value={String(s.id)}>
                                                {s.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <Label>Tanggal iklan</Label>
                                <Input
                                    type="date"
                                    value={form.data.ad_date}
                                    onChange={(e) => form.setData('ad_date', e.target.value)}
                                />
                            </div>
                            <div>
                                <Label>Spend (Rp)</Label>
                                <Input
                                    type="number"
                                    min="0"
                                    placeholder="450000"
                                    value={form.data.spend}
                                    onChange={(e) => form.setData('spend', e.target.value)}
                                    required
                                />
                            </div>
                            <div>
                                <Label>Klik</Label>
                                <Input
                                    type="number"
                                    min="0"
                                    placeholder="1280"
                                    value={form.data.clicks}
                                    onChange={(e) => form.setData('clicks', e.target.value)}
                                />
                            </div>
                            <div>
                                <Label>Pesanan iklan</Label>
                                <Input
                                    type="number"
                                    min="0"
                                    placeholder="38"
                                    value={form.data.ad_orders}
                                    onChange={(e) => form.setData('ad_orders', e.target.value)}
                                />
                            </div>
                            <div className="flex items-end">
                                <Button type="submit" className="w-full" disabled={form.processing}>
                                    Simpan Spend
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {/* KPI Summary */}
                <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">Spend hari ini</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{formatRupiah(summary.total_spend)}</div>
                            <p className="text-xs text-muted-foreground">
                                pagu {formatRupiah(summary.total_budget_cap)}
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">ROAS Real total</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">{formatPercent(summary.total_roas, 1).replace('%', 'x')}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm font-medium text-muted-foreground">Target prima / BEP</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold">
                                {formatPercent(summary.prima_roas, 2).replace('%', 'x')} / {formatPercent(summary.bep_roas, 2).replace('%', 'x')}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Bulk Selection Bar */}
                {selectedIds.length > 0 && (
                    <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-slate-900 px-4 py-2.5 text-white">
                        <span className="text-sm font-semibold">{selectedIds.length} data iklan dipilih</span>
                        <Button
                            type="button"
                            size="sm"
                            variant="destructive"
                            onClick={() => setDeleteDialogOpen(true)}
                        >
                            <Trash2 className="mr-1 h-3.5 w-3.5" />
                            Hapus Terpilih ({selectedIds.length})
                        </Button>
                    </div>
                )}

                {/* Table */}
                <Card>
                    <CardContent className="p-0">
                        <table className="w-full text-sm">
                            <thead className="border-b bg-muted/50">
                                <tr>
                                    <th className="w-10 px-4 py-3 text-left">
                                        <Checkbox
                                            checked={allSelected}
                                            disabled={selectableIds.length === 0}
                                            onCheckedChange={(checked) => toggleSelectAll(Boolean(checked))}
                                            aria-label="Pilih semua biaya iklan"
                                        />
                                    </th>
                                    <th className="px-4 py-3 text-left font-medium">Toko</th>
                                    <th className="px-4 py-3 text-left font-medium">Operator</th>
                                    <th className="px-4 py-3 font-medium text-right">Spend</th>
                                    <th className="px-4 py-3 font-medium text-right">CPC</th>
                                    <th className="px-4 py-3 font-medium text-right">Omzet bersih</th>
                                    <th className="px-4 py-3 font-medium text-right">ROAS Real</th>
                                    <th className="px-4 py-3 font-medium text-right">Profit bersih</th>
                                    <th className="px-4 py-3 text-left font-medium">Data</th>
                                    <th className="px-4 py-3 text-left font-medium">Rekomendasi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {rows.length === 0 ? (
                                    <tr>
                                        <td colSpan={10} className="px-4 py-8 text-center text-muted-foreground">
                                            <Megaphone className="mx-auto mb-2 h-8 w-8 opacity-40" />
                                            Belum ada data iklan untuk tanggal ini.
                                        </td>
                                    </tr>
                                ) : (
                                    rows.map((row) => (
                                        <tr key={row.store_id} className={row.is_cut_loss ? 'bg-red-50/70' : ''}>
                                            <td className="px-4 py-3">
                                                {row.ad_cost_id !== null && (
                                                    <Checkbox
                                                        checked={selectedIds.includes(row.ad_cost_id)}
                                                        onCheckedChange={(checked) =>
                                                            toggleSelect(row.ad_cost_id!, Boolean(checked))
                                                        }
                                                        aria-label={`Pilih ${row.store_name}`}
                                                    />
                                                )}
                                            </td>
                                            <td className="px-4 py-3 font-medium">{row.store_name}</td>
                                            <td className="px-4 py-3">{row.operator_name}</td>
                                            <td className="px-4 py-3 text-right">{formatRupiah(row.spend)}</td>
                                            <td className="px-4 py-3 text-right">{formatRupiah(row.cpc)}</td>
                                            <td className="px-4 py-3 text-right">{formatRupiah(row.net_gmv)}</td>
                                            <td className="px-4 py-3 text-right font-semibold">
                                                {formatPercent(row.roas_real, 1).replace('%', 'x')}
                                            </td>
                                            <td className="px-4 py-3 text-right">{formatRupiah(row.net_profit)}</td>
                                            <td className="px-4 py-3">
                                                <Badge variant={row.is_final ? 'default' : 'secondary'}>
                                                    {row.is_final ? 'Final' : 'Sementara'}
                                                </Badge>
                                            </td>
                                            <td className="px-4 py-3">
                                                <Badge
                                                    variant={
                                                        row.recommendation === 'Cut Loss'
                                                            ? 'destructive'
                                                            : row.recommendation.startsWith('Scale Up')
                                                              ? 'default'
                                                              : 'outline'
                                                    }
                                                >
                                                    {row.recommendation}
                                                </Badge>
                                            </td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </CardContent>
                </Card>

                {alerts.length > 0 && (
                    <div className="flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                        <AlertTriangle className="h-4 w-4 shrink-0" />
                        <span>
                            <strong>Peringatan otomatis:</strong> {alerts.join(' · ')}
                        </span>
                    </div>
                )}

                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex gap-2">
                        <Button variant="outline" asChild>
                            <Link href="/iklan/laporan-mingguan">Laporan mingguan (7 hari)</Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href="/iklan/rekap-toko">Rekap Toko</Link>
                        </Button>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Operator hanya melihat toko yang ditugaskan padanya (satu toko satu operator), omzet dan profit bersih, bukan HPP per produk.
                    </p>
                </div>
            </div>

            <Dialog open={deleteDialogOpen} onOpenChange={setDeleteDialogOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Konfirmasi Hapus Biaya Iklan Terpilih</DialogTitle>
                        <DialogDescription>
                            Anda akan menghapus <strong>{selectedIds.length}</strong> data biaya iklan terpilih. Perhitungan ROAS, alokasi biaya iklan di detail pesanan, dan laporan terkait akan langsung diperbarui.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={isDeleting}
                            onClick={() => setDeleteDialogOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={isDeleting}
                            onClick={() => {
                                setIsDeleting(true);
                                router.post(
                                    '/iklan/hapus-massal',
                                    { ad_cost_ids: selectedIds },
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => {
                                            setSelectedIds([]);
                                            setDeleteDialogOpen(false);
                                        },
                                        onFinish: () => setIsDeleting(false),
                                    },
                                );
                            }}
                        >
                            {isDeleting ? 'Menghapus...' : 'Ya, Hapus'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
