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
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Download, Upload } from 'lucide-react';
import { type ChangeEvent, useState } from 'react';

interface StoreOption {
    id: number;
    name: string;
    platform: string;
}

interface HistoryRow {
    id: number;
    created_at: string;
    store_name: string;
    type_label: string;
    filename: string;
    user_name: string;
    success_count: number;
    failed_count: number;
    has_errors: boolean;
}

interface PreviewRow {
    row_number: number;
    no_pesanan: string;
    status_label: string;
    target_status: string | null;
    is_valid: boolean;
    error: string | null;
    note: string | null;
}

interface PreviewResult {
    store_id: number;
    store_name: string;
    filename: string;
    total_rows: number;
    valid_count: number;
    failed_count: number;
    preview_rows: PreviewRow[];
    valid_rows: PreviewRow[];
    failed_rows: PreviewRow[];
}

export default function BulkStatus({
    stores,
    histories,
}: {
    stores: StoreOption[];
    histories: HistoryRow[];
}) {
    const [storeId, setStoreId] = useState<string>(stores[0] ? String(stores[0].id) : '');
    const [preview, setPreview] = useState<PreviewResult | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const handleFileChange = async (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file || !storeId) return;

        setLoading(true);
        setError(null);

        const formData = new FormData();
        formData.append('store_id', storeId);
        formData.append('file', file);

        try {
            const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
            const res = await fetch('/penjualan/ubah-status-massal/pratinjau', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrf,
                    Accept: 'application/json',
                },
                body: formData,
            });
            const data = await res.json();
            if (!res.ok) {
                throw new Error(data.message || 'Gagal memproses file CSV/XLSX.');
            }
            setPreview(data);
        } catch (err: unknown) {
            setError(err instanceof Error ? err.message : 'Terjadi kesalahan saat membaca file.');
        } finally {
            setLoading(false);
            e.target.value = '';
        }
    };

    const handleConfirm = () => {
        if (!preview || preview.valid_count === 0) return;
        router.post(
            '/penjualan/ubah-status-massal/konfirmasi',
            {
                store_id: preview.store_id,
                filename: preview.filename,
                total_rows: preview.total_rows,
                valid_rows: preview.valid_rows as unknown as never[],
                failed_rows: preview.failed_rows as unknown as never[],
            },
            {
                onSuccess: () => setPreview(null),
            }
        );
    };

    return (
        <AppLayout>
            <Head title="Ubah Status Massal (CSV)" />

            <div className="space-y-5 p-4 md:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Ubah Status Massal (CSV)</h1>
                        <p className="text-sm text-muted-foreground">
                            Untuk ratusan order sekaligus. Pilih satu toko, lalu unggah file dengan kolom no_pesanan dan status.
                        </p>
                    </div>
                    <div className="flex gap-2">
                        <Button variant="outline" asChild>
                            <a href="/penjualan/ubah-status-massal/template">
                                <Download className="mr-2 h-4 w-4" />
                                Unduh template
                            </a>
                        </Button>
                        <Button variant="outline" onClick={() => router.visit('/penjualan')}>
                            <ArrowLeft className="mr-2 h-4 w-4" />
                            Kembali ke Penjualan
                        </Button>
                    </div>
                </div>

                {/* 3 Kartu Langkah */}
                <div className="grid gap-4 md:grid-cols-3">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm">1 · Pilih toko</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-2">
                            <p className="text-xs text-muted-foreground">
                                Hanya toko yang Anda kelola. Satu impor hanya satu toko.
                            </p>
                            <Select value={storeId} onValueChange={setStoreId}>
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
                        </CardContent>
                    </Card>

                    <Card className="border-dashed">
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm">2 · Seret file .csv atau .xlsx ke sini</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <label className="flex cursor-pointer flex-col items-center justify-center rounded-md border border-dashed p-4 text-center hover:bg-muted/40">
                                <Upload className="mb-1 h-5 w-5 text-muted-foreground" />
                                <span className="text-xs text-muted-foreground">
                                    {loading ? 'Memproses...' : 'Klik untuk pilih file CSV/XLSX (maks 2.000 baris)'}
                                </span>
                                <input
                                    type="file"
                                    accept=".csv,.txt,.xlsx,.xls"
                                    className="hidden"
                                    onChange={handleFileChange}
                                    disabled={loading || !storeId}
                                />
                            </label>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm">Status yang boleh diisi CS</CardTitle>
                        </CardHeader>
                        <CardContent className="text-xs text-muted-foreground">
                            Pesanan Selesai, Retur, Dibatalkan. Sedang Dikirim tidak bisa karena terisi otomatis saat gudang menandai Diterima Kurir. Dibatalkan hanya sebelum Proses Packing.
                        </CardContent>
                    </Card>
                </div>

                {error && <ErrorState title="Gagal Membaca File" message={error} />}

                {/* Pratinjau Validasi */}
                {preview && (
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div className="flex items-center gap-2">
                                <CardTitle className="text-base">
                                    3 · Pratinjau validasi · {preview.store_name}
                                </CardTitle>
                                <Badge className="bg-emerald-100 text-emerald-800">Valid {preview.valid_count}</Badge>
                                <Badge variant="destructive">Gagal {preview.failed_count}</Badge>
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="max-h-80 overflow-y-auto rounded-md border">
                                <table className="w-full text-sm">
                                    <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-2">Baris</th>
                                            <th className="px-3 py-2">No. pesanan</th>
                                            <th className="px-3 py-2">Status</th>
                                            <th className="px-3 py-2">Hasil</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {preview.preview_rows.slice(0, 100).map((row) => (
                                            <tr key={row.row_number} className={!row.is_valid ? 'bg-red-50/70' : ''}>
                                                <td className="px-3 py-2 text-xs">{row.row_number}</td>
                                                <td className="px-3 py-2 font-mono text-xs">{row.no_pesanan}</td>
                                                <td className="px-3 py-2">{row.status_label}</td>
                                                <td className="px-3 py-2 text-xs">
                                                    {row.is_valid ? (
                                                        <span className="text-emerald-700">
                                                            Valid {row.note ? `· ${row.note}` : ''}
                                                        </span>
                                                    ) : (
                                                        <span className="text-red-700">Gagal · {row.error}</span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            <div className="flex flex-wrap items-center gap-3">
                                <Button disabled={preview.valid_count === 0} onClick={handleConfirm}>
                                    Impor {preview.valid_count} baris ke {preview.store_name}
                                </Button>
                                <span className="text-xs text-muted-foreground">
                                    Setiap perubahan status tercatat di riwayat status order.
                                </span>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Riwayat Impor */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Riwayat impor</CardTitle>
                    </CardHeader>
                    <CardContent>
                        {histories.length === 0 ? (
                            <EmptyState title="Belum ada riwayat impor" description="Unggahan CSV/XLSX Anda akan muncul di sini." />
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-2">Waktu</th>
                                            <th className="px-3 py-2">Toko</th>
                                            <th className="px-3 py-2">Jenis</th>
                                            <th className="px-3 py-2">File</th>
                                            <th className="px-3 py-2">Oleh</th>
                                            <th className="px-3 py-2 text-right">Berhasil</th>
                                            <th className="px-3 py-2 text-right">Gagal</th>
                                            <th className="px-3 py-2"></th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {histories.map((h) => (
                                            <tr key={h.id}>
                                                <td className="px-3 py-2 text-xs">{h.created_at}</td>
                                                <td className="px-3 py-2">{h.store_name}</td>
                                                <td className="px-3 py-2">{h.type_label}</td>
                                                <td className="px-3 py-2 font-mono text-xs">{h.filename}</td>
                                                <td className="px-3 py-2">{h.user_name}</td>
                                                <td className="px-3 py-2 text-right">{h.success_count}</td>
                                                <td className="px-3 py-2 text-right">{h.failed_count}</td>
                                                <td className="px-3 py-2 text-right">
                                                    {h.has_errors && (
                                                        <Button size="sm" variant="outline" asChild>
                                                            <a href={`/penjualan/ubah-status-massal/${h.id}/baris-gagal`}>
                                                                Unduh gagal
                                                            </a>
                                                        </Button>
                                                    )}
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
        </AppLayout>
    );
}
