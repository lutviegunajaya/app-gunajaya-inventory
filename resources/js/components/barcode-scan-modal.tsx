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
import { Camera, ScanLine } from 'lucide-react';
import { type FormEvent, useEffect, useRef, useState } from 'react';

interface BarcodeScanModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onDetected: (code: string) => void;
}

/**
 * Modal scan barcode (mendukung kamera HP via BarcodeDetector / input scanner HID).
 */
export function BarcodeScanModal({ open, onOpenChange, onDetected }: BarcodeScanModalProps) {
    const [manualCode, setManualCode] = useState('');
    const [cameraError, setCameraError] = useState<string | null>(null);
    const [cameraActive, setCameraActive] = useState(false);
    const videoRef = useRef<HTMLVideoElement | null>(null);
    const streamRef = useRef<MediaStream | null>(null);

    const stopCamera = () => {
        if (streamRef.current) {
            streamRef.current.getTracks().forEach((track) => track.stop());
            streamRef.current = null;
        }
        setCameraActive(false);
    };

    useEffect(() => {
        if (!open) {
            stopCamera();
            setCameraError(null);
            setManualCode('');
        }
        return () => stopCamera();
    }, [open]);

    const startCamera = async () => {
        setCameraError(null);
        if (typeof navigator === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
            setCameraError(
                'Browser atau koneksi tidak mendukung akses kamera. Pastikan menggunakan HTTPS atau ketik barcode di bawah.',
            );
            return;
        }

        try {
            const stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'environment' },
            });
            streamRef.current = stream;
            if (videoRef.current) {
                videoRef.current.srcObject = stream;
                await videoRef.current.play();
            }
            setCameraActive(true);

            // Use native BarcodeDetector when available
            const BarcodeDetectorCtor = (
                window as unknown as {
                    BarcodeDetector?: new (opts?: { formats?: string[] }) => {
                        detect: (source: HTMLVideoElement) => Promise<Array<{ rawValue: string }>>;
                    };
                }
            ).BarcodeDetector;

            if (BarcodeDetectorCtor) {
                const detector = new BarcodeDetectorCtor({
                    formats: ['code_128', 'ean_13', 'ean_8', 'qr_code'],
                });
                const tick = async () => {
                    if (!streamRef.current || !videoRef.current) {
                        return;
                    }
                    try {
                        const results = await detector.detect(videoRef.current);
                        if (results.length > 0 && results[0].rawValue) {
                            const code = results[0].rawValue.trim();
                            stopCamera();
                            onDetected(code);
                            onOpenChange(false);
                            return;
                        }
                    } catch {
                        // ignore frame error
                    }
                    if (streamRef.current) {
                        requestAnimationFrame(tick);
                    }
                };
                requestAnimationFrame(tick);
            }
        } catch {
            setCameraError(
                'Izin kamera ditolak atau kamera tidak ditemukan. Anda tetap bisa scan dengan scanner USB atau ketik manual.',
            );
        }
    };

    const handleManualSubmit = (e: FormEvent) => {
        e.preventDefault();
        const trimmed = manualCode.trim();
        if (!trimmed) {
            return;
        }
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

                    <div className="overflow-hidden rounded-lg border bg-muted/40">
                        {cameraActive ? (
                            <video
                                ref={videoRef}
                                className="aspect-video w-full bg-black object-cover"
                                playsInline
                                muted
                            />
                        ) : (
                            <div className="flex flex-col items-center justify-center gap-2 py-8 text-center">
                                <Camera className="h-8 w-8 text-muted-foreground" />
                                <p className="text-xs text-muted-foreground">
                                    Kamera belum aktif. Klik tombol di bawah untuk mulai scan.
                                </p>
                                <Button type="button" size="sm" onClick={startCamera}>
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
                                id="manual-barcode-input"
                                value={manualCode}
                                onChange={(e) => setManualCode(e.target.value)}
                                placeholder="Contoh: 8991234500011 atau SKU-001"
                                autoFocus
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
