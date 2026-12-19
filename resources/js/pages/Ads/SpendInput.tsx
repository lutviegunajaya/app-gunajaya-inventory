import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatPercent, formatRupiah } from '@/utils/format';
import { Head, useForm } from '@inertiajs/react';
import axios from 'axios';
import React, { useEffect, useState } from 'react';

interface Props {
    activeTab: string;
    stores: { id: number; name: string; platform: string }[];
    defaultAdDate: string;
    todayDate: string;
    history: {
        id: number;
        ad_date: string;
        input_date: string;
        spend: string;
        clicks: number;
        ad_orders: number;
        source: string;
        store: { id: number; name: string; platform: string };
        user: { id: number; name: string };
    }[];
}

interface PreviewData {
    order_count: number;
    total_gmv: number;
    spend: number;
    ad_pct: number;
    is_pure_deficit: boolean;
    sample_order: {
        order_no: string;
        total_sales: number;
        before_profit: number;
        before_margin: number;
        allocated_ad: number;
        after_profit: number;
        after_margin: number;
    } | null;
}

export default function SpendInput({ activeTab, stores, defaultAdDate, todayDate, history }: Props) {
    const [tab, setTab] = useState(activeTab || 'manual');
    const [preview, setPreview] = useState<PreviewData | null>(null);
    const [csvFile, setCsvFile] = useState<File | null>(null);
    const [csvResult, setCsvResult] = useState<{
        saved_count: number;
        failed_count: number;
        valid_rows: { row: number; toko: string; platform: string; ad_date: string; spend: number }[];
        failed_rows: { row: number; toko: string; ad_date: string; spend: unknown; reason: string }[];
    } | null>(null);
    const [uploading, setUploading] = useState(false);

    const form = useForm({
        store_id: stores[0]?.id ? String(stores[0].id) : '',
        ad_date: defaultAdDate,
        spend: '',
        clicks: '',
        ad_orders: '',
    });

    useEffect(() => {
        if (!form.data.store_id || !form.data.ad_date || !form.data.spend) {
            setPreview(null);
            return;
        }
        const timer = setTimeout(() => {
            axios
                .post('/iklan/preview', {
                    store_id: Number(form.data.store_id),
                    ad_date: form.data.ad_date,
                    spend: Number(form.data.spend),
                })
                .then((res) => setPreview(res.data))
                .catch(() => setPreview(null));
        }, 300);

        return () => clearTimeout(timer);
    }, [form.data.store_id, form.data.ad_date, form.data.spend]);

    const handleManualSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/iklan/input', { preserveScroll: true });
    };

    const handleCsvUpload = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!csvFile) return;
        setUploading(true);
        try {
            const fd = new FormData();
            fd.append('file', csvFile);
            const res = await axios.post('/iklan/impor-csv', fd, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            setCsvResult(res.data);
        } finally {
            setUploading(false);
        }
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Iklan', href: '/iklan' },
                { title: 'Input & Impor Spend', href: '/iklan/input' },
            ]}
        >
            <Head title="Iklan: Input dan Impor Spend" />
            <div className="space-y-6 p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Iklan: Input dan Impor Spend</h1>
                    <p className="text-sm text-muted-foreground">
                        Tanggal iklan dipilih (default kemarin, tidak boleh tanggal depan). Tanggal input tercatat otomatis ({todayDate}).
                    </p>
                </div>

                <div className="space-y-4">
                    <div className="flex gap-2 border-b pb-2">
                        <Button type="button" variant={tab === 'manual' ? 'default' : 'outline'} size="sm" onClick={() => setTab('manual')}>
                            Input manual
                        </Button>
                        <Button type="button" variant={tab === 'csv' ? 'default' : 'outline'} size="sm" onClick={() => setTab('csv')}>
                            Impor CSV
                        </Button>
                        <Button type="button" variant={tab === 'history' ? 'default' : 'outline'} size="sm" onClick={() => setTab('history')}>
                            Riwayat spend
                        </Button>
                    </div>

                    {tab === 'manual' && <div className="space-y-6">
                        <Card>
                            <CardContent className="pt-6">
                                <form onSubmit={handleManualSubmit} className="space-y-4">
                                    <div className="grid grid-cols-1 gap-4 md:grid-cols-6">
                                        <div className="md:col-span-2">
                                            <Label>Toko (milik Anda)</Label>
                                            <Select value={form.data.store_id} onValueChange={(v) => form.setData('store_id', v)}>
                                                <SelectTrigger>
                                                    <SelectValue placeholder="Pilih toko" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {stores.map((s) => (
                                                        <SelectItem key={s.id} value={String(s.id)}>
                                                            {s.name} · {s.platform}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                        <div>
                                            <Label>Tanggal iklan *</Label>
                                            <Input
                                                type="date"
                                                max={todayDate}
                                                value={form.data.ad_date}
                                                onChange={(e) => form.setData('ad_date', e.target.value)}
                                                required
                                            />
                                        </div>
                                        <div>
                                            <Label>Spend (Rp)</Label>
                                            <Input
                                                type="number"
                                                min="0"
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
                                                value={form.data.clicks}
                                                onChange={(e) => form.setData('clicks', e.target.value)}
                                            />
                                        </div>
                                        <div>
                                            <Label>Pesanan iklan</Label>
                                            <Input
                                                type="number"
                                                min="0"
                                                value={form.data.ad_orders}
                                                onChange={(e) => form.setData('ad_orders', e.target.value)}
                                            />
                                        </div>
                                    </div>

                                    {preview && (
                                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                            <Card className="bg-muted/30">
                                                <CardHeader className="pb-2">
                                                    <CardTitle className="text-sm">Pratinjau dampak ke order (sebelum disimpan)</CardTitle>
                                                </CardHeader>
                                                <CardContent className="space-y-1 text-sm">
                                                    <div className="flex justify-between">
                                                        <span>Order pada tanggal iklan</span>
                                                        <span className="font-semibold">{preview.order_count} order</span>
                                                    </div>
                                                    <div className="flex justify-between">
                                                        <span>Omzet toko tanggal tersebut</span>
                                                        <span className="font-semibold">{formatRupiah(preview.total_gmv)}</span>
                                                    </div>
                                                    <div className="flex justify-between">
                                                        <span>Biaya iklan per order</span>
                                                        <span className="font-semibold">
                                                            {preview.is_pure_deficit
                                                                ? 'Defisit murni (tanpa penjualan)'
                                                                : `${formatPercent(preview.ad_pct, 2)} × total jual order`}
                                                        </span>
                                                    </div>
                                                </CardContent>
                                            </Card>

                                            {preview.sample_order && (
                                                <Card className="bg-muted/30">
                                                    <CardHeader className="pb-2">
                                                        <CardTitle className="text-sm">
                                                            Contoh order {preview.sample_order.order_no} (total jual {formatRupiah(preview.sample_order.total_sales)})
                                                        </CardTitle>
                                                    </CardHeader>
                                                    <CardContent className="space-y-1 text-sm">
                                                        <div className="flex justify-between">
                                                            <span>Laba sebelum iklan</span>
                                                            <span>{formatRupiah(preview.sample_order.before_profit)}</span>
                                                        </div>
                                                        <div className="flex justify-between">
                                                            <span>Potongan biaya iklan</span>
                                                            <span className="text-red-600">−{formatRupiah(preview.sample_order.allocated_ad)}</span>
                                                        </div>
                                                        <div className="flex justify-between font-semibold">
                                                            <span>Laba order sesudah sinkron</span>
                                                            <span>{formatRupiah(preview.sample_order.after_profit)}</span>
                                                        </div>
                                                    </CardContent>
                                                </Card>
                                            )}
                                        </div>
                                    )}

                                    <div className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900">
                                        <p className="mb-1 font-semibold">Aturan tanggal iklan</p>
                                        <ol className="list-inside list-decimal space-y-0.5">
                                            <li>Spend memotong order toko tersebut pada Tanggal iklan, bukan tanggal input.</li>
                                            <li>Sebelum spend diinput, potongan biaya iklan order = Rp0 (menunggu input data iklan).</li>
                                            <li>Spend tanggal dan toko yang sama sudah ada: ditimpa, order dihitung ulang, perubahan masuk audit log.</li>
                                            <li>Tanggal iklan tanpa penjualan: spend dicatat sebagai defisit murni toko-hari.</li>
                                        </ol>
                                    </div>

                                    <Button type="submit" disabled={form.processing}>
                                        Simpan dan hitung ulang order
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>
                    </div>}

                    {tab === 'csv' && <div className="space-y-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">1. Unggah file CSV/XLSX</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={handleCsvUpload} className="space-y-4">
                                    <p className="text-xs text-muted-foreground">
                                        Kolom: tanggal_iklan, toko, platform, spend, omzet_iklan (opsional)
                                    </p>
                                    <Input
                                        type="file"
                                        accept=".csv,.txt,.xlsx"
                                        onChange={(e) => setCsvFile(e.target.files?.[0] ?? null)}
                                    />
                                    <div className="flex gap-2">
                                        <Button type="submit" disabled={!csvFile || uploading}>
                                            {uploading ? 'Memproses...' : 'Unggah & Simpan Baris Valid'}
                                        </Button>
                                        <Button type="button" variant="outline" asChild>
                                            <a href="/iklan/template-csv">Unduh templat CSV</a>
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>

                        {csvResult && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Ringkasan validasi: {csvResult.saved_count} valid · {csvResult.failed_count} gagal
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="p-0">
                                    <table className="w-full text-sm">
                                        <thead className="border-b bg-muted/50">
                                            <tr>
                                                <th className="px-4 py-3 text-left font-medium">#</th>
                                                <th className="px-4 py-3 text-left font-medium">Toko</th>
                                                <th className="px-4 py-3 text-left font-medium">Tgl iklan</th>
                                                <th className="px-4 py-3 font-medium text-right">Spend</th>
                                                <th className="px-4 py-3 text-left font-medium">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {csvResult.valid_rows.map((r) => (
                                                <tr key={`v-${r.row}`}>
                                                    <td className="px-4 py-3">{r.row}</td>
                                                    <td className="px-4 py-3">{r.toko}</td>
                                                    <td className="px-4 py-3">{r.ad_date}</td>
                                                    <td className="px-4 py-3 text-right">{formatRupiah(r.spend)}</td>
                                                    <td className="px-4 py-3">
                                                        <Badge variant="default">Valid</Badge>
                                                    </td>
                                                </tr>
                                            ))}
                                            {csvResult.failed_rows.map((r) => (
                                                <tr key={`f-${r.row}`} className="bg-red-50">
                                                    <td className="px-4 py-3">{r.row}</td>
                                                    <td className="px-4 py-3">{r.toko}</td>
                                                    <td className="px-4 py-3">{r.ad_date}</td>
                                                    <td className="px-4 py-3 text-right">{String(r.spend ?? '-')}</td>
                                                    <td className="px-4 py-3">
                                                        <Badge variant="destructive">{r.reason}</Badge>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </CardContent>
                            </Card>
                        )}
                    </div>}

                    {tab === 'history' && <div>
                        <Card>
                            <CardContent className="p-0">
                                <table className="w-full text-sm">
                                    <thead className="border-b bg-muted/50">
                                        <tr>
                                            <th className="px-4 py-3 text-left font-medium">Tgl iklan</th>
                                            <th className="px-4 py-3 text-left font-medium">Tgl input</th>
                                            <th className="px-4 py-3 text-left font-medium">Toko</th>
                                            <th className="px-4 py-3 font-medium text-right">Spend</th>
                                            <th className="px-4 py-3 font-medium text-right">Klik</th>
                                            <th className="px-4 py-3 text-left font-medium">Sumber</th>
                                            <th className="px-4 py-3 text-left font-medium">Operator</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {history.map((h) => (
                                            <tr key={h.id}>
                                                <td className="px-4 py-3">{h.ad_date}</td>
                                                <td className="px-4 py-3">{h.input_date}</td>
                                                <td className="px-4 py-3">{h.store?.name}</td>
                                                <td className="px-4 py-3 text-right">{formatRupiah(Number(h.spend))}</td>
                                                <td className="px-4 py-3 text-right">{h.clicks}</td>
                                                <td className="px-4 py-3">
                                                    <Badge variant="outline">{h.source}</Badge>
                                                </td>
                                                <td className="px-4 py-3">{h.user?.name}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>
                    </div>}
                </div>
            </div>
        </AppLayout>
    );
}
