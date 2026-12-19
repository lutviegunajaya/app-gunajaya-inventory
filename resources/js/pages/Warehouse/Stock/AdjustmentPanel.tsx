import { BarcodeScanModal } from '@/components/barcode-scan-modal';
import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import { useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowRightLeft, Camera, PackageMinus, Search } from 'lucide-react';
import { type FormEvent, useMemo, useState } from 'react';
import { type StockLocation, type StockMovementRow, type StockProduct } from './types';

interface AdjustmentPanelProps {
    products: StockProduct[];
    locations: StockLocation[];
    recentMovements: StockMovementRow[];
    initialProductId?: number | null;
    focusSection?: 'adjustment' | 'rack_move' | 'both';
}

export function AdjustmentPanel({
    products,
    locations,
    recentMovements,
    initialProductId = null,
    focusSection = 'both',
}: AdjustmentPanelProps) {
    const defaultProduct = useMemo(
        () => products.find((p) => p.id === initialProductId) ?? products[0] ?? null,
        [products, initialProductId],
    );

    // Adjustment state
    const [adjSearch, setAdjSearch] = useState('');
    const [selectedAdjProduct, setSelectedAdjProduct] = useState<StockProduct | null>(defaultProduct);
    const [adjScanOpen, setAdjScanOpen] = useState(false);
    const [scanNotice, setScanNotice] = useState<string | null>(null);

    const adjForm = useForm({
        product_id: defaultProduct?.id ?? 0,
        adjustment_type: 'damaged',
        qty: 1,
        reason: '',
    });

    // Rack move state
    const [rackSearch, setRackSearch] = useState('');
    const [selectedRackProduct, setSelectedRackProduct] = useState<StockProduct | null>(defaultProduct);
    const [rackScanOpen, setRackScanOpen] = useState(false);

    const rackForm = useForm({
        product_id: defaultProduct?.id ?? 0,
        target_location_code: '',
        qty_moved: defaultProduct?.stock_physical ?? 1,
        reason: '',
    });

    const adjMatches = useMemo(() => {
        const q = adjSearch.trim().toLowerCase();
        if (!q) {
            return [];
        }
        return products
            .filter(
                (p) =>
                    p.name.toLowerCase().includes(q) ||
                    p.sku.toLowerCase().includes(q) ||
                    (p.barcode && p.barcode.toLowerCase().includes(q)),
            )
            .slice(0, 8);
    }, [products, adjSearch]);

    const rackMatches = useMemo(() => {
        const q = rackSearch.trim().toLowerCase();
        if (!q) {
            return [];
        }
        return products
            .filter(
                (p) =>
                    p.name.toLowerCase().includes(q) ||
                    p.sku.toLowerCase().includes(q) ||
                    (p.barcode && p.barcode.toLowerCase().includes(q)),
            )
            .slice(0, 8);
    }, [products, rackSearch]);

    const selectAdjProduct = (product: StockProduct) => {
        setSelectedAdjProduct(product);
        adjForm.setData('product_id', product.id);
        setAdjSearch('');
        setScanNotice(null);
    };

    const selectRackProduct = (product: StockProduct) => {
        setSelectedRackProduct(product);
        rackForm.setData({
            ...rackForm.data,
            product_id: product.id,
            qty_moved: Math.max(1, product.stock_physical),
        });
        setRackSearch('');
        setScanNotice(null);
    };

    const handleBarcodeDetected = (code: string, target: 'adj' | 'rack') => {
        const normalized = code.trim().toLowerCase();
        const found = products.find(
            (p) =>
                (p.barcode && p.barcode.toLowerCase() === normalized) ||
                p.sku.toLowerCase() === normalized,
        );

        if (!found) {
            setScanNotice(`Barcode atau SKU "${code}" tidak ditemukan di katalog aktif.`);
            return;
        }

        if (target === 'adj') {
            selectAdjProduct(found);
        } else {
            selectRackProduct(found);
        }
    };

    const isDeduction = adjForm.data.adjustment_type !== 'correction_add';
    const qtyNum = Number(adjForm.data.qty) || 0;
    const predictedPhysical = selectedAdjProduct
        ? isDeduction
            ? selectedAdjProduct.stock_physical - qtyNum
            : selectedAdjProduct.stock_physical + qtyNum
        : 0;
    const predictedAvailable = selectedAdjProduct
        ? isDeduction
            ? selectedAdjProduct.stock_available - qtyNum
            : selectedAdjProduct.stock_available + qtyNum
        : 0;
    const wouldGoNegative = Boolean(selectedAdjProduct && isDeduction && predictedAvailable < 0);

    const submitAdjustment = (e: FormEvent) => {
        e.preventDefault();
        if (!selectedAdjProduct || wouldGoNegative) {
            return;
        }
        adjForm.post('/gudang/stok/penyesuaian', {
            preserveScroll: true,
            onSuccess: () => {
                adjForm.setData('reason', '');
                adjForm.setData('qty', 1);
            },
        });
    };

    const submitRackMove = (e: FormEvent) => {
        e.preventDefault();
        if (!selectedRackProduct) {
            return;
        }
        rackForm.post('/gudang/stok/pindah-rak', {
            preserveScroll: true,
            onSuccess: () => {
                rackForm.setData('target_location_code', '');
                rackForm.setData('reason', '');
            },
        });
    };

    const adjErrors = Object.values(adjForm.errors);
    const rackErrors = Object.values(rackForm.errors);

    return (
        <div className="space-y-6">
            {scanNotice && (
                <ErrorState
                    pattern="scan_failed"
                    title="Barcode tidak dikenali"
                    message={scanNotice}
                    onRetry={() => setScanNotice(null)}
                    retryLabel="Tutup"
                />
            )}

            <div className="grid gap-6 lg:grid-cols-2">
                {/* Left Card: Penyesuaian stok (rusak atau hilang) */}
                {(focusSection === 'both' || focusSection === 'adjustment') && (
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <PackageMinus className="h-4 w-4 text-muted-foreground" />
                                Penyesuaian stok (rusak atau hilang)
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submitAdjustment} className="space-y-4">
                                <div className="relative">
                                    <div className="flex gap-2">
                                        <div className="relative flex-1">
                                            <Search className="pointer-events-none absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                                            <Input
                                                value={adjSearch}
                                                onChange={(e) => setAdjSearch(e.target.value)}
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter' && adjMatches.length > 0) {
                                                        e.preventDefault();
                                                        selectAdjProduct(adjMatches[0]);
                                                    }
                                                }}
                                                placeholder="Cari nama, SKU, atau scan barcode"
                                                className="pl-8"
                                            />
                                        </div>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            title="Scan kamera HP"
                                            onClick={() => setAdjScanOpen(true)}
                                        >
                                            <Camera className="h-4 w-4" />
                                        </Button>
                                    </div>

                                    {adjMatches.length > 0 && (
                                        <div className="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-md border bg-popover p-1 shadow-md">
                                            {adjMatches.map((item) => (
                                                <button
                                                    key={item.id}
                                                    type="button"
                                                    onClick={() => selectAdjProduct(item)}
                                                    className="flex w-full items-center justify-between rounded-sm px-2.5 py-2 text-left text-sm hover:bg-accent"
                                                >
                                                    <div>
                                                        <p className="font-medium">{item.name}</p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {item.sku} · Rak {item.location_code}
                                                        </p>
                                                    </div>
                                                    <span className="text-xs font-medium">
                                                        Tersedia {item.stock_available}
                                                    </span>
                                                </button>
                                            ))}
                                        </div>
                                    )}
                                </div>

                                {selectedAdjProduct ? (
                                    <div className="rounded-lg border border-blue-200 bg-blue-50/70 p-3 dark:border-blue-900 dark:bg-blue-950/30">
                                        <p className="text-sm font-semibold text-foreground">
                                            {selectedAdjProduct.name}{' '}
                                            <span className="font-normal text-muted-foreground">
                                                · {selectedAdjProduct.sku} · Rak {selectedAdjProduct.location_code}
                                            </span>
                                        </p>
                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                            Fisik {selectedAdjProduct.stock_physical} · Dipesan{' '}
                                            {selectedAdjProduct.stock_reserved} · Tersedia{' '}
                                            {selectedAdjProduct.stock_available}
                                        </p>
                                    </div>
                                ) : (
                                    <EmptyState
                                        variant="default"
                                        title="Belum ada produk dipilih"
                                        description="Cari atau scan barcode produk untuk melakukan penyesuaian stok."
                                    />
                                )}

                                {adjErrors.length > 0 && (
                                    <ErrorState
                                        pattern="validation"
                                        message={adjErrors[0]}
                                    />
                                )}

                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="adj-type">Jenis</Label>
                                        <Select
                                            value={adjForm.data.adjustment_type}
                                            onValueChange={(val) => adjForm.setData('adjustment_type', val)}
                                        >
                                            <SelectTrigger id="adj-type">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="damaged">Rusak</SelectItem>
                                                <SelectItem value="lost">Hilang</SelectItem>
                                                <SelectItem value="correction_add">Koreksi tambah (+)</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="adj-qty">
                                            {isDeduction ? 'Qty dikurangi (pcs)' : 'Qty ditambah (pcs)'}
                                        </Label>
                                        <Input
                                            id="adj-qty"
                                            type="number"
                                            min={1}
                                            value={adjForm.data.qty}
                                            onChange={(e) => adjForm.setData('qty', Math.max(1, Number(e.target.value)))}
                                        />
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="adj-reason">Alasan * (wajib)</Label>
                                    <Input
                                        id="adj-reason"
                                        value={adjForm.data.reason}
                                        onChange={(e) => adjForm.setData('reason', e.target.value)}
                                        placeholder="Contoh: Kemasan sobek saat bongkar dus"
                                        required
                                    />
                                </div>

                                {selectedAdjProduct && (
                                    <div
                                        className={cn(
                                            'rounded-lg border p-3 text-sm',
                                            wouldGoNegative
                                                ? 'border-destructive/50 bg-destructive/10 text-destructive'
                                                : 'bg-muted/40',
                                        )}
                                    >
                                        <p className="text-xs font-medium text-muted-foreground">Hasil setelah disimpan</p>
                                        <p className="mt-0.5 font-semibold">
                                            Fisik {predictedPhysical} · Tersedia {predictedAvailable}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Stok dipesan tidak boleh melebihi stok fisik. Tersedia tidak boleh negatif.
                                        </p>
                                    </div>
                                )}

                                <div className="flex items-center gap-2 pt-1">
                                    <Button
                                        type="submit"
                                        disabled={!selectedAdjProduct || wouldGoNegative || adjForm.processing}
                                    >
                                        {adjForm.processing ? 'Menyimpan...' : 'Simpan penyesuaian'}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            adjForm.reset('reason', 'qty');
                                            adjForm.clearErrors();
                                        }}
                                    >
                                        Batal
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                {/* Right Card: Pindah rak */}
                {(focusSection === 'both' || focusSection === 'rack_move') && (
                    <Card>
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <ArrowRightLeft className="h-4 w-4 text-muted-foreground" />
                                Pindah rak
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submitRackMove} className="space-y-4">
                                <div className="relative">
                                    <div className="flex gap-2">
                                        <div className="relative flex-1">
                                            <Search className="pointer-events-none absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                                            <Input
                                                value={rackSearch}
                                                onChange={(e) => setRackSearch(e.target.value)}
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter' && rackMatches.length > 0) {
                                                        e.preventDefault();
                                                        selectRackProduct(rackMatches[0]);
                                                    }
                                                }}
                                                placeholder="Cari nama, SKU, atau scan barcode"
                                                className="pl-8"
                                            />
                                        </div>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            title="Scan kamera HP"
                                            onClick={() => setRackScanOpen(true)}
                                        >
                                            <Camera className="h-4 w-4" />
                                        </Button>
                                    </div>

                                    {rackMatches.length > 0 && (
                                        <div className="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-md border bg-popover p-1 shadow-md">
                                            {rackMatches.map((item) => (
                                                <button
                                                    key={item.id}
                                                    type="button"
                                                    onClick={() => selectRackProduct(item)}
                                                    className="flex w-full items-center justify-between rounded-sm px-2.5 py-2 text-left text-sm hover:bg-accent"
                                                >
                                                    <div>
                                                        <p className="font-medium">{item.name}</p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {item.sku} · Rak {item.location_code}
                                                        </p>
                                                    </div>
                                                    <span className="text-xs font-medium">
                                                        Fisik {item.stock_physical}
                                                    </span>
                                                </button>
                                            ))}
                                        </div>
                                    )}
                                </div>

                                {selectedRackProduct ? (
                                    <div className="rounded-lg border border-blue-200 bg-blue-50/70 p-3 dark:border-blue-900 dark:bg-blue-950/30">
                                        <p className="text-sm font-semibold text-foreground">
                                            {selectedRackProduct.name}{' '}
                                            <span className="font-normal text-muted-foreground">
                                                · {selectedRackProduct.sku}
                                            </span>
                                        </p>
                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                            Fisik {selectedRackProduct.stock_physical} di rak{' '}
                                            {selectedRackProduct.location_code}
                                        </p>
                                    </div>
                                ) : (
                                    <EmptyState
                                        variant="default"
                                        title="Belum ada produk dipilih"
                                        description="Cari atau scan produk untuk memindahkan lokasi rak."
                                    />
                                )}

                                {rackErrors.length > 0 && (
                                    <ErrorState pattern="validation" message={rackErrors[0]} />
                                )}

                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="space-y-1.5">
                                        <Label>Rak asal</Label>
                                        <Input
                                            readOnly
                                            value={selectedRackProduct?.location_code ?? '-'}
                                            className="bg-muted"
                                        />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="target-rack">Rak tujuan (zona-rak-level)</Label>
                                        <Input
                                            id="target-rack"
                                            list="warehouse-rack-options"
                                            value={rackForm.data.target_location_code}
                                            onChange={(e) =>
                                                rackForm.setData('target_location_code', e.target.value.toUpperCase())
                                            }
                                            placeholder="Contoh: A-04-1"
                                            required
                                        />
                                        <datalist id="warehouse-rack-options">
                                            {locations.map((loc) => (
                                                <option key={loc.id} value={loc.code} />
                                            ))}
                                        </datalist>
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="qty-moved">Qty dipindah</Label>
                                    <Input
                                        id="qty-moved"
                                        type="number"
                                        min={1}
                                        value={rackForm.data.qty_moved}
                                        onChange={(e) =>
                                            rackForm.setData('qty_moved', Math.max(1, Number(e.target.value)))
                                        }
                                    />
                                </div>

                                <Alert className="border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                                    <AlertTriangle className="h-4 w-4 text-amber-600 dark:text-amber-400" />
                                    <AlertDescription className="text-xs">
                                        <strong className="block font-semibold">Perhatian</strong>
                                        Lokasi rak berubah di Rincian Barang berikutnya. Rincian yang sudah dicetak
                                        tidak ikut berubah.
                                    </AlertDescription>
                                </Alert>

                                <div className="flex items-center gap-2 pt-1">
                                    <Button
                                        type="submit"
                                        disabled={!selectedRackProduct || rackForm.processing}
                                    >
                                        {rackForm.processing ? 'Menyimpan...' : 'Simpan pindah rak'}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            rackForm.reset('target_location_code', 'reason');
                                            rackForm.clearErrors();
                                        }}
                                    >
                                        Batal
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}
            </div>

            {/* Bottom Card: Mutasi terbaru (kartu stok) */}
            <Card>
                <CardHeader className="pb-3">
                    <CardTitle className="text-base">Mutasi terbaru (kartu stok)</CardTitle>
                </CardHeader>
                <CardContent>
                    {recentMovements.length === 0 ? (
                        <EmptyState
                            variant="default"
                            title="Belum ada mutasi stok"
                            description="Mutasi barang masuk, penyesuaian, pindah rak, dan order akan tercatat di sini."
                        />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b text-left text-xs text-muted-foreground">
                                        <th className="py-2 pr-4 font-medium">Waktu</th>
                                        <th className="py-2 pr-4 font-medium">Jenis</th>
                                        <th className="py-2 pr-4 font-medium">Produk</th>
                                        <th className="py-2 pr-4 text-right font-medium">Qty</th>
                                        <th className="py-2 pr-4 text-right font-medium">Saldo fisik</th>
                                        <th className="py-2 font-medium">Oleh · alasan</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {recentMovements.map((m) => (
                                        <tr key={m.id} className="hover:bg-muted/40">
                                            <td className="py-2.5 pr-4 whitespace-nowrap text-xs text-muted-foreground">
                                                {m.created_at_wib}
                                            </td>
                                            <td className="py-2.5 pr-4 whitespace-nowrap">
                                                <Badge variant="secondary" className="font-normal">
                                                    {m.type_label}
                                                </Badge>
                                            </td>
                                            <td className="py-2.5 pr-4">
                                                <span className="font-medium">{m.product_name}</span>{' '}
                                                <span className="text-xs text-muted-foreground">· {m.sku}</span>
                                            </td>
                                            <td
                                                className={cn(
                                                    'py-2.5 pr-4 text-right font-medium whitespace-nowrap',
                                                    m.qty < 0
                                                        ? 'text-destructive'
                                                        : 'text-emerald-600 dark:text-emerald-400',
                                                )}
                                            >
                                                {m.qty > 0 ? `+${m.qty}` : m.qty}
                                            </td>
                                            <td className="py-2.5 pr-4 text-right font-medium">
                                                {m.balance_physical_after}
                                            </td>
                                            <td className="py-2.5 text-xs text-muted-foreground">
                                                {m.user_name} · {m.reason}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </CardContent>
            </Card>

            <BarcodeScanModal
                open={adjScanOpen}
                onOpenChange={setAdjScanOpen}
                onDetected={(code) => handleBarcodeDetected(code, 'adj')}
            />
            <BarcodeScanModal
                open={rackScanOpen}
                onOpenChange={setRackScanOpen}
                onDetected={(code) => handleBarcodeDetected(code, 'rack')}
            />
        </div>
    );
}
