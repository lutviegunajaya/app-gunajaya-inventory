import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Label } from '@/components/ui/label';
import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { CheckCircle2, Download } from 'lucide-react';

interface HandoverLogRow {
    id: number;
    time_wib: string;
    pickup_session: string;
    courier_name: string;
    order_no: string;
    store_name: string;
    tracking_no: string;
    marketplace_status: string;
    user_name: string;
    method: 'scan' | 'manual_type' | 'manual_force';
    manual_reason: string | null;
    cancelled_at: string | null;
    canceller_name: string | null;
    cancel_reason: string | null;
    can_cancel: boolean;
}

interface PageProps {
    logs: {
        data: HandoverLogRow[];
        current_page: number;
        last_page: number;
        total: number;
    };
    summary: {
        handed_over_count: number;
        manual_count: number;
        cancelled_count: number;
    };
    filters: {
        date: string;
        courier_id: number | null;
        session: string | null;
        user_id: number | null;
        method: string | null;
        search: string;
    };
    couriers: Array<{ id: number; official_name: string }>;
    staff: Array<{ id: number; name: string }>;
    flash?: { success?: string };
    errors?: Record<string, string>;
    [key: string]: unknown;
}

export default function HandoverHistoryIndex({
    logs,
    summary,
    filters,
    couriers,
    staff,
}: PageProps) {
    const { flash, errors } = usePage<PageProps>().props;
    const [selectedRow, setSelectedRow] = useState<HandoverLogRow | null>(null);
    const [cancelReason, setCancelReason] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const applyFilter = (patch: Partial<PageProps['filters']>) => {
        router.get(
            '/laporan/riwayat-serah-terima',
            {
                ...filters,
                ...patch,
            },
            { preserveState: true, replace: true },
        );
    };

    const handleCancelSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!selectedRow || !cancelReason.trim() || submitting) return;
        setSubmitting(true);
        router.post(
            `/laporan/riwayat-serah-terima/${selectedRow.id}/batalkan`,
            { reason: cancelReason.trim() },
            {
                onSuccess: () => {
                    setSelectedRow(null);
                    setCancelReason('');
                },
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const exportUrl = `/laporan/riwayat-serah-terima/ekspor?date=${encodeURIComponent(filters.date)}&courier_id=${filters.courier_id ?? ''}&session=${filters.session ?? ''}&user_id=${filters.user_id ?? ''}&method=${filters.method ?? ''}`;

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { title: 'Laporan', href: '/laporan/riwayat-serah-terima' },
                { title: 'Riwayat Serah Terima', href: '/laporan/riwayat-serah-terima' },
            ]}
        >
            <Head title="Riwayat Serah Terima" />

            <div className="space-y-4 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900">Riwayat Serah Terima</h1>
                        <p className="text-sm text-slate-500">
                            Semua penandaan Diterima Kurir. Hanya admin yang dapat membatalkan.
                        </p>
                    </div>
                    <Button variant="outline" asChild>
                        <a href={exportUrl}>
                            <Download className="mr-2 h-4 w-4" />
                            Ekspor CSV
                        </a>
                    </Button>
                </div>

                {flash?.success && (
                    <div className="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                        <CheckCircle2 className="h-4 w-4 shrink-0" />
                        <span>{flash.success}</span>
                    </div>
                )}

                {errors?.cancel && (
                    <ErrorState
                        title="Gagal membatalkan serah terima"
                        description={errors.cancel}
                        onRetry={() => router.reload()}
                    />
                )}

                {/* Filter Bar */}
                <div className="flex flex-wrap items-center gap-2">
                    <Input
                        type="date"
                        value={filters.date}
                        onChange={(e) => applyFilter({ date: e.target.value })}
                        className="w-40 bg-white"
                    />
                    <select
                        value={filters.courier_id ?? ''}
                        onChange={(e) => applyFilter({ courier_id: e.target.value ? Number(e.target.value) : null })}
                        className="h-9 rounded-md border border-slate-200 bg-white px-3 text-sm"
                    >
                        <option value="">Kurir: semua</option>
                        {couriers.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.official_name}
                            </option>
                        ))}
                    </select>
                    <select
                        value={filters.session ?? ''}
                        onChange={(e) => applyFilter({ session: e.target.value || null })}
                        className="h-9 rounded-md border border-slate-200 bg-white px-3 text-sm"
                    >
                        <option value="">Sesi: semua</option>
                        <option value="12:00">12.00</option>
                        <option value="16:00">16.00</option>
                    </select>
                    <select
                        value={filters.user_id ?? ''}
                        onChange={(e) => applyFilter({ user_id: e.target.value ? Number(e.target.value) : null })}
                        className="h-9 rounded-md border border-slate-200 bg-white px-3 text-sm"
                    >
                        <option value="">Petugas: semua</option>
                        {staff.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name}
                            </option>
                        ))}
                    </select>
                    <select
                        value={filters.method ?? ''}
                        onChange={(e) => applyFilter({ method: e.target.value || null })}
                        className="h-9 rounded-md border border-slate-200 bg-white px-3 text-sm"
                    >
                        <option value="">Cara: semua</option>
                        <option value="scan">Scan</option>
                        <option value="manual_type">Ketik</option>
                        <option value="manual_force">Manual</option>
                    </select>
                    <Input
                        value={filters.search}
                        onChange={(e) => applyFilter({ search: e.target.value })}
                        placeholder="Cari no. pesanan atau resi"
                        className="min-w-[220px] flex-1 bg-white"
                    />
                </div>

                {/* 3 Kartu Ringkasan */}
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div className="rounded-xl border border-slate-200 bg-white p-4">
                        <div className="text-2xl font-bold text-slate-900">{summary.handed_over_count}</div>
                        <div className="text-xs text-slate-500">diserahkan hari ini</div>
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-white p-4">
                        <div className="text-2xl font-bold text-slate-900">{summary.manual_count}</div>
                        <div className="text-xs text-slate-500">cara Manual (perlu dicek)</div>
                    </div>
                    <div className="rounded-xl border border-slate-200 bg-white p-4">
                        <div className="text-2xl font-bold text-slate-900">{summary.cancelled_count}</div>
                        <div className="text-xs text-slate-500">dibatalkan admin</div>
                    </div>
                </div>

                {/* Tabel & Panel Pembatalan */}
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
                    <div className={`${selectedRow ? 'lg:col-span-2' : 'lg:col-span-3'} rounded-xl border border-slate-200 bg-white`}>
                        {logs.data.length === 0 ? (
                            <div className="p-6">
                                <EmptyState
                                    title="Belum ada riwayat serah terima"
                                    description="Tidak ada catatan serah terima kurir untuk tanggal dan filter yang dipilih."
                                />
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead className="border-b border-slate-100 bg-slate-50/70 text-xs font-medium text-slate-500">
                                        <tr>
                                            <th className="px-3 py-2.5">Jam</th>
                                            <th className="px-3 py-2.5">Sesi</th>
                                            <th className="px-3 py-2.5">Kurir</th>
                                            <th className="px-3 py-2.5">No. pesanan</th>
                                            <th className="px-3 py-2.5">Resi</th>
                                            <th className="px-3 py-2.5">Petugas</th>
                                            <th className="px-3 py-2.5">Cara</th>
                                            <th className="px-3 py-2.5">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {logs.data.map((row) => {
                                            const isCancelled = row.cancelled_at !== null;
                                            const isManual = row.method === 'manual_force';
                                            const isSelected = selectedRow?.id === row.id;
                                            return (
                                                <tr
                                                    key={row.id}
                                                    onClick={() => {
                                                        if (row.can_cancel) {
                                                            setSelectedRow(row);
                                                            setCancelReason('');
                                                        }
                                                    }}
                                                    className={`${
                                                        row.can_cancel ? 'cursor-pointer' : ''
                                                    } ${
                                                        isSelected
                                                            ? 'bg-blue-50/80'
                                                            : isCancelled
                                                              ? 'bg-rose-50/70'
                                                              : isManual
                                                                ? 'bg-amber-50/60'
                                                                : 'hover:bg-slate-50'
                                                    }`}
                                                >
                                                    <td className="px-3 py-2.5 font-mono text-xs">{row.time_wib}</td>
                                                    <td className="px-3 py-2.5 font-mono text-xs">{row.pickup_session}</td>
                                                    <td className="px-3 py-2.5">{row.courier_name}</td>
                                                    <td className="px-3 py-2.5 font-mono font-medium">{row.order_no}</td>
                                                    <td className="px-3 py-2.5 font-mono text-xs">{row.tracking_no}</td>
                                                    <td className="px-3 py-2.5">{row.user_name}</td>
                                                    <td className="px-3 py-2.5">
                                                        <div>
                                                            {row.method === 'scan'
                                                                ? 'Scan'
                                                                : row.method === 'manual_type'
                                                                  ? 'Ketik'
                                                                  : 'Manual'}
                                                        </div>
                                                        {row.manual_reason && (
                                                            <div className="text-[11px] text-slate-500">
                                                                {row.manual_reason}
                                                            </div>
                                                        )}
                                                    </td>
                                                    <td className="px-3 py-2.5">
                                                        {isCancelled ? (
                                                            <div>
                                                                <Badge className="bg-rose-100 text-rose-700 hover:bg-rose-100">
                                                                    Dibatalkan admin
                                                                </Badge>
                                                                <div className="mt-0.5 text-[11px] text-rose-700">
                                                                    {row.canceller_name} · {row.cancelled_at} · {row.cancel_reason}
                                                                </div>
                                                            </div>
                                                        ) : (
                                                            <Badge className="bg-emerald-100 text-emerald-700 hover:bg-emerald-100">
                                                                Diserahkan
                                                            </Badge>
                                                        )}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>

                    {selectedRow && (
                        <div className="space-y-4">
                            <form
                                onSubmit={handleCancelSubmit}
                                className="rounded-xl border border-slate-200 bg-white p-4 space-y-3"
                            >
                                <div>
                                    <h3 className="font-semibold text-slate-900">Batalkan serah terima</h3>
                                    <p className="text-xs text-slate-500">
                                        {selectedRow.order_no} · {selectedRow.store_name} · {selectedRow.courier_name} · sesi{' '}
                                        {selectedRow.pickup_session} · {selectedRow.user_name}
                                    </p>
                                </div>

                                <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                                    <div className="font-semibold">Efek pembatalan</div>
                                    <p className="mt-1">
                                        Stok fisik dan stok dipesan dikembalikan · status gudang kembali Proses Packing ·
                                        status pesanan kembali Sedang Diproses · tercatat di audit log.
                                    </p>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="cancel-reason">Alasan (wajib)</Label>
                                    <textarea
                                        id="cancel-reason"
                                        value={cancelReason}
                                        onChange={(e) => setCancelReason(e.target.value)}
                                        placeholder="Paket tertinggal, belum dibawa kurir"
                                        rows={2}
                                        required
                                        className="w-full rounded-md border border-slate-200 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
                                    />
                                </div>

                                <div className="flex items-center gap-2">
                                    <Button
                                        type="submit"
                                        disabled={!cancelReason.trim() || submitting}
                                        className="bg-rose-700 hover:bg-rose-800 text-white"
                                    >
                                        Batalkan serah terima
                                    </Button>
                                    <Button type="button" variant="outline" onClick={() => setSelectedRow(null)}>
                                        Tutup
                                    </Button>
                                </div>
                            </form>

                            <div className="rounded-xl border border-slate-200 bg-white p-4 text-xs text-slate-600">
                                <div className="font-semibold text-slate-900">Syarat</div>
                                <p className="mt-1">
                                    Tidak bisa dibatalkan jika pesanan sudah Pesanan Selesai atau Retur; koreksi lewat
                                    Koreksi Order. Petugas gudang dan CS tidak melihat tombol ini.
                                </p>
                            </div>
                        </div>
                    )}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
