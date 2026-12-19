import { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import AuthenticatedLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { Camera, CheckCircle2, Keyboard, PackageCheck, Trash2, X, AlertTriangle, XCircle } from 'lucide-react';
import axios from 'axios';

interface CourierSummary {
    id: number;
    official_name: string;
    pickup_sessions: string[];
    nearest_session: string;
    ready_before_minutes: number;
    handed_over_count: number;
    pending_packed_count: number;
    total_count: number;
}

interface PendingOrder {
    id: number;
    order_no: string;
    store_name: string;
    courier_id: number;
    courier_name: string;
    tracking_no: string | null;
    warehouse_status: string;
    packed_at: string | null;
}

type ScanStatus =
    | 'ready'
    | 'not_packed'
    | 'wrong_courier'
    | 'already_handed_over'
    | 'no_tracking'
    | 'cancelled'
    | 'not_found';

interface ScannedRow {
    key: string;
    order_id: number | null;
    order_no: string;
    store_name: string;
    courier_name: string;
    tracking_no: string | null;
    current_status_label: string;
    status: ScanStatus;
    message: string;
    method: 'scan' | 'manual_type' | 'manual_force';
    checked: boolean;
}

interface PageProps {
    couriers: CourierSummary[];
    activeCourierId: number | null;
    activeSession: string;
    pendingPackedOrders: PendingOrder[];
    serverTimeWib: string;
    flash?: { success?: string };
    errors?: Record<string, string>;
    [key: string]: unknown;
}

function playBeep(type: 'success' | 'warning' | 'error') {
    try {
        const AudioCtx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
        if (!AudioCtx) return;
        const ctx = new AudioCtx();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.type = type === 'success' ? 'sine' : 'square';
        osc.frequency.value = type === 'success' ? 880 : type === 'warning' ? 520 : 280;
        gain.gain.setValueAtTime(0.08, ctx.currentTime);
        osc.start();
        osc.stop(ctx.currentTime + (type === 'success' ? 0.12 : 0.22));
    } catch {
        // Abaikan jika browser memblokir AudioContext
    }
}

export default function HandoverIndex({
    couriers,
    activeCourierId,
    activeSession,
    pendingPackedOrders,
}: PageProps) {
    const { flash, errors } = usePage<PageProps>().props;
    const scanInputRef = useRef<HTMLInputElement>(null);

    const [scanQuery, setScanQuery] = useState('');
    const [scanning, setScanning] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [scannedRows, setScannedRows] = useState<ScannedRow[]>([]);
    const [lastFeedback, setLastFeedback] = useState<{
        type: 'success' | 'warning' | 'error';
        title: string;
        detail: string;
    } | null>(null);
    const [networkError, setNetworkError] = useState<string | null>(null);

    // Modal Tandai Manual (cadangan jika barcode rusak)
    const [manualModalOpen, setManualModalOpen] = useState(false);
    const [manualSelectedIds, setManualSelectedIds] = useState<number[]>([]);
    const [manualReason, setManualReason] = useState('');

    // Hitung mundur sesi aktif (WIB)
    const [countdownText, setCountdownText] = useState('00:00:00');

    const activeCourier = useMemo(
        () => couriers.find((c) => c.id === activeCourierId) ?? couriers[0] ?? null,
        [couriers, activeCourierId],
    );

    useEffect(() => {
        const updateCountdown = () => {
            const now = new Date();
            const wibNow = new Date(now.toLocaleString('en-US', { timeZone: 'Asia/Jakarta' }));
            const [hh, mm] = activeSession.split(':').map(Number);
            const target = new Date(wibNow);
            target.setHours(hh || 16, mm || 0, 0, 0);
            let diffSec = Math.floor((target.getTime() - wibNow.getTime()) / 1000);
            if (diffSec < 0) diffSec = 0;
            const h = String(Math.floor(diffSec / 3600)).padStart(2, '0');
            const m = String(Math.floor((diffSec % 3600) / 60)).padStart(2, '0');
            const s = String(diffSec % 60).padStart(2, '0');
            setCountdownText(`${h}:${m}:${s}`);
        };
        updateCountdown();
        const timer = setInterval(updateCountdown, 1000);
        return () => clearInterval(timer);
    }, [activeSession]);

    useEffect(() => {
        if (!manualModalOpen) {
            scanInputRef.current?.focus();
        }
    }, [manualModalOpen, scannedRows.length]);

    const handleSelectCourier = (courier: CourierSummary) => {
        router.get(
            '/gudang/serah-terima',
            { courier_id: courier.id, session: courier.nearest_session },
            { preserveState: false },
        );
    };

    const handleScanSubmit = async (e: React.FormEvent, method: 'scan' | 'manual_type' = 'scan') => {
        e.preventDefault();
        const trimmed = scanQuery.trim();
        if (!trimmed || scanning) return;

        setScanning(true);
        setNetworkError(null);
        try {
            const { data } = await axios.post('/gudang/serah-terima/validasi-scan', {
                query: trimmed,
                courier_id: activeCourier?.id ?? null,
                session: activeSession,
            });

            const order = data.order;
            const status: ScanStatus = data.status;

            // Cek duplikat di daftar scan
            if (order && scannedRows.some((r) => r.order_id === order.id)) {
                playBeep('warning');
                setLastFeedback({
                    type: 'warning',
                    title: `${order.order_no} · Duplikat`,
                    detail: 'Pesanan sudah ada di daftar scan sesi ini (tidak digandakan).',
                });
                setScanQuery('');
                return;
            }

            if (status === 'not_found') {
                playBeep('error');
                setLastFeedback({
                    type: 'error',
                    title: trimmed,
                    detail: data.message,
                });
                setScanQuery('');
                return;
            }

            const statusLabel =
                order.warehouse_status === 'proses_packing'
                    ? `Proses Packing${order.packed_at ? ` · selesai ${order.packed_at}` : ''}`
                    : order.warehouse_status === 'menunggu_packing'
                      ? 'Menunggu Packing'
                      : 'Diterima Kurir';

            const newRow: ScannedRow = {
                key: `${order.id}-${Date.now()}`,
                order_id: order.id,
                order_no: order.order_no,
                store_name: order.store_name,
                courier_name: order.courier_name,
                tracking_no: order.tracking_no,
                current_status_label: statusLabel,
                status,
                message: data.message,
                method,
                checked: status === 'ready',
            };

            setScannedRows((prev) => [newRow, ...prev]);

            if (status === 'ready') {
                playBeep('success');
                setLastFeedback({
                    type: 'success',
                    title: `${order.order_no} · ${order.store_name} · ${order.courier_name}`,
                    detail: 'Masuk daftar · suara + kilat hijau · scan berikutnya otomatis siap',
                });
            } else if (status === 'wrong_courier' || status === 'not_packed') {
                playBeep('warning');
                setLastFeedback({
                    type: 'warning',
                    title: `${order.order_no} · ${order.store_name}`,
                    detail: data.message,
                });
            } else {
                playBeep('error');
                setLastFeedback({
                    type: 'error',
                    title: `${order.order_no} · ${order.store_name}`,
                    detail: data.message,
                });
            }

            setScanQuery('');
        } catch {
            setNetworkError('Gagal memvalidasi nomor pesanan/resi. Periksa koneksi lalu coba lagi.');
        } finally {
            setScanning(false);
            scanInputRef.current?.focus();
        }
    };

    const readyRows = useMemo(() => scannedRows.filter((r) => r.status === 'ready'), [scannedRows]);
    const warningCount = useMemo(
        () => scannedRows.filter((r) => r.status === 'not_packed' || r.status === 'wrong_courier').length,
        [scannedRows],
    );
    const rejectedCount = useMemo(
        () => scannedRows.filter((r) => ['already_handed_over', 'no_tracking', 'cancelled'].includes(r.status)).length,
        [scannedRows],
    );
    const selectedOrderIds = useMemo(
        () => scannedRows.filter((r) => r.status === 'ready' && r.checked && r.order_id !== null).map((r) => r.order_id as number),
        [scannedRows],
    );

    const toggleRowCheck = (key: string) => {
        setScannedRows((prev) =>
            prev.map((r) => (r.key === key && r.status === 'ready' ? { ...r, checked: !r.checked } : r)),
        );
    };

    const toggleAllReady = (checked: boolean) => {
        setScannedRows((prev) => prev.map((r) => (r.status === 'ready' ? { ...r, checked } : r)));
    };

    const removeRow = (key: string) => {
        setScannedRows((prev) => prev.filter((r) => r.key !== key));
    };

    const handleBulkSubmit = () => {
        if (!activeCourier || selectedOrderIds.length === 0 || submitting) return;
        setSubmitting(true);
        router.post(
            '/gudang/serah-terima',
            {
                order_ids: selectedOrderIds,
                courier_id: activeCourier.id,
                pickup_session: activeSession,
                method: 'scan',
            },
            {
                onSuccess: () => {
                    setScannedRows((prev) => prev.filter((r) => !selectedOrderIds.includes(r.order_id ?? -1)));
                    setLastFeedback(null);
                },
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const handleManualForceSubmit = () => {
        if (!activeCourier || manualSelectedIds.length === 0 || !manualReason.trim() || submitting) return;
        setSubmitting(true);
        router.post(
            '/gudang/serah-terima',
            {
                order_ids: manualSelectedIds,
                courier_id: activeCourier.id,
                pickup_session: activeSession,
                method: 'manual_force',
                manual_reason: manualReason.trim(),
            },
            {
                onSuccess: () => {
                    setManualModalOpen(false);
                    setManualSelectedIds([]);
                    setManualReason('');
                },
                onFinish: () => setSubmitting(false),
            },
        );
    };

    return (
        <AuthenticatedLayout breadcrumbs={[{ title: 'Gudang', href: '/gudang/antrean' }, { title: 'Serah Terima', href: '/gudang/serah-terima' }]}>
            <Head title="Serah Terima Kurir" />

            <div className="space-y-4 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-slate-900">Serah Terima Kurir</h1>
                        <p className="text-sm text-slate-500">
                            Scan nomor pesanan di label setelah paket selesai dipacking, lalu tandai semua sekaligus Diterima Kurir.
                        </p>
                    </div>
                    <Badge variant="secondary" className="bg-emerald-50 text-emerald-700 border-emerald-200">
                        Mode: kumpulkan lalu bulk
                    </Badge>
                </div>

                {flash?.success && (
                    <div className="flex items-center gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                        <CheckCircle2 className="h-4 w-4 shrink-0" />
                        <span>{flash.success}</span>
                    </div>
                )}

                {errors?.handover && (
                    <ErrorState
                        title="Gagal memproses serah terima"
                        description={errors.handover}
                        onRetry={() => router.reload()}
                    />
                )}

                {networkError && (
                    <ErrorState
                        title="Koneksi bermasalah"
                        description={networkError}
                        onRetry={() => setNetworkError(null)}
                    />
                )}

                {/* Kartu Kurir & Hitung Mundur */}
                {couriers.length === 0 ? (
                    <EmptyState
                        title="Belum ada kurir aktif"
                        description="Admin perlu menambahkan atau mengaktifkan kurir di Pengaturan Kurir & Alias."
                    />
                ) : (
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {couriers.map((courier) => {
                            const isActive = courier.id === activeCourier?.id;
                            const isComplete = courier.total_count > 0 && courier.handed_over_count >= courier.total_count;
                            return (
                                <button
                                    key={courier.id}
                                    type="button"
                                    onClick={() => handleSelectCourier(courier)}
                                    className={`rounded-xl border p-4 text-left transition ${
                                        isActive
                                            ? 'border-blue-600 bg-blue-50/40 ring-1 ring-blue-600'
                                            : 'border-slate-200 bg-white hover:border-slate-300'
                                    }`}
                                >
                                    <div className="text-xs font-medium text-slate-500">
                                        {courier.official_name} · sesi {courier.nearest_session.replace(':', '.')}
                                    </div>
                                    <div className="mt-1 text-2xl font-bold text-slate-900">
                                        {courier.handed_over_count} / {courier.total_count}
                                    </div>
                                    <div className="mt-1 flex items-center gap-2 text-xs text-slate-500">
                                        <span>sudah diserahkan</span>
                                        {isComplete && (
                                            <Badge className="bg-emerald-100 text-emerald-700 hover:bg-emerald-100">
                                                Lengkap
                                            </Badge>
                                        )}
                                    </div>
                                </button>
                            );
                        })}

                        <div className="rounded-xl border border-amber-200 bg-amber-50 p-4">
                            <div className="text-xs font-medium text-amber-800">
                                Hitung mundur sesi {activeCourier?.official_name ?? '-'}
                            </div>
                            <div className="mt-1 font-mono text-2xl font-bold text-amber-950">{countdownText}</div>
                            <div className="mt-1 text-xs text-amber-700">
                                paket belum packing 1 jam sebelum sesi: kuning
                            </div>
                        </div>
                    </div>
                )}

                {/* Bar Input Scan */}
                <form onSubmit={(e) => handleScanSubmit(e, 'scan')} className="flex flex-wrap items-center gap-2">
                    <div className="relative flex-1 min-w-[260px]">
                        <Input
                            ref={scanInputRef}
                            value={scanQuery}
                            onChange={(e) => setScanQuery(e.target.value)}
                            placeholder="Scan nomor pesanan (atau resi) lalu Enter · kolom selalu aktif, scanner USB/Bluetooth mengetik"
                            className="h-11 border-slate-300 bg-white pr-24 font-mono text-sm"
                            autoFocus
                        />
                        {scanning && (
                            <span className="absolute right-3 top-1/2 -translate-y-1/2 text-xs text-slate-400">
                                Memeriksa...
                            </span>
                        )}
                    </div>
                    <Button type="button" asChild className="h-11 bg-blue-600 hover:bg-blue-700">
                        <Link href={`/gudang/serah-terima/hp?courier_id=${activeCourier?.id ?? ''}&session=${activeSession}`}>
                            <Camera className="mr-2 h-4 w-4" />
                            Kamera HP (beruntun)
                        </Link>
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        className="h-11"
                        onClick={() => setManualModalOpen(true)}
                    >
                        <Keyboard className="mr-2 h-4 w-4" />
                        Ketik manual
                    </Button>
                </form>

                {/* Banner Feedback Scan Terakhir */}
                {lastFeedback && (
                    <div
                        className={`flex items-center justify-between rounded-lg border px-4 py-2.5 text-sm ${
                            lastFeedback.type === 'success'
                                ? 'border-emerald-300 bg-emerald-50 text-emerald-900'
                                : lastFeedback.type === 'warning'
                                  ? 'border-amber-300 bg-amber-50 text-amber-900'
                                  : 'border-rose-300 bg-rose-50 text-rose-900'
                        }`}
                    >
                        <div className="flex items-center gap-2 font-medium">
                            {lastFeedback.type === 'success' && <CheckCircle2 className="h-4 w-4 text-emerald-600" />}
                            {lastFeedback.type === 'warning' && <AlertTriangle className="h-4 w-4 text-amber-600" />}
                            {lastFeedback.type === 'error' && <XCircle className="h-4 w-4 text-rose-600" />}
                            <span>{lastFeedback.title}</span>
                        </div>
                        <span className="text-xs opacity-90">{lastFeedback.detail}</span>
                    </div>
                )}

                {/* Tabel Daftar Scan Sesi Ini */}
                <div className="rounded-xl border border-slate-200 bg-white">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-4 py-3">
                        <div className="flex items-center gap-2">
                            <h2 className="font-semibold text-slate-900">
                                Daftar scan sesi ini ({scannedRows.length})
                            </h2>
                            <Badge className="bg-emerald-100 text-emerald-700 hover:bg-emerald-100">
                                Siap {readyRows.length}
                            </Badge>
                            {warningCount > 0 && (
                                <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100">
                                    Perlu dicek {warningCount}
                                </Badge>
                            )}
                            {rejectedCount > 0 && (
                                <Badge className="bg-rose-100 text-rose-700 hover:bg-rose-100">
                                    Ditolak {rejectedCount}
                                </Badge>
                            )}
                        </div>
                        <span className="text-xs text-slate-400">
                            Pesanan yang sama discan dua kali: tidak ganda, hanya bunyi peringatan
                        </span>
                    </div>

                    {scannedRows.length === 0 ? (
                        <div className="p-6">
                            <EmptyState
                                title="Belum ada paket yang discan"
                                description="Arahkan scanner barcode ke nomor pesanan atau resi pada label paket, atau gunakan tombol Ketik manual."
                            />
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-slate-100 bg-slate-50/70 text-xs font-medium text-slate-500">
                                    <tr>
                                        <th className="w-10 px-4 py-2.5">
                                            <Checkbox
                                                checked={readyRows.length > 0 && selectedOrderIds.length === readyRows.length}
                                                onCheckedChange={(v) => toggleAllReady(Boolean(v))}
                                            />
                                        </th>
                                        <th className="px-3 py-2.5">No. pesanan</th>
                                        <th className="px-3 py-2.5">Toko</th>
                                        <th className="px-3 py-2.5">Kurir</th>
                                        <th className="px-3 py-2.5">Resi</th>
                                        <th className="px-3 py-2.5">Status saat ini</th>
                                        <th className="px-3 py-2.5">Hasil cek</th>
                                        <th className="w-10 px-3 py-2.5"></th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {scannedRows.map((row) => {
                                        const isWarning = row.status === 'not_packed' || row.status === 'wrong_courier';
                                        const isRejected = ['already_handed_over', 'no_tracking', 'cancelled'].includes(row.status);
                                        return (
                                            <tr
                                                key={row.key}
                                                className={
                                                    isWarning
                                                        ? 'bg-amber-50/60'
                                                        : isRejected
                                                          ? 'bg-rose-50/60'
                                                          : 'hover:bg-slate-50/60'
                                                }
                                            >
                                                <td className="px-4 py-2.5">
                                                    <Checkbox
                                                        disabled={row.status !== 'ready'}
                                                        checked={row.checked}
                                                        onCheckedChange={() => toggleRowCheck(row.key)}
                                                    />
                                                </td>
                                                <td className="px-3 py-2.5 font-mono font-medium text-slate-900">
                                                    {row.order_no}
                                                </td>
                                                <td className="px-3 py-2.5 text-slate-700">{row.store_name}</td>
                                                <td className="px-3 py-2.5 text-slate-700">{row.courier_name}</td>
                                                <td className="px-3 py-2.5 font-mono text-xs text-slate-600">
                                                    {row.tracking_no ?? '-'}
                                                </td>
                                                <td className="px-3 py-2.5 text-slate-600">{row.current_status_label}</td>
                                                <td className="px-3 py-2.5">
                                                    {row.status === 'ready' && (
                                                        <Badge className="bg-emerald-100 text-emerald-700 hover:bg-emerald-100">
                                                            {row.message}
                                                        </Badge>
                                                    )}
                                                    {isWarning && (
                                                        <Badge className="bg-amber-100 text-amber-800 hover:bg-amber-100">
                                                            {row.message}
                                                        </Badge>
                                                    )}
                                                    {isRejected && (
                                                        <Badge className="bg-rose-100 text-rose-700 hover:bg-rose-100">
                                                            {row.message}
                                                        </Badge>
                                                    )}
                                                </td>
                                                <td className="px-3 py-2.5 text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() => removeRow(row.key)}
                                                        className="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600"
                                                        title="Hapus baris"
                                                    >
                                                        <X className="h-4 w-4" />
                                                    </button>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}

                    <div className="border-t border-slate-100 px-4 py-2.5 text-xs text-slate-500">
                        Hanya baris Siap diserahkan yang bisa dicentang. Paket tanpa resi atau belum selesai packing ditolak dari bulk.
                        Belum ter-scan ({pendingPackedOrders.length} paket Proses Packing) tersedia di tombol Ketik manual. Setelah konfirmasi hanya admin yang dapat membatalkan.
                    </div>
                </div>

                {/* Footer Aksi Massal */}
                <div className="flex flex-wrap items-center justify-between gap-4 rounded-xl bg-slate-900 px-5 py-4 text-white">
                    <div>
                        <div className="font-semibold">
                            {selectedOrderIds.length} paket terpilih · {activeCourier?.official_name ?? '-'} sesi{' '}
                            {activeSession.replace(':', '.')}
                        </div>
                        <div className="text-xs text-slate-300">
                            Stok fisik berkurang · pesanan otomatis Sedang Dikirim · dicatat per petugas dan sesi
                        </div>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            disabled={selectedOrderIds.length === 0 || submitting}
                            onClick={handleBulkSubmit}
                            className="bg-blue-600 hover:bg-blue-500 text-white"
                        >
                            <PackageCheck className="mr-2 h-4 w-4" />
                            Tandai Diterima Kurir ({selectedOrderIds.length})
                        </Button>
                        <Button
                            type="button"
                            variant="secondary"
                            disabled={scannedRows.length === 0}
                            onClick={() => {
                                setScannedRows([]);
                                setLastFeedback(null);
                            }}
                        >
                            <Trash2 className="mr-2 h-4 w-4" />
                            Kosongkan daftar
                        </Button>
                    </div>
                </div>
            </div>

            {/* Modal Cadangan: Ketik / Tandai Manual */}
            <Dialog open={manualModalOpen} onOpenChange={setManualModalOpen}>
                <DialogContent className="max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Tandai Manual Serah Terima ({activeCourier?.official_name})</DialogTitle>
                        <DialogDescription>
                            Cadangan bila barcode rusak atau scanner bermasalah. Penandaan manual wajib menyertakan alasan dan tercatat di laporan admin.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="space-y-4">
                        <div className="max-h-60 overflow-y-auto rounded-lg border border-slate-200">
                            {pendingPackedOrders.length === 0 ? (
                                <div className="p-4 text-center text-sm text-slate-500">
                                    Tidak ada paket Proses Packing untuk kurir ini.
                                </div>
                            ) : (
                                <table className="w-full text-left text-sm">
                                    <thead className="bg-slate-50 text-xs text-slate-500">
                                        <tr>
                                            <th className="w-10 px-3 py-2"></th>
                                            <th className="px-3 py-2">No. Pesanan</th>
                                            <th className="px-3 py-2">Toko</th>
                                            <th className="px-3 py-2">Resi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {pendingPackedOrders.map((o) => {
                                            const checked = manualSelectedIds.includes(o.id);
                                            return (
                                                <tr key={o.id} className="hover:bg-slate-50">
                                                    <td className="px-3 py-2">
                                                        <Checkbox
                                                            checked={checked}
                                                            disabled={!o.tracking_no}
                                                            onCheckedChange={(v) => {
                                                                setManualSelectedIds((prev) =>
                                                                    v ? [...prev, o.id] : prev.filter((id) => id !== o.id),
                                                                );
                                                            }}
                                                        />
                                                    </td>
                                                    <td className="px-3 py-2 font-mono">{o.order_no}</td>
                                                    <td className="px-3 py-2">{o.store_name}</td>
                                                    <td className="px-3 py-2 font-mono text-xs">
                                                        {o.tracking_no ?? <span className="text-rose-600">Tanpa resi</span>}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="manual-reason">Alasan Tandai Manual (wajib)</Label>
                            <textarea
                                id="manual-reason"
                                value={manualReason}
                                onChange={(e) => setManualReason(e.target.value)}
                                placeholder="Contoh: Barcode label rusak / tidak terbaca kamera"
                                rows={2}
                                className="w-full rounded-md border border-slate-200 px-3 py-2 text-sm focus:border-blue-500 focus:outline-none"
                            />
                        </div>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={() => setManualModalOpen(false)}>
                            Batal
                        </Button>
                        <Button
                            type="button"
                            disabled={manualSelectedIds.length === 0 || !manualReason.trim() || submitting}
                            onClick={handleManualForceSubmit}
                            className="bg-blue-600 hover:bg-blue-700"
                        >
                            Tandai Diterima Kurir ({manualSelectedIds.length})
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
