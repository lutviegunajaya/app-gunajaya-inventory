import { useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { ArrowLeft, CheckCircle2, Flashlight, Keyboard, XCircle } from 'lucide-react';
import axios from 'axios';

interface CourierInfo {
    id: number;
    official_name: string;
    nearest_session: string;
    handed_over_count: number;
    total_count: number;
}

interface MobileScanRow {
    key: string;
    order_id: number;
    order_no: string;
    store_name: string;
    status: string;
    message: string;
}

interface PageProps {
    couriers: CourierInfo[];
    activeCourier: CourierInfo | null;
    activeSession: string;
}

export default function HandoverMobile({ activeCourier, activeSession }: PageProps) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const streamRef = useRef<MediaStream | null>(null);

    const [torchOn, setTorchOn] = useState(false);
    const [showManualInput, setShowManualInput] = useState(false);
    const [manualQuery, setManualQuery] = useState('');
    const [cameraError, setCameraError] = useState<string | null>(null);
    const [rows, setRows] = useState<MobileScanRow[]>([]);
    const [submitting, setSubmitting] = useState(false);
    const [feedback, setFeedback] = useState<{
        ok: boolean;
        title: string;
        detail: string;
    } | null>(null);

    useEffect(() => {
        let active = true;
        const startCamera = async () => {
            if (!navigator.mediaDevices?.getUserMedia) {
                setCameraError('Kamera tidak didukung di browser ini atau butuh HTTPS.');
                return;
            }
            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'environment' },
                });
                if (!active) {
                    stream.getTracks().forEach((t) => t.stop());
                    return;
                }
                streamRef.current = stream;
                if (videoRef.current) {
                    videoRef.current.srcObject = stream;
                }
            } catch {
                setCameraError('Izin kamera ditolak atau perangkat kamera tidak tersedia.');
            }
        };
        startCamera();
        return () => {
            active = false;
            streamRef.current?.getTracks().forEach((t) => t.stop());
        };
    }, []);

    const toggleTorch = async () => {
        const track = streamRef.current?.getVideoTracks()[0];
        if (!track) return;
        const next = !torchOn;
        try {
            await track.applyConstraints({
                advanced: [{ torch: next } as MediaTrackConstraintSet],
            });
            setTorchOn(next);
        } catch {
            // Perangkat tidak mendukung torch
        }
    };

    const handleValidate = async (query: string) => {
        const trimmed = query.trim();
        if (!trimmed) return;
        try {
            const { data } = await axios.post('/gudang/serah-terima/validasi-scan', {
                query: trimmed,
                courier_id: activeCourier?.id ?? null,
                session: activeSession,
            });

            if (data.status === 'not_found' || !data.order) {
                setFeedback({
                    ok: false,
                    title: trimmed,
                    detail: data.message,
                });
                return;
            }

            if (rows.some((r) => r.order_id === data.order.id)) {
                setFeedback({
                    ok: false,
                    title: `${data.order.order_no} · Duplikat`,
                    detail: 'Sudah ada di daftar scan.',
                });
                return;
            }

            setRows((prev) => [
                {
                    key: `${data.order.id}-${Date.now()}`,
                    order_id: data.order.id,
                    order_no: data.order.order_no,
                    store_name: data.order.store_name,
                    status: data.status,
                    message: data.message,
                },
                ...prev,
            ]);

            setFeedback({
                ok: data.status === 'ready',
                title: data.order.order_no,
                detail:
                    data.status === 'ready'
                        ? `${data.order.store_name} · masuk daftar (suara + kilat hijau)`
                        : `${data.order.store_name} · ${data.message}`,
            });
            setManualQuery('');
        } catch {
            setFeedback({
                ok: false,
                title: 'Gagal validasi',
                detail: 'Periksa koneksi internet.',
            });
        }
    };

    const readyIds = useMemo(
        () => rows.filter((r) => r.status === 'ready').map((r) => r.order_id),
        [rows],
    );

    const handleSubmit = () => {
        if (!activeCourier || readyIds.length === 0 || submitting) return;
        setSubmitting(true);
        router.post(
            '/gudang/serah-terima',
            {
                order_ids: readyIds,
                courier_id: activeCourier.id,
                pickup_session: activeSession,
                method: 'scan',
            },
            {
                onSuccess: () => {
                    setRows((prev) => prev.filter((r) => r.status !== 'ready'));
                    setFeedback(null);
                },
                onFinish: () => setSubmitting(false),
            },
        );
    };

    return (
        <div className="min-h-screen bg-slate-950 text-white flex flex-col">
            <Head title="Scan Serah Terima (HP)" />

            <div className="mx-auto w-full max-w-md flex-1 space-y-3 p-4">
                {/* Header */}
                <div className="flex items-center justify-between">
                    <div className="flex items-center gap-2">
                        <Link href="/gudang/serah-terima" className="rounded-lg bg-slate-800 p-2 text-slate-200">
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <h1 className="text-base font-bold">
                            Serah Terima · {activeCourier?.official_name ?? '-'} · {activeSession.replace(':', '.')}
                        </h1>
                    </div>
                </div>

                {/* 2 Kartu Ringkasan */}
                <div className="grid grid-cols-2 gap-3">
                    <div className="rounded-xl border border-slate-800 bg-slate-900 p-3">
                        <div className="text-xl font-bold">
                            {activeCourier?.handed_over_count ?? 0} / {activeCourier?.total_count ?? 0}
                        </div>
                        <div className="text-xs text-slate-400">sudah diserahkan</div>
                    </div>
                    <div className="rounded-xl border border-slate-800 bg-slate-900 p-3">
                        <div className="text-xl font-bold">{readyIds.length}</div>
                        <div className="text-xs text-slate-400">di daftar, siap</div>
                    </div>
                </div>

                {/* Area Kamera Beruntun */}
                <div className="relative overflow-hidden rounded-xl border-2 border-emerald-500/80 bg-black aspect-[16/10] flex items-center justify-center">
                    {cameraError ? (
                        <div className="px-4 text-center text-xs text-emerald-400">
                            [kamera · scan nomor pesanan beruntun]
                            <div className="mt-1 text-slate-400">{cameraError}</div>
                        </div>
                    ) : (
                        <video ref={videoRef} autoPlay playsInline muted className="h-full w-full object-cover" />
                    )}
                </div>

                {/* Feedback Terakhir */}
                {feedback && (
                    <div
                        className={`rounded-xl px-4 py-3 text-sm ${
                            feedback.ok ? 'bg-emerald-700 text-white' : 'bg-rose-800 text-white'
                        }`}
                    >
                        <div className="flex items-center gap-2 font-semibold">
                            {feedback.ok ? <CheckCircle2 className="h-4 w-4" /> : <XCircle className="h-4 w-4" />}
                            <span>{feedback.title}</span>
                        </div>
                        <div className="mt-0.5 text-xs opacity-90">{feedback.detail}</div>
                    </div>
                )}

                {/* Tombol Senter & Ketik Nomor */}
                <div className="grid grid-cols-2 gap-3">
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={toggleTorch}
                        className="bg-slate-800 text-white hover:bg-slate-700"
                    >
                        <Flashlight className="mr-2 h-4 w-4" />
                        {torchOn ? 'Senter Nyala' : 'Senter'}
                    </Button>
                    <Button
                        type="button"
                        variant="secondary"
                        onClick={() => setShowManualInput((v) => !v)}
                        className="bg-slate-800 text-white hover:bg-slate-700"
                    >
                        <Keyboard className="mr-2 h-4 w-4" />
                        Ketik nomor
                    </Button>
                </div>

                {showManualInput && (
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            handleValidate(manualQuery);
                        }}
                        className="flex gap-2"
                    >
                        <Input
                            value={manualQuery}
                            onChange={(e) => setManualQuery(e.target.value)}
                            placeholder="Ketik no. pesanan atau resi..."
                            className="border-slate-700 bg-slate-900 text-white"
                            autoFocus
                        />
                        <Button type="submit" className="bg-blue-600 hover:bg-blue-500">
                            Cek
                        </Button>
                    </form>
                )}

                {/* Daftar Scan */}
                <div className="rounded-xl border border-slate-800 bg-slate-900 p-3">
                    <div className="mb-2 text-sm font-semibold">Daftar scan ({rows.length})</div>
                    {rows.length === 0 ? (
                        <div className="py-4 text-center text-xs text-slate-400">
                            Belum ada nomor pesanan yang discan.
                        </div>
                    ) : (
                        <div className="divide-y divide-slate-800">
                            {rows.map((r) => (
                                <div key={r.key} className="flex items-center justify-between py-2 text-xs">
                                    <span className="font-mono font-medium">{r.order_no}</span>
                                    <span className="truncate px-2 text-slate-300">{r.store_name}</span>
                                    <Badge
                                        className={
                                            r.status === 'ready'
                                                ? 'bg-emerald-900 text-emerald-200'
                                                : 'bg-amber-900 text-amber-200'
                                        }
                                    >
                                        {r.status === 'ready' ? 'Siap' : r.message}
                                    </Badge>
                                </div>
                            ))}
                        </div>
                    )}
                </div>
            </div>

            {/* Tombol Bawah */}
            <div className="mx-auto w-full max-w-md p-4 pt-0">
                <Button
                    type="button"
                    disabled={readyIds.length === 0 || submitting}
                    onClick={handleSubmit}
                    className="h-12 w-full bg-blue-600 text-base font-semibold hover:bg-blue-500"
                >
                    Tandai Diterima Kurir ({readyIds.length})
                </Button>
            </div>
        </div>
    );
}
