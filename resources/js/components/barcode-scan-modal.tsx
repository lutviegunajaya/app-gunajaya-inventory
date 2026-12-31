import { ErrorState } from '@/components/error-state';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { BarcodeDetector } from 'barcode-detector/ponyfill';
import { Camera, CameraOff, Loader2, ScanLine } from 'lucide-react';
import { type FormEvent, useCallback, useEffect, useRef, useState } from 'react';

interface BarcodeScanModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onDetected: (code: string) => void;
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

const SCAN_INTERVAL_MS = 200;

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
            return 'Izin kamera ditolak (NotAllowedError). Aktifkan izin kamera di ikon gembok browser atau Pengaturan iPhone - Safari - Kamera.';
        case 'NotFoundError':
        case 'DevicesNotFoundError':
            return 'Kamera tidak ditemukan pada perangkat ini (NotFoundError). Gunakan scanner USB atau ketik manual.';
        case 'NotReadableError':
        case 'TrackStartError':
            return 'Kamera sedang digunakan oleh aplikasi atau tab lain (NotReadableError). Tutup aplikasi kamera lain lalu coba lagi.';
        case 'SecurityError':
            return 'Akses kamera memerlukan koneksi HTTPS aman (SecurityError).';
        default:
            return 'Izin kamera ditolak atau kamera gagal dimulai. Anda tetap bisa scan dengan scanner USB atau ketik manual.';
    }
}

/**
 * Modal scan barcode (mendukung kamera HP Android & iOS via barcode-detector ponyfill / input scanner HID).
 */
export function BarcodeScanModal({ open, onOpenChange, onDetected }: BarcodeScanModalProps) {
    const [manualCode, setManualCode] = useState('');
    const [cameraError, setCameraError] = useState<string | null>(null);
    const [cameraActive, setCameraActive] = useState(false);
    const [cameraStarting, setCameraStarting] = useState(false);

    const videoRef = useRef<HTMLVideoElement | null>(null);
    const manualInputRef = useRef<HTMLInputElement | null>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const detectTimerRef = useRef<number | null>(null);
    const sessionIdRef = useRef(0);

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

        setCameraActive(false);
        setCameraStarting(false);
    }, []);

    useEffect(() => {
        if (!open) {
            stopCamera();
            setCameraError(null);
            setManualCode('');
        }
        return () => stopCamera();
    }, [open, stopCamera]);

    useEffect(() => {
        if (
            open &&
            !cameraActive &&
            typeof window !== 'undefined' &&
            window.matchMedia('(pointer: fine)').matches
        ) {
            manualInputRef.current?.focus();
        }
    }, [open, cameraActive]);

    const startCamera = async () => {
        if (
            typeof navigator === 'undefined' ||
            !navigator.mediaDevices?.getUserMedia ||
            (typeof window !== 'undefined' && !window.isSecureContext)
        ) {
            setCameraError(
                'Browser atau koneksi tidak mendukung akses kamera. Pastikan menggunakan HTTPS atau ketik barcode di bawah.',
            );
            return;
        }

        stopCamera();
        const currentSession = sessionIdRef.current;
        manualInputRef.current?.blur();
        setCameraError(null);
        setCameraStarting(true);

        try {
            const stream = await getCameraStream();

            if (sessionIdRef.current !== currentSession || !videoRef.current) {
                stream.getTracks().forEach((track) => track.stop());
                return;
            }

            streamRef.current = stream;
            const video = videoRef.current;
            video.srcObject = stream;

            try {
                await video.play();
            } catch {
                // Sebagian browser tetap memutar video melalui atribut autoPlay setelah metadata siap
            }

            const track = stream.getVideoTracks()[0];
            if (track && typeof track.getCapabilities === 'function') {
                const caps = track.getCapabilities() as MediaTrackCapabilities & {
                    focusMode?: string[];
                };
                if (caps.focusMode?.includes('continuous')) {
                    track
                        .applyConstraints({
                            advanced: [{ focusMode: 'continuous' } as MediaTrackConstraintSet],
                        })
                        .catch(() => {});
                }
            }

            setCameraActive(true);

            let detector: BarcodeDetector;
            try {
                detector = await createBarcodeDetector();
            } catch {
                if (sessionIdRef.current === currentSession) {
                    stopCamera();
                    setCameraError(
                        'Mesin pembaca barcode gagal dimuat. Periksa koneksi internet atau gunakan scanner USB / ketik manual.',
                    );
                }
                return;
            }

            if (sessionIdRef.current !== currentSession || !streamRef.current) {
                return;
            }

            setCameraStarting(false);

            const scanTick = async () => {
                if (
                    sessionIdRef.current !== currentSession ||
                    !streamRef.current ||
                    !videoRef.current
                ) {
                    return;
                }

                const activeVideo = videoRef.current;
                if (activeVideo.readyState >= 2 && activeVideo.videoWidth > 0) {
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
                            stopCamera();
                            onDetected(code);
                            onOpenChange(false);
                            return;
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
                setCameraError(getCameraErrorMessage(err));
            }
        }
    };

    const handleManualSubmit = (e: FormEvent) => {
        e.preventDefault();
        const trimmed = manualCode.trim();
        if (!trimmed) {
            return;
        }
        stopCamera();
        onDetected(trimmed);
        onOpenChange(false);
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <ScanLine className="h-5 w-5 text-blue-600" />
                        Scan Barcode Produk
                    </DialogTitle>
                    <DialogDescription>
                        Arahkan kamera ke barcode produk atau tempel/scan dengan alat scanner USB.
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-4">
                    {cameraError && (
                        <ErrorState
                            pattern="scan_failed"
                            title="Kamera tidak dapat digunakan"
                            message={cameraError}
                        />
                    )}

                    <div className="relative overflow-hidden rounded-lg border bg-muted/40">
                        {/* Elemen video selalu terpasang di DOM agar videoRef tidak null saat getUserMedia selesai */}
                        <video
                            ref={videoRef}
                            className={
                                cameraActive ? 'aspect-video w-full bg-black object-cover' : 'hidden'
                            }
                            autoPlay
                            playsInline
                            muted
                        />

                        {cameraActive ? (
                            <>
                                <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
                                    <div className="h-2/5 w-4/5 rounded-lg border-2 border-emerald-400/80 shadow-[0_0_0_9999px_rgba(0,0,0,0.28)]" />
                                </div>
                                <div className="pointer-events-none absolute top-2 left-2 rounded-full bg-black/65 px-2.5 py-1 text-[11px] font-medium text-white">
                                    {cameraStarting ? 'Memuat mesin scan...' : 'Scanner aktif'}
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="secondary"
                                    onClick={stopCamera}
                                    className="absolute right-2 bottom-2 h-8 bg-black/70 text-white hover:bg-black/85"
                                >
                                    <CameraOff className="mr-1.5 h-3.5 w-3.5" />
                                    Hentikan
                                </Button>
                            </>
                        ) : (
                            <div className="flex flex-col items-center justify-center gap-2 py-8 text-center">
                                {cameraStarting ? (
                                    <Loader2 className="h-8 w-8 animate-spin text-blue-600" />
                                ) : (
                                    <Camera className="h-8 w-8 text-muted-foreground" />
                                )}
                                <p className="px-4 text-xs text-muted-foreground">
                                    {cameraStarting
                                        ? 'Meminta izin & menyiapkan kamera...'
                                        : 'Kamera belum aktif. Klik tombol di bawah untuk mulai scan.'}
                                </p>
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={startCamera}
                                    disabled={cameraStarting}
                                >
                                    <Camera className="mr-1.5 h-4 w-4" />
                                    Aktifkan Kamera
                                </Button>
                            </div>
                        )}
                    </div>

                    <form onSubmit={handleManualSubmit} className="space-y-2">
                        <Label htmlFor="manual-barcode-input">Atau ketik / scan USB barcode</Label>
                        <div className="flex gap-2">
                            <Input
                                ref={manualInputRef}
                                id="manual-barcode-input"
                                value={manualCode}
                                onChange={(e) => setManualCode(e.target.value)}
                                placeholder="Contoh: 8991234500011 atau SKU-001"
                            />
                            <Button type="submit" variant="secondary">
                                Cari
                            </Button>
                        </div>
                    </form>
                </div>
            </DialogContent>
        </Dialog>
    );
}