import { Head, router } from '@inertiajs/react';
import { FileSpreadsheet, Upload, Download, Save, CheckCircle2, AlertTriangle, Clock, XCircle } from 'lucide-react';
import React, { useRef, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';

const formatNumber = (value: number): string =>
    new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.round(value));

interface ReconciliationItem {
    order_id: number | null;
    order_no: string;
    store_label: string;
    total_sales: number | null;
    estimated_payout: number | null;
    reported_payout: number;
    diff: number;
    status: 'cocok' | 'selisih' | 'ditahan_retur' | 'tidak_ada_di_aplikasi';
}

interface ReconciliationSummary {
    total_rows: number;
    matched_count: number;
    mismatch_count: number;
    held_return_count: number;
    missing_in_app_count: number;
    total_sales: number;
    total_estimated_payout: number;
    total_reported_payout: number;
    total_diff: number;
}

interface ReconciliationResult {
    platform: 'shopee' | 'tiktok_shop';
    filename: string;
    summary: ReconciliationSummary;
    items: ReconciliationItem[];
}

interface HistoryItem {
    id: number;
    platform: string;
    filename: string;
    total_rows: number;
    matched_count: number;
    mismatch_count: number;
    held_return_count: number;
    missing_in_app_count: number;
    total_diff: number;
    user_name: string;
    created_at: string;
}

interface EscrowOrderItem {
    id: number;
    no_pesanan: string;
    store_name: string;
    total_jual: number;
    estimated_payout: number;
    escrow_payout_actual: number;
    escrow_diff_amount: number;
    escrow_reconciled_at: string;
}

interface Props {
    history: HistoryItem[];
    escrow_orders?: EscrowOrderItem[];
}

function getStatusBadge(status: ReconciliationItem['status']) {
    switch (status) {
        case 'cocok':
            return (
                <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                    Cocok
                </Badge>
            );
        case 'selisih':
            return (
                <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100">
                    Selisih
                </Badge>
            );
        case 'ditahan_retur':
            return (
                <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100">
                    Ditahan (Retur)
                </Badge>
            );
        case 'tidak_ada_di_aplikasi':
            return (
                <Badge className="bg-rose-100 text-rose-800 hover:bg-rose-100">
                    Tidak ada di aplikasi
                </Badge>
            );
    }
}

function getRowClass(status: ReconciliationItem['status']): string {
    switch (status) {
        case 'selisih':
        case 'ditahan_retur':
            return 'bg-amber-50/70';
        case 'tidak_ada_di_aplikasi':
            return 'bg-rose-50/70';
        default:
            return '';
    }
}

function formatSignedNumber(value: number): string {
    if (value > 0) return `+${formatNumber(value)}`;
    if (value < 0) return `-${formatNumber(Math.abs(value))}`;
    return '0';
}

export default function Reconciliation({ history, escrow_orders = [] }: Props) {
    const [platform, setPlatform] = useState<'shopee' | 'tiktok_shop'>('shopee');
    const [loading, setLoading] = useState(false);
    const [saving, setSaving] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const [result, setResult] = useState<ReconciliationResult | null>(null);
    const fileInputRef = useRef<HTMLInputElement | null>(null);

    const handleFileChange = async (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file) return;

        setLoading(true);
        setErrorMessage(null);

        const formData = new FormData();
        formData.append('platform', platform);
        formData.append('file', file);

        try {
            const csrfToken =
                document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
            const res = await fetch('/rekonsiliasi/unggah', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    Accept: 'application/json',
                },
                body: formData,
            });

            if (!res.ok) {
                const errData = await res.json().catch(() => ({}));
                throw new Error(
                    errData.message || 'Gagal memproses berkas laporan penghasilan.'
                );
            }

            const data: ReconciliationResult = await res.json();
            if (data.items.length === 0) {
                setErrorMessage(
                    'Berkas tidak memiliki baris pesanan yang valid. Pastikan kolom No. Pesanan dan Penghasilan Bersih tersedia.'
                );
                setResult(null);
            } else {
                setResult(data);
            }
        } catch (err) {
            setErrorMessage(
                err instanceof Error
                    ? err.message
                    : 'Terjadi kesalahan saat mengunggah berkas.'
            );
            setResult(null);
        } finally {
            setLoading(false);
            if (fileInputRef.current) {
                fileInputRef.current.value = '';
            }
        }
    };

    const handleSave = () => {
        if (!result) return;
        setSaving(true);
        router.post(
            '/rekonsiliasi/simpan',
            {
                platform: result.platform,
                filename: result.filename,
                summary: result.summary as unknown as Record<string, never>,
                items: result.items as unknown as never[],
            },
            {
                preserveScroll: true,
                onFinish: () => setSaving(false),
            }
        );
    };

    const handleExportMismatch = async () => {
        if (!result) return;
        const csrfToken =
            document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
        const res = await fetch('/rekonsiliasi/ekspor', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ items: result.items }),
        });
        if (!res.ok) return;
        const blob = await res.blob();
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `selisih-rekonsiliasi-${result.platform}.csv`;
        a.click();
        window.URL.revokeObjectURL(url);
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Rekonsiliasi Pencairan Dana', href: '/rekonsiliasi' },
            ]}
        >
            <Head title="Rekonsiliasi Pencairan Dana" />

            <div className="mx-auto max-w-7xl space-y-5 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900">
                            Rekonsiliasi Pencairan Dana
                        </h1>
                        <p className="mt-1 text-sm text-slate-600">
                            Cocokkan estimasi penghasilan di aplikasi dengan dana yang benar-benar cair dari marketplace.
                        </p>
                    </div>
                    <Badge variant="outline" className="border-sky-200 bg-sky-50 text-sky-700">
                        Fase 2
                    </Badge>
                </div>

                {/* Upload Box */}
                <div className="flex flex-col gap-4 rounded-xl border-2 border-dashed border-slate-300 bg-slate-50/60 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <p className="text-sm font-semibold text-slate-900">
                            Unggah laporan penghasilan marketplace
                        </p>
                        <p className="text-xs text-slate-600">
                            Unduh dari Seller Center Shopee atau TikTok Shop, lalu unggah berkas CSV atau XLSX. Contoh: laporan Shopee 7 sampai 13 Des 2026.
                        </p>
                    </div>
                    <div className="flex shrink-0 items-center gap-2">
                        <span className="text-xs font-medium text-slate-600">Platform</span>
                        <Select
                            value={platform}
                            onValueChange={(v) => setPlatform(v as 'shopee' | 'tiktok_shop')}
                        >
                            <SelectTrigger className="w-36 bg-background">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="shopee">Shopee</SelectItem>
                                <SelectItem value="tiktok_shop">TikTok Shop</SelectItem>
                            </SelectContent>
                        </Select>
                        <input
                            ref={fileInputRef}
                            type="file"
                            accept=".csv,.xlsx,.xls"
                            className="hidden"
                            onChange={handleFileChange}
                        />
                        <Button
                            type="button"
                            disabled={loading}
                            onClick={() => fileInputRef.current?.click()}
                        >
                            <Upload className="mr-2 h-4 w-4" />
                            {loading ? 'Memproses...' : 'Pilih berkas'}
                        </Button>
                    </div>
                </div>

                {/* Error State (Layar 49) */}
                {errorMessage && (
                    <ErrorState
                        title="Gagal Memproses Laporan"
                        message={errorMessage}
                        onRetry={() => fileInputRef.current?.click()}
                    />
                )}

                {/* Empty State (Layar 48) */}
                {!result && !errorMessage && (
                    <EmptyState
                        icon={FileSpreadsheet}
                        title="Belum ada laporan yang direkonsiliasi"
                        description="Pilih platform lalu unggah berkas CSV/XLSX dari Seller Center untuk mencocokkan estimasi penghasilan dengan dana cair."
                    />
                )}

                {/* Result Section */}
                {result && (
                    <>
                        {/* 6 Summary Cards */}
                        <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                            <Card>
                                <CardContent className="p-4">
                                    <p className="text-xs text-slate-500">Baris laporan</p>
                                    <p className="mt-1 text-2xl font-bold text-slate-900">
                                        {formatNumber(result.summary.total_rows)}
                                    </p>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="p-4">
                                    <p className="text-xs text-slate-500">Cocok</p>
                                    <p className="mt-1 flex items-center gap-1.5 text-2xl font-bold text-emerald-600">
                                        <CheckCircle2 className="h-5 w-5" />
                                        {formatNumber(result.summary.matched_count)}
                                    </p>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="p-4">
                                    <p className="text-xs text-slate-500">Selisih</p>
                                    <p className="mt-1 flex items-center gap-1.5 text-2xl font-bold text-amber-600">
                                        <AlertTriangle className="h-5 w-5" />
                                        {formatNumber(result.summary.mismatch_count)}
                                    </p>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="p-4">
                                    <p className="text-xs text-slate-500">Ditahan (retur)</p>
                                    <p className="mt-1 flex items-center gap-1.5 text-2xl font-bold text-amber-600">
                                        <Clock className="h-5 w-5" />
                                        {formatNumber(result.summary.held_return_count)}
                                    </p>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="p-4">
                                    <p className="text-xs text-slate-500">Tidak ada di aplikasi</p>
                                    <p className="mt-1 flex items-center gap-1.5 text-2xl font-bold text-rose-600">
                                        <XCircle className="h-5 w-5" />
                                        {formatNumber(result.summary.missing_in_app_count)}
                                    </p>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="p-4">
                                    <p className="text-xs text-slate-500">
                                        Estimasi {formatNumber(result.summary.total_estimated_payout)} · Cair{' '}
                                        {formatNumber(result.summary.total_reported_payout)}
                                    </p>
                                    <p
                                        className={`mt-1 text-xl font-bold ${
                                            result.summary.total_diff < 0
                                                ? 'text-rose-600'
                                                : result.summary.total_diff > 0
                                                  ? 'text-emerald-600'
                                                  : 'text-slate-900'
                                        }`}
                                    >
                                        Selisih {formatSignedNumber(result.summary.total_diff)}
                                    </p>
                                </CardContent>
                            </Card>
                        </div>

                        {/* Table */}
                        <Card>
                            <CardContent className="p-0">
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-sm">
                                        <thead className="border-b bg-slate-50 text-xs font-medium text-slate-600">
                                            <tr>
                                                <th className="px-4 py-3">No. order</th>
                                                <th className="px-4 py-3">Toko</th>
                                                <th className="px-4 py-3 text-right">Total jual</th>
                                                <th className="px-4 py-3 text-right">Estimasi cair</th>
                                                <th className="px-4 py-3 text-right">Cair di laporan</th>
                                                <th className="px-4 py-3 text-right">Selisih</th>
                                                <th className="px-4 py-3">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-200">
                                            {result.items.map((item, idx) => (
                                                <tr
                                                    key={`${item.order_no}-${idx}`}
                                                    className={getRowClass(item.status)}
                                                >
                                                    <td className="px-4 py-3 font-mono text-xs font-medium text-slate-900">
                                                        {item.order_no}
                                                    </td>
                                                    <td className="px-4 py-3 text-slate-700">
                                                        {item.store_label}
                                                    </td>
                                                    <td className="px-4 py-3 text-right tabular-nums text-slate-700">
                                                        {item.total_sales !== null
                                                            ? formatNumber(item.total_sales)
                                                            : '-'}
                                                    </td>
                                                    <td className="px-4 py-3 text-right tabular-nums text-slate-700">
                                                        {item.estimated_payout !== null
                                                            ? formatNumber(item.estimated_payout)
                                                            : '-'}
                                                    </td>
                                                    <td className="px-4 py-3 text-right tabular-nums font-medium text-slate-900">
                                                        {formatNumber(item.reported_payout)}
                                                    </td>
                                                    <td className="px-4 py-3 text-right tabular-nums font-medium text-slate-900">
                                                        {formatSignedNumber(item.diff)}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        {getStatusBadge(item.status)}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                        <tfoot className="border-t-2 border-slate-200 bg-slate-50 font-semibold text-slate-900">
                                            <tr>
                                                <td className="px-4 py-3" colSpan={2}>
                                                    Total
                                                </td>
                                                <td className="px-4 py-3 text-right tabular-nums">
                                                    {formatNumber(result.summary.total_sales)}
                                                </td>
                                                <td className="px-4 py-3 text-right tabular-nums">
                                                    {formatNumber(result.summary.total_estimated_payout)}
                                                </td>
                                                <td className="px-4 py-3 text-right tabular-nums">
                                                    {formatNumber(result.summary.total_reported_payout)}
                                                </td>
                                                <td className="px-4 py-3 text-right tabular-nums">
                                                    {formatSignedNumber(result.summary.total_diff)}
                                                </td>
                                                <td className="px-4 py-3" />
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Bottom Info & Actions */}
                        <div className="grid gap-4 lg:grid-cols-3">
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-sm font-semibold">
                                        Cara membaca
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="text-xs leading-relaxed text-slate-600">
                                    Estimasi cair = total jual dikurangi potongan platform 22,5%. Order yang sedang proses retur ditandai Ditahan (Retur); cek lagi setelah status retur Final. Order yang ada di laporan marketplace tapi belum diinput CS ditandai Tidak ada di aplikasi, buka Penjualan untuk menambahkannya.
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle className="text-sm font-semibold">
                                        Aturan usulan
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="text-xs leading-relaxed text-slate-600">
                                    Toleransi selisih Rp500 dianggap Cocok. Hasil rekonsiliasi tidak mengubah status order secara otomatis; admin yang menandai.
                                </CardContent>
                            </Card>

                            <div className="flex items-end justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={handleExportMismatch}
                                >
                                    <Download className="mr-2 h-4 w-4" />
                                    Ekspor selisih CSV
                                </Button>
                                <Button
                                    type="button"
                                    disabled={saving}
                                    onClick={handleSave}
                                >
                                    <Save className="mr-2 h-4 w-4" />
                                    {saving ? 'Menyimpan...' : 'Simpan hasil'}
                                </Button>
                            </div>
                        </div>
                    </>
                )}

                {/* History */}
                {history.length > 0 && (
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="text-base font-semibold">
                                Riwayat Rekonsiliasi Tersimpan
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead className="border-b bg-slate-50 text-xs font-medium text-slate-600">
                                        <tr>
                                            <th className="px-4 py-2.5">Waktu (WIB)</th>
                                            <th className="px-4 py-2.5">Platform</th>
                                            <th className="px-4 py-2.5">Berkas</th>
                                            <th className="px-4 py-2.5 text-right">Baris</th>
                                            <th className="px-4 py-2.5 text-right">Cocok</th>
                                            <th className="px-4 py-2.5 text-right">Selisih</th>
                                            <th className="px-4 py-2.5 text-right">Total Selisih</th>
                                            <th className="px-4 py-2.5">Admin</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-200">
                                        {history.map((h) => (
                                            <tr key={h.id}>
                                                <td className="px-4 py-2.5 text-xs text-slate-600">
                                                    {h.created_at}
                                                </td>
                                                <td className="px-4 py-2.5 capitalize text-slate-700">
                                                    {h.platform === 'tiktok_shop' ? 'TikTok Shop' : 'Shopee'}
                                                </td>
                                                <td className="px-4 py-2.5 text-slate-800">
                                                    {h.filename}
                                                </td>
                                                <td className="px-4 py-2.5 text-right tabular-nums">
                                                    {formatNumber(h.total_rows)}
                                                </td>
                                                <td className="px-4 py-2.5 text-right tabular-nums text-emerald-600">
                                                    {formatNumber(h.matched_count)}
                                                </td>
                                                <td className="px-4 py-2.5 text-right tabular-nums text-amber-600">
                                                    {formatNumber(h.mismatch_count + h.held_return_count + h.missing_in_app_count)}
                                                </td>
                                                <td className="px-4 py-2.5 text-right tabular-nums font-medium">
                                                    {formatSignedNumber(h.total_diff)}
                                                </td>
                                                <td className="px-4 py-2.5 text-slate-600">
                                                    {h.user_name}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}
                {escrow_orders.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Rekonsiliasi Escrow Order (Pembanding Non-Destruktif)
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b bg-slate-50 text-left text-xs font-medium uppercase text-slate-500">
                                            <th className="px-4 py-2.5">No. Pesanan</th>
                                            <th className="px-4 py-2.5">Toko</th>
                                            <th className="px-4 py-2.5 text-right">Estimasi Internal</th>
                                            <th className="px-4 py-2.5 text-right">Escrow Aktual</th>
                                            <th className="px-4 py-2.5 text-right">Selisih</th>
                                            <th className="px-4 py-2.5">Direkonsiliasi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {escrow_orders.map((eo) => {
                                            const isMatched = Math.abs(eo.escrow_diff_amount) <= 500;
                                            return (
                                                <tr key={eo.id} className="hover:bg-slate-50/70">
                                                    <td className="px-4 py-2.5 font-mono text-xs text-slate-800">
                                                        {eo.no_pesanan}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-slate-700">
                                                        {eo.store_name}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right tabular-nums">
                                                        Rp{formatNumber(eo.estimated_payout)}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right tabular-nums">
                                                        Rp{formatNumber(eo.escrow_payout_actual)}
                                                    </td>
                                                    <td className="px-4 py-2.5 text-right tabular-nums">
                                                        <Badge
                                                            className={
                                                                isMatched
                                                                    ? 'bg-emerald-100 text-emerald-800 hover:bg-emerald-100'
                                                                    : 'bg-amber-100 text-amber-800 hover:bg-amber-100'
                                                            }
                                                        >
                                                            {eo.escrow_diff_amount >= 0 ? '+' : ''}
                                                            Rp{formatNumber(eo.escrow_diff_amount)}
                                                        </Badge>
                                                    </td>
                                                    <td className="px-4 py-2.5 text-xs text-slate-500">
                                                        {eo.escrow_reconciled_at}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
