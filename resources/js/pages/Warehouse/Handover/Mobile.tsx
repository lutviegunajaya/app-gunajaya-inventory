import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import { BarcodeDetector } from 'barcode-detector/ponyfill';
import {
    ArrowLeft,
    CheckCircle2,
    Flashlight,
    Keyboard,
    Loader2,
    RefreshCw,
    XCircle,
} from 'lucide-react';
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

const DESIRED_FORMATS = [
    'code_128',
    'code_39',
    'code_93',
    'codabar',
    'itf',
    'ean_13',
    'ean_8',
    'upc_a',
    'upc_e',
    'qr_code',
    'data_matrix',
] as const;

const SCAN_INTERVAL_MS = 220;
const SCAN_COOLDOWN_MS = 2500;

async function createBarcodeDetector(): Promise<BarcodeDetector> {
    try {
        if (typeof BarcodeDetector.getSupportedFormats === 'function') {
            const supported = await BarcodeDetector.getSupportedFormats();
            const validFormats = supported.filter((fmt) =>
                (DESIRED_FORMATS as readonly string[]).includes(fmt),
            );
            if (validFormats.length > 0) {
                return new BarcodeDetector({ formats: validFormats });
            }
        }
    } catch {
        // Fallback ke konfigurasi default ponyfill
    }
    return new BarcodeDetector();
}

async function getCameraStream(): Promise<MediaStream> {
    try {
        return await navigator.mediaDevices.getUserMedia({
            video: {
                facingMode: { ideal: 'environment' },
                width: { ideal: 1280 },
                height: { ideal: 720 },
            },
            audio: false,
        });
    } catch (err) {
        const name = err instanceof Error ? err.name : '';
        if (name === 'OverconstrainedError' || name === 'NotFoundError') {
            return navigator.mediaDevices.getUserMedia({
                video: true,
                audio: false,
            });
        }
        throw err;
    }
}

function getCameraErrorMessage(err: unknown): string {
    const name = err instanceof Error ? err.name : '';
    switch (name) {
        case 'NotAllowedError':
        case 'PermissionDeniedError':
            return 'Izin kamera ditolak (NotAllowedError). Di iPhone buka Pengaturan - Safari - Kamera - Izinkan, atau tekan ikon gembok/AA di bilah alamat lalu izinkan kamera.';
        case 'NotFoundError':
        case 'DevicesNotFoundError':
            return 'Kamera belakang tidak ditemukan (NotFoundError). Gunakan tombol Ketik nomor.';
        case 'NotReadableError':
        case 'TrackStartError':
            return 'Kamera sedang dipakai aplikasi atau tab lain (NotReadableError). Tutup lalu tekan Coba Lagi.';
        case 'SecurityError':
            return 'Akses kamera memerlukan HTTPS (SecurityError).';
        default:
            return 'Izin kamera ditolak atau perangkat kamera tidak tersedia.';
    }
}

export default function HandoverMobile({ activeCourier, activeSession }: PageProps) {
    const videoRef = useRef<HTMLVideoElement | null>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const detectTimerRef = useRef<number | null>(null);
    const flashTimerRef = useRef<number | null>(null);
    const sessionIdRef = useRef(0);
    const isValidatingRef = useRef(false);
    const lastScannedRef = useRef<{ code: string; at: number }>({ code: '', at: 0 });
    const rowsRef = useRef<MobileScanRow[]>([]);
    const audioCtxRef = useRef<AudioContext | null>(null);
    const validateRef = useRef<(query: string, fromCamera?: boolean) => Promise<void>>(
        async () => {},
    );

    const [torchOn, setTorchOn] = useState(false);
    const [torchSupported, setTorchSupported] = useState(false);
    const [scannerStatus, setScannerStatus] = useState<'loading' | 'ready' | 'error'>('loading');
    const [scanFlash, setScanFlash] = useState<'idle' | 'success' | 'warning' | 'error'>('idle');
    const [showManualInput, setShowManualInput] = useState(false);
    const [manualQuery, setManualQuery] = useState('');
    const [cameraError, setCameraError] = useState<string | null>(null);
    const [rows, setRows] = useState<MobileScanRow[]>([]);
    const [submitting, setSubmitting] = useState(false);
    const [feedback, setFeedback] = useState<{
        tone: 'success' | 'warning' | 'error';
        title: string;
        detail: string;
    } | null>(null);

    useEffect(() => {
        rowsRef.current = rows;
    }, [rows]);

    const unlockAudio = useCallback(() => {
        try {
            const AudioCtx =
                window.AudioContext ||
                (window as unknown as { webkitAudioContext: typeof AudioContext })
                    .webkitAudioContext;
            if (!AudioCtx) return;
            if (!audioCtxRef.current) {
                audioCtxRef.current = new AudioCtx();
            }
            if (audioCtxRef.current.state === 'suspended') {
                audioCtxRef.current.resume().catch(() => {});
            }
        } catch {
            // Abaikan jika browser memblokir AudioContext
        }
    }, []);

    const playFeedback = useCallback((tone: 'success' | 'warning' | 'error') => {
        try {
            const AudioCtx =
                window.AudioContext ||
                (window as unknown as { webkitAudioContext: typeof AudioContext })
                    .webkitAudioContext;
            if (AudioCtx) {
                if (!audioCtxRef.current) {
                    audioCtxRef.current = new AudioCtx();
                }
                const ctx = audioCtxRef.current;
                if (ctx.state === 'suspended') {
                    ctx.resume().catch(() => {});
                }
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.type = tone === 'success' ? 'sine' : 'square';
                osc.frequency.value = tone === 'success' ? 880 : tone === 'warning' ? 520 : 280;
                gain.gain.setValueAtTime(0.08, ctx.currentTime);
                osc.start();
                osc.stop(ctx.currentTime + (tone === 'success' ? 0.12 : 0.22));
            }
        } catch {
            // Abaikan error audio
        }

        if (typeof navigator !== 'undefined' && typeof navigator.vibrate === 'function') {
            navigator.vibrate(tone === 'success' ? 60 : [80, 50, 80]);
        }
    }, []);

    const triggerFlash = useCallback((tone: 'success' | 'warning' | 'error') => {
        if (flashTimerRef.current !== null) {
            window.clearTimeout(flashTimerRef.current);
        }
        setScanFlash(tone);
        flashTimerRef.current = window.setTimeout(() => {
            setScanFlash('idle');
            flashTimerRef.current = null;
        }, 500);
    }, []);

    const handleValidate = useCallback(
        async (query: string, fromCamera = false) => {
            const trimmed = query.trim();
            if (!trimmed || isValidatingRef.current) return;

            isValidatingRef.current = true;
            try {
                const { data } = await axios.post('/gudang/serah-terima/validasi-scan', {
                    query: trimmed,
                    courier_id: activeCourier?.id ?? null,
                    session: activeSession,
                });

                if (data.status === 'not_found' || !data.order) {
                    playFeedback('error');
                    triggerFlash('error');
                    setFeedback({
                        tone: 'error',
                        title: trimmed,
                        detail: data.message,
                    });
                    return;
                }

                if (rowsRef.current.some((r) => r.order_id === data.order.id)) {
                    playFeedback('warning');
                    triggerFlash('warning');
                    setFeedback({
                        tone: 'warning',
                        title: `${data.order.order_no} · Duplikat`,
                        detail: 'Sudah ada di daftar scan.',
                    });
                    return;
                }

                setRows((prev) => {
                    if (prev.some((r) => r.order_id === data.order.id)) {
                        return prev;
                    }
                    const next: MobileScanRow[] = [
                        {
                            key: `${data.order.id}-${Date.now()}`,
                            order_id: data.order.id,
                            order_no: data.order.order_no,
                            store_name: data.order.store_name,
                            status: data.status,
                            message: data.message,
                        },
                        ...prev,
                    ];
                    rowsRef.current = next;
                    return next;
                });

                const tone =
                    data.status === 'ready'
                        ? 'success'
                        : data.status === 'wrong_courier' || data.status === 'not_packed'
                          ? 'warning'
                          : 'error';

                playFeedback(tone);
                triggerFlash(tone);
                setFeedback({
                    tone,
                    title: data.order.order_no,
                    detail:
                        data.status === 'ready'
                            ? `${data.order.store_name} · masuk daftar (suara + kilat hijau)`
                            : `${data.order.store_name} · ${data.message}`,
                });

                if (!fromCamera) {
                    setManualQuery('');
                }
            } catch {
                playFeedback('error');
                triggerFlash('error');
                setFeedback({
                    tone: 'error',
                    title: 'Gagal validasi',
                    detail: 'Periksa koneksi internet.',
                });
            } finally {
                isValidatingRef.current = false;
            }
        },
        [activeCourier?.id, activeSession, playFeedback, triggerFlash],
    );

    useEffect(() => {
        validateRef.current = handleValidate;
    }, [handleValidate]);

    const stopCamera = useCallback(() => {
        sessionIdRef.current += 1;

        if (detectTimerRef.current !== null) {
            window.clearTimeout(detectTimerRef.current);
            detectTimerRef.current = null;
        }

        if (streamRef.current) {
            streamRef.current.getTracks().forEach((track) => track.stop());
            streamRef.current = null;
        }

        if (videoRef.current) {
            videoRef.current.srcObject = null;
        }

        setTorchOn(false);
        setTorchSupported(false);
    }, []);

    const startCamera = useCallback(async () => {
        if (
            typeof navigator === 'undefined' ||
            !navigator.mediaDevices?.getUserMedia ||
            (typeof window !== 'undefined' && !window.isSecureContext)
        ) {
            setCameraError('Kamera tidak didukung di browser ini atau butuh HTTPS.');
            setScannerStatus('error');
            return;
        }

        stopCamera();
        const currentSession = sessionIdRef.current;
        setCameraError(null);
        setScannerStatus('loading');

        try {
            const stream = await getCameraStream();
            if (sessionIdRef.current !== currentSession || !videoRef.current) {
                stream.getTracks().forEach((t) => t.stop());
                return;
            }

            streamRef.current = stream;
            const video = videoRef.current;
            video.srcObject = stream;

            try {
                await video.play();
            } catch {
                // Sebagian browser memutar lewat autoPlay setelah metadata siap
            }

            const track = stream.getVideoTracks()[0];
            if (track && typeof track.getCapabilities === 'function') {
                const caps = track.getCapabilities() as MediaTrackCapabilities & {
                    torch?: boolean;
                    focusMode?: string[];
                };
                setTorchSupported(Boolean(caps.torch));
                if (caps.focusMode?.includes('continuous')) {
                    track
                        .applyConstraints({
                            advanced: [{ focusMode: 'continuous' } as MediaTrackConstraintSet],
                        })
                        .catch(() => {});
                }
            }

            let detector: BarcodeDetector;
            try {
                detector = await createBarcodeDetector();
            } catch {
                if (sessionIdRef.current === currentSession) {
                    setScannerStatus('error');
                    setCameraError(
                        'Mesin pembaca barcode gagal dimuat. Periksa koneksi internet lalu tekan Coba Lagi atau gunakan Ketik nomor.',
                    );
                }
                return;
            }

            if (sessionIdRef.current !== currentSession || !streamRef.current) {
                return;
            }

            setScannerStatus('ready');

            const scanTick = async () => {
                if (
                    sessionIdRef.current !== currentSession ||
                    !streamRef.current ||
                    !videoRef.current
                ) {
                    return;
                }

                const activeVideo = videoRef.current;
                if (
                    !isValidatingRef.current &&
                    activeVideo.readyState >= 2 &&
                    activeVideo.videoWidth > 0
                ) {
                    try {
                        const results = await detector.detect(activeVideo);
                        if (sessionIdRef.current !== currentSession || !streamRef.current) {
                            return;
                        }
                        const hit = results.find(
                            (item) => item.rawValue && item.rawValue.trim().length > 0,
                        );
                        if (hit) {
                            const code = hit.rawValue.trim();
                            const now = Date.now();
                            const isCooldown =
                                lastScannedRef.current.code === code &&
                                now - lastScannedRef.current.at < SCAN_COOLDOWN_MS;
                            if (!isCooldown) {
                                lastScannedRef.current = { code, at: now };
                                await validateRef.current(code, true);
                            }
                        }
                    } catch {
                        // Abaikan error per frame
                    }
                }

                if (sessionIdRef.current === currentSession && streamRef.current) {
                    detectTimerRef.current = window.setTimeout(scanTick, SCAN_INTERVAL_MS);
                }
            };

            detectTimerRef.current = window.setTimeout(scanTick, SCAN_INTERVAL_MS);
        } catch (err) {
            if (sessionIdRef.current === currentSession) {
                stopCamera();
                setScannerStatus('error');
                setCameraError(getCameraErrorMessage(err));
            }
        }
    }, [stopCamera]);

    useEffect(() => {
        startCamera();
        return () => {
            stopCamera();
            if (flashTimerRef.current !== null) {
                window.clearTimeout(flashTimerRef.current);
            }
        };
    }, [startCamera, stopCamera]);

    const toggleTorch = async () => {
        unlockAudio();
        const track = streamRef.current?.getVideoTracks()[0];
        if (!track || !torchSupported) {
            setFeedback({
                tone: 'warning',
                title: 'Senter tidak tersedia',
                detail: 'Browser atau kamera perangkat ini tidak mendukung kontrol senter web.',
            });
            return;
        }
        const next = !torchOn;
        try {
            await track.applyConstraints({
                advanced: [{ torch: next } as MediaTrackConstraintSet],
            });
            setTorchOn(next);
        } catch {
            setFeedback({
                tone: 'warning',
                title: 'Gagal mengatur senter',
                detail: 'Perangkat menolak perubahan lampu senter.',
            });
        }
    };

    const readyIds = useMemo(
        () => rows.filter((r) => r.status === 'ready').map((r) => r.order_id),
        [rows],
    );

    const handleSubmit = () => {
        unlockAudio();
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
                    setRows((prev) => {
                        const next = prev.filter((r) => r.status !== 'ready');
                        rowsRef.current = next;
                        return next;
                    });
                    setFeedback(null);
                },
                onFinish: () => setSubmitting(false),
            },
        );
    };

    const frameBorderClass =
        scanFlash === 'success'
            ? 'border-emerald-400 ring-4 ring-emerald-400/50'
            : scanFlash === 'warning'
              ? 'border-amber-400 ring-4 ring-amber-400/50'
              : scanFlash === 'error'
                ? 'border-rose-500 ring-4 ring-rose-500/50'
                : 'border-emerald-500/80';

    return (
        <div
            className="flex min-h-screen flex-col bg-slate-950 text-white"
            onClick={unlockAudio}
        >
            <Head title="Scan Serah Terima (HP)" />

            <div className="mx-auto w-full max-w-md flex-1 space-y-3 p-4">
                {/* Header */}
                <div className="flex items-center justify-between">
                    <div className="flex items-center gap-2">
                        <Link
                            href="/gudang/serah-terima"
                            className="rounded-lg bg-slate-800 p-2 text-slate-200"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <h1 className="text-base font-bold">
                            Serah Terima · {activeCourier?.official_name ?? '-'} ·{' '}
                            {activeSession.replace(':', '.')}
                        </h1>
                    </div>
                </div>

                {/* 2 Kartu Ringkasan */}
                <div className="grid grid-cols-2 gap-3">
                    <div className="rounded-xl border border-slate-800 bg-slate-900 p-3">
                        <div className="text-xl font-bold">
                            {activeCourier?.handed_over_count ?? 0} /{' '}
                            {activeCourier?.total_count ?? 0}
                        </div>
                        <div className="text-xs text-slate-400">sudah diserahkan</div>
                    </div>
                    <div className="rounded-xl border border-slate-800 bg-slate-900 p-3">
                        <div className="text-xl font-bold">{readyIds.length}</div>
                        <div className="text-xs text-slate-400">di daftar, siap</div>
                    </div>
                </div>

                {/* Area Kamera Beruntun */}
                <div
                    className={`relative flex aspect-[16/10] items-center justify-center overflow-hidden rounded-xl border-2 bg-black transition-all ${frameBorderClass}`}
                >
                    {/* Elemen video selalu terpasang di DOM agar tombol Coba Lagi langsung menemukan videoRef */}
                    <video
                        ref={videoRef}
                        autoPlay
                        playsInline
                        muted
                        className={cameraError ? 'hidden' : 'h-full w-full object-cover'}
                    />

                    {cameraError ? (
                        <div className="space-y-3 px-4 text-center text-xs">
                            <div className="text-emerald-400">
                                [kamera · scan nomor pesanan beruntun]
                            </div>
                            <div className="text-slate-300">{cameraError}</div>
                            <Button
                                type="button"
                                size="sm"
                                onClick={() => {
                                    unlockAudio();
                                    startCamera();
                                }}
                                className="bg-blue-600 text-white hover:bg-blue-500"
                            >
                                <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                                Coba Aktifkan Kamera Lagi
                            </Button>
                        </div>
                    ) : (
                        <>
                            <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
                                <div className="h-1/2 w-4/5 rounded-lg border-2 border-emerald-400/70" />
                            </div>
                            <div className="pointer-events-none absolute top-2 left-2 flex items-center gap-1.5 rounded-full bg-black/65 px-2.5 py-1 text-[11px] font-medium text-white">
                                {scannerStatus === 'loading' ? (
                                    <>
                                        <Loader2 className="h-3 w-3 animate-spin" />
                                        Memuat mesin scan...
                                    </>
                                ) : (
                                    <>
                                        <span className="h-2 w-2 rounded-full bg-emerald-400" />
                                        Scanner aktif
                                    </>
                                )}
                            </div>
                        </>
                    )}
                </div>

                {/* Feedback Terakhir */}
                {feedback && (
                    <div
                        className={`rounded-xl px-4 py-3 text-sm text-white ${
                            feedback.tone === 'success'
                                ? 'bg-emerald-700'
                                : feedback.tone === 'warning'
                                  ? 'bg-amber-700'
                                  : 'bg-rose-800'
                        }`}
                    >
                        <div className="flex items-center gap-2 font-semibold">
                            {feedback.tone === 'success' ? (
                                <CheckCircle2 className="h-4 w-4" />
                            ) : (
                                <XCircle className="h-4 w-4" />
                            )}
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
                        onClick={() => {
                            unlockAudio();
                            setShowManualInput((v) => !v);
                        }}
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
                            unlockAudio();
                            handleValidate(manualQuery, false);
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
                                <div
                                    key={r.key}
                                    className="flex items-center justify-between py-2 text-xs"
                                >
                                    <span className="font-mono font-medium">{r.order_no}</span>
                                    <span className="truncate px-2 text-slate-300">
                                        {r.store_name}
                                    </span>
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