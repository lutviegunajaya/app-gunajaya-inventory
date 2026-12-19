import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { type LookupProduct } from '@/pages/CS/types';
import { formatRupiah } from '@/utils/format';
import { Camera, CameraOff, Plus, ScanLine, Search } from 'lucide-react';
import { type FormEvent, useEffect, useRef, useState } from 'react';

interface ScanAddProductModalProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    storeId: number | null;
    onAddProduct: (product: LookupProduct) => void;
}

/**
 * Layar 40 — Buat Order dengan Scan (Pop up CS, tanpa breadcrumb).
 * Mendukung scanner USB/Bluetooth HID dan kamera HP (HTTPS).
 */
export function ScanAddProductModal({
    open,
    onOpenChange,
    storeId,
    onAddProduct,
}: ScanAddProductModalProps) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<LookupProduct[]>([]);
    const [loading, setLoading] = useState(false);
    const [lastScanText, setLastScanText] = useState<string | null>(null);
    const [cameraActive, setCameraActive] = useState(false);
    const [cameraError, setCameraError] = useState<string | null>(null);

    const inputRef = useRef<HTMLInputElement | null>(null);
    const videoRef = useRef<HTMLVideoElement | null>(null);
    const streamRef = useRef<MediaStream | null>(null);

    const stopCamera = () => {
        if (streamRef.current) {
            streamRef.current.getTracks().forEach((t) => t.stop());
            streamRef.current = null;
        }
        setCameraActive(false);
    };

    useEffect(() => {
        if (open) {
            setTimeout(() => inputRef.current?.focus(), 60);
        } else {
            stopCamera();
            setCameraError(null);
            setQuery('');
            setResults([]);
            setLastScanText(null);
        }
        return () => stopCamera();
    }, [open]);

    const searchProducts = async (term: string, autoAddExact = false) => {
        const trimmed = term.trim();
        if (!trimmed) {
            setResults([]);
            setLastScanText(null);
            return;
        }

        setLoading(true);
        try {
            const params = new URLSearchParams({ q: trimmed });
            if (storeId) {
                params.set('store_id', String(storeId));
            }
            const res = await fetch(`/order/cari-produk?${params.toString()}`, {
                headers: { Accept: 'application/json' },
            });
            const data = await res.json();
            const list: LookupProduct[] = data.products ?? [];
            setResults(list);
            setLastScanText(`Hasil scan "${trimmed}": ${list.length} produk cocok.`);

            if (autoAddExact && data.exact_match && data.exact_match.stock_available > 0) {
                onAddProduct(data.exact_match);
                setQuery('');
                inputRef.current?.focus();
            }
        } catch {
            setLastScanText('Gagal mencari produk. Periksa koneksi Anda.');
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        if (!open) {
            return;
        }
        const timer = setTimeout(() => {
            if (query.trim().length >= 2) {
                searchProducts(query, false);
            } else if (query.trim().length === 0) {
                setResults([]);
                setLastScanText(null);
            }
        }, 250);
        return () => clearTimeout(timer);
    }, [query, open, storeId]);

    const handleFormSubmit = (e: FormEvent) => {
        e.preventDefault();
        searchProducts(query, true);
    };

    const toggleCamera = async () => {
        if (cameraActive) {
            stopCamera();
            return;
        }

        setCameraError(null);
        if (typeof navigator === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
            setCameraError(
                'Browser atau koneksi tidak mendukung akses kamera. Pastikan menggunakan HTTPS atau gunakan scanner USB/ketik manual.',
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

            const BarcodeDetectorCtor = (
                window as unknown as {
                    BarcodeDetector?: new (opts?: { formats?: string[] }) => {
                        detect: (source: HTMLVideoElement) => Promise<Array<{ rawValue: string }>>;
                    };
                }
            ).BarcodeDetector;

            if (BarcodeDetectorCtor) {
                const detector = new BarcodeDetectorCtor({
                    formats: ['code_128', 'ean_13', 'ean_8', 'upc_a', 'qr_code'],
                });
                let lastDetected = '';
                let lastTime = 0;

                const tick = async () => {
                    if (!streamRef.current || !videoRef.current) {
                        return;
                    }
                    try {
                        const detected = await detector.detect(videoRef.current);
                        if (detected.length > 0 && detected[0].rawValue) {
                            const code = detected[0].rawValue.trim();
                            const now = Date.now();
                            if (code !== lastDetected || now - lastTime > 1500) {
                                lastDetected = code;
                                lastTime = now;
                                setQuery(code);
                                await searchProducts(code, true);
                            }
                        }
                    } catch {
                        // ignore frame decode errors
                    }
                    if (streamRef.current) {
                        requestAnimationFrame(tick);
                    }
                };
                requestAnimationFrame(tick);
            }
        } catch {
            setCameraError(
                'Izin kamera ditolak atau kamera tidak tersedia. Gunakan scanner USB atau ketik SKU/barcode di kolom atas.',
            );
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <ScanLine className="h-5 w-5 text-blue-600" />
                        Tambah barang
                    </DialogTitle>
                    <DialogDescription>
                        Scanner USB atau Bluetooth mengetik langsung ke kolom ini. Kamera HP butuh HTTPS.
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleFormSubmit} className="flex flex-col gap-2 sm:flex-row">
                    <div className="relative flex-1">
                        <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
                        <Input
                            ref={inputRef}
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            placeholder="Cari nama, SKU, atau barcode..."
                            className="pl-9"
                            autoFocus
                        />
                    </div>
                    <Button
                        type="button"
                        variant={cameraActive ? 'secondary' : 'default'}
                        onClick={toggleCamera}
                        className="shrink-0"
                    >
                        {cameraActive ? (
                            <>
                                <CameraOff className="mr-1.5 h-4 w-4" />
                                Matikan kamera
                            </>
                        ) : (
                            <>
                                <Camera className="mr-1.5 h-4 w-4" />
                                Scan kamera HP
                            </>
                        )}
                    </Button>
                </form>

                {cameraError && (
                    <ErrorState
                        pattern="scan_failed"
                        title="Kamera tidak dapat digunakan"
                        message={cameraError}
                    />
                )}

                <div className={cameraActive ? 'grid gap-4 md:grid-cols-[240px_1fr]' : 'block'}>
                    {cameraActive && (
                        <div className="flex flex-col items-center justify-center overflow-hidden rounded-lg border border-dashed bg-black">
                            <video
                                ref={videoRef}
                                className="aspect-square w-full object-cover"
                                playsInline
                                muted
                            />
                            <p className="w-full bg-muted px-2 py-1 text-center text-xs text-muted-foreground">
                                Pratinjau kamera aktif
                            </p>
                        </div>
                    )}

                    <div className="overflow-hidden rounded-lg border">
                        {loading ? (
                            <div className="p-6 text-center text-sm text-muted-foreground">
                                Mencari produk...
                            </div>
                        ) : results.length === 0 ? (
                            <EmptyState
                                variant="search"
                                className="border-0 py-8"
                                title={
                                    query.trim()
                                        ? 'Produk tidak ditemukan'
                                        : 'Ketik atau scan barcode produk'
                                }
                                description={
                                    query.trim()
                                        ? 'Periksa ejaan nama, SKU, atau coba scan ulang barcode.'
                                        : 'Hasil pencarian nama, SKU, dan harga saran akan tampil di sini.'
                                }
                            />
                        ) : (
                            <div className="max-h-72 overflow-y-auto">
                                <table className="w-full text-sm">
                                    <thead className="sticky top-0 bg-muted/70 text-left text-xs font-medium text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-2">Produk (SKU)</th>
                                            <th className="px-3 py-2 text-right">Stok</th>
                                            <th className="px-3 py-2 text-right">Harga saran</th>
                                            <th className="px-3 py-2 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {results.map((prod) => {
                                            const outOfStock = prod.stock_available <= 0;
                                            return (
                                                <tr
                                                    key={prod.id}
                                                    className={
                                                        outOfStock
                                                            ? 'bg-red-50/80 text-red-900'
                                                            : 'hover:bg-muted/40'
                                                    }
                                                >
                                                    <td className="px-3 py-2">
                                                        <div className="font-medium">
                                                            {prod.name}{' '}
                                                            <span className="text-muted-foreground">
                                                                ({prod.sku})
                                                            </span>
                                                        </div>
                                                        <div className="text-xs text-muted-foreground">
                                                            Rak: {prod.location_code} · HPP{' '}
                                                            {formatRupiah(prod.hpp)}
                                                        </div>
                                                    </td>
                                                    <td className="px-3 py-2 text-right font-mono">
                                                        {prod.stock_available}
                                                    </td>
                                                    <td className="px-3 py-2 text-right">
                                                        {outOfStock
                                                            ? '-'
                                                            : formatRupiah(prod.suggested_price)}
                                                    </td>
                                                    <td className="px-3 py-2 text-right">
                                                        {outOfStock ? (
                                                            <span className="text-xs font-medium text-red-600">
                                                                Stok kosong
                                                            </span>
                                                        ) : (
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                onClick={() => onAddProduct(prod)}
                                                            >
                                                                <Plus className="mr-1 h-3.5 w-3.5" />
                                                                Tambah
                                                            </Button>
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
                </div>

                {lastScanText && (
                    <p className="text-xs text-muted-foreground">{lastScanText}</p>
                )}

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={() => onOpenChange(false)}>
                        Tutup
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
