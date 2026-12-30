import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import { formatDateWIB, formatRupiah } from '@/utils/format';
import { Head, router } from '@inertiajs/react';
import { CheckCircle2, Download, FileSpreadsheet, Upload } from 'lucide-react';
import { type ChangeEvent, useEffect, useState } from 'react';

interface StoreOption {
    id: number;
    name: string;
    platform: string;
    sync_mode?: string;
}

interface BulkImportHistory {
    id: number;
    filename: string;
    store_name: string;
    user_name: string;
    total_rows: number;
    success_count: number;
    failed_count: number;
    has_error_file: boolean;
    created_at: string;
}

interface PreviewRow {
    row_number: number;
    no_pesanan: string;
    sku: string;
    qty: number | string;
    harga_jual: number | string;
    nama_penerima: string;
    kurir: string;
    is_valid: boolean;
    error: string | null;
}

interface PreviewResult {
    preview_token: string;
    filename: string;
    store_id: number;
    store_name: string;
    total_rows: number;
    valid_rows: number;
    failed_rows: number;
    valid_orders_count: number;
    failed_orders_count: number;
    rows: PreviewRow[];
}

interface BulkOrderProps {
    stores: StoreOption[];
    imports: BulkImportHistory[];
    is_admin?: boolean;
}

function getCsrfToken(): string {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export default function BulkOrder({ stores, imports, is_admin = false }: BulkOrderProps) {
    const [selectedStoreId, setSelectedStoreId] = useState<number>(
        stores.length > 0 ? stores[0].id : 0,
    );
    const [autoFillSuggested, setAutoFillSuggested] = useState(false);
    const [adminOverride, setAdminOverride] = useState(false);
    const [overrideReason, setOverrideReason] = useState('');
    const [uploading, setUploading] = useState(false);
    const [confirming, setConfirming] = useState(false);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);
    const [successMessage, setSuccessMessage] = useState<string | null>(null);
    const [preview, setPreview] = useState<PreviewResult | null>(null);
    const [lastImportId, setLastImportId] = useState<number | null>(null);

    const activeStore = stores.find((s) => s.id === selectedStoreId) ?? stores[0] ?? null;
    const isApiActive = activeStore?.sync_mode === 'api_active';
    const isUploadLocked = isApiActive && (!is_admin || !adminOverride || overrideReason.trim() === '');

    // Poll queue status briefly after confirming import
    useEffect(() => {
        if (!lastImportId) {
            return;
        }
        const timer = setInterval(async () => {
            try {
                const res = await fetch(`/order/bulk/${lastImportId}/status`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) {
                    return;
                }
                const status = await res.json();
                if (status.success_count + status.failed_count >= status.total_rows) {
                    clearInterval(timer);
                    setLastImportId(null);
                    setSuccessMessage(
                        `Impor selesai: ${status.success_count} baris berhasil, ${status.failed_count} baris gagal.`,
                    );
                    router.reload({ only: ['imports'] });
                }
            } catch {
                // ignore polling error
            }
        }, 1500);

        return () => clearInterval(timer);
    }, [lastImportId]);

    const handleFileChange = async (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file || !selectedStoreId) {
            return;
        }

        setUploading(true);
        setErrorMessage(null);
        setSuccessMessage(null);

        const formData = new FormData();
        formData.append('store_id', String(selectedStoreId));
        formData.append('file', file);
        formData.append('auto_fill_suggested_price', autoFillSuggested ? '1' : '0');
        if (adminOverride) {
            formData.append('admin_override', '1');
            formData.append('override_reason', overrideReason.trim());
        }

        try {
            const res = await fetch('/order/bulk/pratinjau', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                },
                body: formData,
            });

            const json = await res.json();
            if (!res.ok) {
                const firstErr =
                    json.errors?.file?.[0] ??
                    json.errors?.store_id?.[0] ??
                    json.message ??
                    'File tidak dapat dibaca.';
                setErrorMessage(firstErr);
                setPreview(null);
            } else {
                setPreview(json);
            }
        } catch {
            setErrorMessage('Gagal mengunggah file. Periksa koneksi internet Anda.');
            setPreview(null);
        } finally {
            setUploading(false);
            e.target.value = '';
        }
    };

    const handleConfirmImport = async () => {
        if (!preview || preview.valid_rows === 0) {
            return;
        }

        setConfirming(true);
        setErrorMessage(null);

        try {
            const res = await fetch('/order/bulk/konfirmasi', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': getCsrfToken(),
                },
                body: JSON.stringify({
                    preview_token: preview.preview_token,
                    admin_override: adminOverride,
                    override_reason: overrideReason.trim() || null,
                }),
            });

            const json = await res.json();
            if (!res.ok) {
                setErrorMessage(json.message ?? 'Gagal memproses impor.');
            } else {
                setPreview(null);
                setLastImportId(json.bulk_import_id);
                setSuccessMessage(
                    'Impor sedang diproses di antrean latar belakang. Riwayat akan diperbarui otomatis.',
                );
                router.reload({ only: ['imports'] });
            }
        } catch {
            setErrorMessage('Gagal mengirim konfirmasi impor.');
        } finally {
            setConfirming(false);
        }
    };

    if (stores.length === 0) {
        return (
            <AppLayout>
                <Head title="Bulk Order" />
                <div className="p-6">
                    <EmptyState
                        variant="orders"
                        title="Belum ada toko yang ditugaskan"
                        description="Anda belum memiliki toko aktif untuk melakukan impor bulk order."
                    />
                </div>
            </AppLayout>
        );
    }

    return (
        <AppLayout>
            <Head title="Bulk Order" />

            <div className="space-y-5 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Bulk Order</h1>
                    <p className="text-sm text-muted-foreground">
                        Satu impor hanya satu toko. Satu baris satu item; baris dengan no. pesanan
                        sama digabung jadi satu order utuh.
                    </p>
                </div>

                {successMessage && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-900">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                        <AlertTitle>Informasi Impor</AlertTitle>
                        <AlertDescription>{successMessage}</AlertDescription>
                    </Alert>
                )}

                {errorMessage && (
                    <ErrorState
                        pattern="import_failed"
                        title="File impor bermasalah"
                        message={errorMessage}
                    />
                )}

                {isApiActive && (
                    <Alert className="border-amber-300 bg-amber-50 text-amber-900">
                        <AlertTitle>Mode API Aktif — Impor CSV/XLSX Dikunci</AlertTitle>
                        <AlertDescription className="space-y-2 text-xs">
                            <p>
                                Toko <strong>{activeStore?.name}</strong> sedang dalam mode API
                                Aktif. Unggah CSV/XLSX oleh CS dinonaktifkan untuk mencegah duplikasi
                                order.
                            </p>
                            {is_admin && (
                                <div className="space-y-2 rounded border border-amber-300/70 bg-white/70 p-2.5">
                                    <label className="flex cursor-pointer items-center gap-2 font-medium">
                                        <input
                                            type="checkbox"
                                            checked={adminOverride}
                                            onChange={(e) => setAdminOverride(e.target.checked)}
                                        />
                                        Override Admin (Darurat)
                                    </label>
                                    {adminOverride && (
                                        <input
                                            type="text"
                                            value={overrideReason}
                                            onChange={(e) => setOverrideReason(e.target.value)}
                                            placeholder="Alasan wajib override Admin (dicatat ke Audit Log)..."
                                            className="w-full rounded border border-input bg-white px-2.5 py-1.5 text-xs text-foreground"
                                        />
                                    )}
                                </div>
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                {/* 4 Top Cards */}
                <div className="grid gap-4 md:grid-cols-4">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm">1 · Pilih toko</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            <p className="text-xs text-muted-foreground">
                                Hanya toko yang Anda kelola. Satu impor satu toko.
                            </p>
                            <Select
                                value={String(selectedStoreId)}
                                onValueChange={(val) => {
                                    setSelectedStoreId(Number(val));
                                    setPreview(null);
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Pilih toko" />
                                </SelectTrigger>
                                <SelectContent>
                                    {stores.map((store) => (
                                        <SelectItem key={store.id} value={String(store.id)}>
                                            {store.name} ·{' '}
                                            {store.platform === 'tiktok_shop'
                                                ? 'TikTok Shop'
                                                : store.platform === 'shopee'
                                                  ? 'Shopee'
                                                  : store.platform}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm">2 · Unduh template</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            <p className="text-xs text-muted-foreground">
                                .csv atau .xlsx, maks 2.000 baris, titik koma dikenali otomatis.
                                Tanpa kolom toko.
                            </p>
                            <div className="flex flex-wrap gap-2">
                                <Button asChild variant="outline" size="sm">
                                    <a href="/order/bulk/template?format=csv">
                                        <Download className="mr-1.5 h-3.5 w-3.5" />
                                        Template CSV
                                    </a>
                                </Button>
                                <Button asChild variant="outline" size="sm">
                                    <a href="/order/bulk/template?format=xlsx">
                                        <FileSpreadsheet className="mr-1.5 h-3.5 w-3.5" />
                                        XLSX
                                    </a>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm">3 · Unggah file</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            <label className="flex cursor-pointer flex-col items-center justify-center rounded-md border border-dashed border-border bg-muted/20 px-3 py-4 text-center text-xs hover:bg-muted/40">
                                <Upload className="mb-1 h-4 w-4 text-muted-foreground" />
                                <span className="font-medium">
                                    {uploading
                                        ? 'Memvalidasi file...'
                                        : 'Pilih file .csv atau .xlsx'}
                                </span>
                                {preview && (
                                    <Badge variant="secondary" className="mt-1.5">
                                        {preview.filename} · {preview.total_rows} baris
                                    </Badge>
                                )}
                                <input
                                    type="file"
                                    accept=".csv,.xlsx"
                                    className="hidden"
                                    onChange={handleFileChange}
                                    disabled={uploading || isUploadLocked}
                                />
                            </label>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm">Opsi</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="flex items-start space-x-2">
                                <Checkbox
                                    id="auto_fill_suggested"
                                    checked={autoFillSuggested}
                                    onCheckedChange={(checked) =>
                                        setAutoFillSuggested(Boolean(checked))
                                    }
                                />
                                <Label
                                    htmlFor="auto_fill_suggested"
                                    className="cursor-pointer text-xs leading-relaxed font-normal"
                                >
                                    Isi otomatis harga_jual kosong dengan harga saran
                                </Label>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Preview Summary & Table */}
                {preview ? (
                    <>
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Card>
                                <CardContent className="pt-5">
                                    <div className="text-2xl font-bold">{preview.total_rows}</div>
                                    <p className="text-xs text-muted-foreground">
                                        baris dibaca · toko {preview.store_name}
                                    </p>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="pt-5">
                                    <div className="text-2xl font-bold text-emerald-600">
                                        {preview.valid_rows}
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        baris valid ({preview.valid_orders_count} order)
                                    </p>
                                </CardContent>
                            </Card>
                            <Card>
                                <CardContent className="pt-5">
                                    <div className="text-2xl font-bold text-red-600">
                                        {preview.failed_rows}
                                    </div>
                                    <p className="text-xs text-muted-foreground">
                                        baris bermasalah ({preview.failed_orders_count} order)
                                    </p>
                                </CardContent>
                            </Card>
                        </div>

                        <Card>
                            <CardContent className="p-0">
                                <div className="max-h-96 overflow-auto">
                                    <table className="w-full text-sm">
                                        <thead className="sticky top-0 bg-muted/70 text-left text-xs font-medium text-muted-foreground">
                                            <tr>
                                                <th className="px-3 py-2">Baris</th>
                                                <th className="px-3 py-2">No. pesanan</th>
                                                <th className="px-3 py-2">SKU</th>
                                                <th className="px-3 py-2 text-right">Qty</th>
                                                <th className="px-3 py-2 text-right">Harga</th>
                                                <th className="px-3 py-2">Hasil</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {preview.rows.map((row) => (
                                                <tr
                                                    key={row.row_number}
                                                    className={
                                                        row.is_valid
                                                            ? ''
                                                            : 'bg-red-50/80 text-red-900'
                                                    }
                                                >
                                                    <td className="px-3 py-2 font-mono text-xs">
                                                        {row.row_number}
                                                    </td>
                                                    <td className="px-3 py-2 font-mono text-xs">
                                                        {row.no_pesanan || '-'}
                                                    </td>
                                                    <td className="px-3 py-2 font-mono text-xs">
                                                        {row.sku || '-'}
                                                    </td>
                                                    <td className="px-3 py-2 text-right font-mono">
                                                        {row.qty}
                                                    </td>
                                                    <td className="px-3 py-2 text-right">
                                                        {typeof row.harga_jual === 'number'
                                                            ? formatRupiah(row.harga_jual)
                                                            : row.harga_jual || '-'}
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        {row.is_valid ? (
                                                            <Badge className="bg-emerald-100 text-emerald-800 hover:bg-emerald-100">
                                                                Valid
                                                            </Badge>
                                                        ) : (
                                                            <span className="text-xs font-medium text-red-600">
                                                                {row.error}
                                                            </span>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button
                                type="button"
                                disabled={confirming || preview.valid_rows === 0}
                                onClick={handleConfirmImport}
                            >
                                {confirming
                                    ? 'Memproses...'
                                    : `Impor ${preview.valid_rows} baris valid ke ${activeStore?.name ?? ''}`}
                            </Button>

                            {preview.failed_rows > 0 && (
                                <Button asChild type="button" variant="outline">
                                    <a
                                        href={`/order/bulk/pratinjau-gagal?token=${encodeURIComponent(preview.preview_token)}`}
                                    >
                                        <Download className="mr-1.5 h-4 w-4" />
                                        Unduh baris gagal + alasan
                                    </a>
                                </Button>
                            )}

                            <span className="text-xs text-muted-foreground">
                                Order utuh: satu baris gagal, seluruh order tidak diimpor.
                            </span>
                        </div>
                    </>
                ) : (
                    <EmptyState
                        variant="default"
                        icon={FileSpreadsheet}
                        title="Belum ada file yang dipratinjau"
                        description="Pilih toko, unduh template jika perlu, lalu unggah file .csv atau .xlsx untuk melihat pratinjau validasi."
                    />
                )}

                {/* Riwayat Impor */}
                <Card>
                    <CardHeader className="pb-2">
                        <CardTitle className="text-sm">Riwayat impor terakhir</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {imports.length === 0 ? (
                            <p className="text-xs text-muted-foreground">
                                Belum ada riwayat impor bulk order.
                            </p>
                        ) : (
                            <div className="space-y-2 text-xs">
                                {imports.map((imp) => (
                                    <div
                                        key={imp.id}
                                        className="flex flex-wrap items-center justify-between gap-2 border-b pb-2 last:border-b-0"
                                    >
                                        <div>
                                            <span className="font-medium">{imp.user_name}</span> ·{' '}
                                            {formatDateWIB(imp.created_at)} · {imp.store_name} ·{' '}
                                            <span className="text-emerald-700">
                                                {imp.success_count} berhasil
                                            </span>
                                            ,{' '}
                                            <span className="text-red-600">
                                                {imp.failed_count} gagal
                                            </span>{' '}
                                            ({imp.filename})
                                        </div>
                                        {imp.has_error_file && (
                                            <Button asChild size="sm" variant="ghost" className="h-7">
                                                <a href={`/order/bulk/${imp.id}/baris-gagal`}>
                                                    Unduh gagal
                                                </a>
                                            </Button>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
