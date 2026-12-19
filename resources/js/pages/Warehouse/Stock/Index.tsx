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
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { formatRupiah } from '@/utils/format';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Camera,
    CheckCircle2,
    ClipboardCheck,
    Download,
    FilePlus2,
    Search,
} from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useState } from 'react';
import { AdjustmentPanel } from './AdjustmentPanel';
import {
    type PaginatedMovements,
    type StockLocation,
    type StockMovementRow,
    type StockOpnameHistoryRow,
    type StockProduct,
} from './types';

interface StockIndexProps {
    activeTab: string;
    products: StockProduct[];
    opnameProducts: StockProduct[];
    locations: StockLocation[];
    movements: PaginatedMovements;
    recentMovements: StockMovementRow[];
    recentOpnames: StockOpnameHistoryRow[];
    pendingHppCount: number;
    suggestedNoteNo: string;
    todayWib: string;
    filters: {
        search: string;
        rack: string;
        movement_type: string;
        product_id: number | null;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Stok', href: '/gudang/stok' },
];

const TABS = [
    { id: 'barang-masuk', label: 'Barang masuk' },
    { id: 'stock-opname', label: 'Stock opname' },
    { id: 'penyesuaian', label: 'Penyesuaian' },
    { id: 'pindah-rak', label: 'Pindah rak' },
    { id: 'kartu-stok', label: 'Kartu stok' },
];

export default function StockIndex({
    activeTab,
    products,
    opnameProducts,
    locations,
    movements,
    recentMovements,
    recentOpnames,
    pendingHppCount,
    suggestedNoteNo,
    todayWib,
    filters,
}: StockIndexProps) {
    const { flash } = usePage<SharedData>().props;
    const [tab, setTab] = useState(activeTab || 'barang-masuk');

    // Quick Barang Masuk state (Layar 11 left card)
    const [quickSearch, setQuickSearch] = useState('');
    const [selectedProduct, setSelectedProduct] = useState<StockProduct | null>(products[0] ?? null);
    const [scanModalOpen, setScanModalOpen] = useState(false);
    const [scanError, setScanError] = useState<string | null>(null);
    const [packCount, setPackCount] = useState<number>(0);
    const [packPrice, setPackPrice] = useState<number>(0);

    const quickForm = useForm({
        supplier: '',
        receipt_date: todayWib,
        reference_note: suggestedNoteNo,
        qty: 1,
        buy_hpp_per_pcs: products[0]?.hpp ?? 0,
    });

    // Opname state (Layar 11 right card & Stock opname tab)
    const [rackFilter, setRackFilter] = useState(filters.rack || 'all');
    const [opnameDate, setOpnameDate] = useState(todayWib);
    const [opnameRows, setOpnameRows] = useState<
        Array<{ product_id: number; sku: string; name: string; location_code: string; system_qty: number; physical_qty: number; reason: string }>
    >(() =>
        opnameProducts.slice(0, 20).map((p) => ({
            product_id: p.id,
            sku: p.sku,
            name: p.name,
            location_code: p.location_code,
            system_qty: p.stock_physical,
            physical_qty: p.stock_physical,
            reason: '',
        })),
    );
    const [opnameSubmitting, setOpnameSubmitting] = useState(false);
    const [opnameError, setOpnameError] = useState<string | null>(null);

    useEffect(() => {
        setOpnameRows(
            opnameProducts.slice(0, 20).map((p) => ({
                product_id: p.id,
                sku: p.sku,
                name: p.name,
                location_code: p.location_code,
                system_qty: p.stock_physical,
                physical_qty: p.stock_physical,
                reason: '',
            })),
        );
    }, [opnameProducts]);

    // Kartu Stok filter state
    const [cardSearch, setCardSearch] = useState(filters.search || '');
    const [cardType, setCardType] = useState(filters.movement_type || 'all');

    const quickMatches = useMemo(() => {
        const q = quickSearch.trim().toLowerCase();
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
    }, [products, quickSearch]);

    const selectQuickProduct = (product: StockProduct) => {
        setSelectedProduct(product);
        quickForm.setData('buy_hpp_per_pcs', product.hpp);
        setQuickSearch('');
        setScanError(null);
    };

    const handleBarcodeDetected = (code: string) => {
        const normalized = code.trim().toLowerCase();
        const found = products.find(
            (p) =>
                (p.barcode && p.barcode.toLowerCase() === normalized) ||
                p.sku.toLowerCase() === normalized,
        );
        if (!found) {
            setScanError(`Barcode atau SKU "${code}" tidak ditemukan di katalog aktif.`);
            return;
        }
        selectQuickProduct(found);
    };

    const applyPackConversion = (qtyPerPack: number, totalPackPrice: number) => {
        setPackCount(qtyPerPack);
        setPackPrice(totalPackPrice);
        if (qtyPerPack > 0 && totalPackPrice >= 0) {
            quickForm.setData('buy_hpp_per_pcs', Math.round(totalPackPrice / qtyPerPack));
        }
    };

    const submitQuickReceipt = (e: FormEvent) => {
        e.preventDefault();
        if (!selectedProduct) {
            return;
        }

        router.post(
            '/gudang/stok/barang-masuk',
            {
                supplier: quickForm.data.supplier,
                receipt_date: quickForm.data.receipt_date,
                reference_note: quickForm.data.reference_note,
                items: [
                    {
                        product_id: selectedProduct.id,
                        qty: quickForm.data.qty,
                        buy_hpp_per_pcs: quickForm.data.buy_hpp_per_pcs,
                    },
                ],
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    quickForm.setData('qty', 1);
                },
            },
        );
    };

    const handleOpnameSubmit = () => {
        setOpnameError(null);
        const invalidDiff = opnameRows.find(
            (r) => r.physical_qty - r.system_qty !== 0 && r.reason.trim() === '',
        );
        if (invalidDiff) {
            setOpnameError(
                `Alasan wajib diisi untuk produk ${invalidDiff.sku} karena ada selisih stok.`,
            );
            return;
        }

        setOpnameSubmitting(true);
        router.post(
            '/gudang/stok/opname',
            {
                opname_date: opnameDate,
                items: opnameRows.map((r) => ({
                    product_id: r.product_id,
                    physical_qty: r.physical_qty,
                    reason: r.reason.trim() || null,
                })),
            },
            {
                preserveScroll: true,
                onFinish: () => setOpnameSubmitting(false),
                onError: (errors) => {
                    const first = Object.values(errors)[0];
                    if (typeof first === 'string') {
                        setOpnameError(first);
                    }
                },
            },
        );
    };

    const switchTab = (nextTab: string) => {
        setTab(nextTab);
        router.get(
            '/gudang/stok',
            { tab: nextTab },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const applyRackFilter = (nextRack: string) => {
        setRackFilter(nextRack);
        router.get(
            '/gudang/stok',
            { tab, rack: nextRack === 'all' ? '' : nextRack },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const applyCardFilter = (e: FormEvent) => {
        e.preventDefault();
        router.get(
            '/gudang/stok',
            {
                tab: 'kartu-stok',
                search: cardSearch,
                movement_type: cardType === 'all' ? '' : cardType,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const hppDiffers =
        selectedProduct !== null &&
        Math.round(Number(quickForm.data.buy_hpp_per_pcs)) !== Math.round(selectedProduct.hpp);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Stok Gudang" />

            <div className="space-y-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Stok</h1>
                        <p className="text-sm text-muted-foreground">
                            Barang masuk, stock opname, penyesuaian, pindah rak, dan kartu stok. Scan barcode
                            lewat kamera atau scanner.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {pendingHppCount > 0 && (
                            <Badge variant="outline" className="border-amber-400 bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                                {pendingHppCount} saran HPP menunggu Admin
                            </Badge>
                        )}
                        <Button variant="outline" size="sm" asChild>
                            <Link href="/gudang/stok/penyesuaian">Penyesuaian & Pindah Rak</Link>
                        </Button>
                        <Button size="sm" asChild>
                            <Link href="/gudang/stok/barang-masuk">
                                <FilePlus2 className="mr-1.5 h-4 w-4" />
                                Form Barang Masuk (Nota)
                            </Link>
                        </Button>
                    </div>
                </div>

                {flash?.success && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                        <AlertDescription>{flash.success}</AlertDescription>
                    </Alert>
                )}

                {flash?.error && <ErrorState pattern="validation" message={flash.error} />}

                {scanError && (
                    <ErrorState
                        pattern="scan_failed"
                        message={scanError}
                        onRetry={() => setScanError(null)}
                        retryLabel="Tutup"
                    />
                )}

                {/* Navigation Tabs */}
                <div className="flex gap-1 overflow-x-auto border-b">
                    {TABS.map((item) => (
                        <button
                            key={item.id}
                            type="button"
                            onClick={() => switchTab(item.id)}
                            className={cn(
                                'px-4 py-2.5 text-sm font-medium whitespace-nowrap border-b-2 transition-colors',
                                tab === item.id
                                    ? 'border-primary text-primary'
                                    : 'border-transparent text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {item.label}
                        </button>
                    ))}
                </div>

                {/* Tab 1: Barang masuk (Wireframe 11) */}
                {tab === 'barang-masuk' && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        {/* Left Card: Barang masuk baru */}
                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between pb-3">
                                <CardTitle className="text-base">Barang masuk baru</CardTitle>
                                <Link
                                    href="/gudang/stok/barang-masuk"
                                    className="text-xs font-medium text-primary hover:underline"
                                >
                                    Multi-item nota →
                                </Link>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submitQuickReceipt} className="space-y-4">
                                    <div className="relative space-y-1.5">
                                        <div className="flex gap-2">
                                            <div className="relative flex-1">
                                                <Search className="pointer-events-none absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
                                                <Input
                                                    value={quickSearch}
                                                    onChange={(e) => setQuickSearch(e.target.value)}
                                                    onKeyDown={(e) => {
                                                        if (e.key === 'Enter' && quickMatches.length > 0) {
                                                            e.preventDefault();
                                                            selectQuickProduct(quickMatches[0]);
                                                        }
                                                    }}
                                                    placeholder="Cari nama produk, SKU, atau barcode"
                                                    className="pl-8"
                                                />
                                            </div>
                                            <Button
                                                type="button"
                                                onClick={() => setScanModalOpen(true)}
                                            >
                                                <Camera className="mr-1.5 h-4 w-4" />
                                                Scan kamera HP
                                            </Button>
                                        </div>
                                        <p className="text-xs text-muted-foreground">
                                            Scanner USB/Bluetooth mengetik langsung di kolom ini. Kamera HP butuh HTTPS
                                            (Chrome Android, Safari iPhone).
                                        </p>

                                        {quickMatches.length > 0 && (
                                            <div className="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-md border bg-popover p-1 shadow-md">
                                                {quickMatches.map((item) => (
                                                    <button
                                                        key={item.id}
                                                        type="button"
                                                        onClick={() => selectQuickProduct(item)}
                                                        className="flex w-full items-center justify-between rounded-sm px-2.5 py-2 text-left text-sm hover:bg-accent"
                                                    >
                                                        <div>
                                                            <p className="font-medium">{item.name}</p>
                                                            <p className="text-xs text-muted-foreground">
                                                                {item.sku} · Rak {item.location_code}
                                                            </p>
                                                        </div>
                                                        <span className="text-xs text-muted-foreground">
                                                            HPP {formatRupiah(item.hpp)}
                                                        </span>
                                                    </button>
                                                ))}
                                            </div>
                                        )}
                                    </div>

                                    {selectedProduct ? (
                                        <div className="rounded-lg border bg-muted/40 px-3 py-2 text-sm">
                                            <span className="font-semibold">{selectedProduct.name}</span>{' '}
                                            <span className="text-muted-foreground">
                                                ({selectedProduct.sku}) · Fisik {selectedProduct.stock_physical} pcs · HPP aktif{' '}
                                                {formatRupiah(selectedProduct.hpp)}
                                            </span>
                                        </div>
                                    ) : (
                                        <EmptyState
                                            variant="default"
                                            title="Belum ada produk"
                                            description="Tambahkan produk terlebih dahulu di Katalog Produk."
                                            actionLabel="Buka Katalog"
                                            actionHref="/produk"
                                        />
                                    )}

                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="quick-qty">Jumlah (pcs)</Label>
                                            <Input
                                                id="quick-qty"
                                                type="number"
                                                min={1}
                                                value={quickForm.data.qty}
                                                onChange={(e) =>
                                                    quickForm.setData('qty', Math.max(1, Number(e.target.value)))
                                                }
                                                required
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="quick-hpp">HPP beli / pcs</Label>
                                            <Input
                                                id="quick-hpp"
                                                type="number"
                                                min={0}
                                                value={quickForm.data.buy_hpp_per_pcs}
                                                onChange={(e) =>
                                                    quickForm.setData('buy_hpp_per_pcs', Number(e.target.value))
                                                }
                                                required
                                            />
                                        </div>
                                    </div>

                                    <div className="grid gap-3 sm:grid-cols-3">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="quick-supplier">Supplier</Label>
                                            <Input
                                                id="quick-supplier"
                                                value={quickForm.data.supplier}
                                                onChange={(e) => quickForm.setData('supplier', e.target.value)}
                                                placeholder="CV Maju Jaya"
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="quick-date">Tanggal</Label>
                                            <Input
                                                id="quick-date"
                                                type="date"
                                                value={quickForm.data.receipt_date}
                                                onChange={(e) => quickForm.setData('receipt_date', e.target.value)}
                                                required
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="quick-note">No. nota</Label>
                                            <Input
                                                id="quick-note"
                                                value={quickForm.data.reference_note}
                                                onChange={(e) => quickForm.setData('reference_note', e.target.value)}
                                                required
                                            />
                                        </div>
                                    </div>

                                    {/* Kemasan helper (Layar 11 yellow box) */}
                                    <div className="rounded-lg border border-amber-200 bg-amber-50/70 p-3 text-xs text-amber-950 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200">
                                        <p className="mb-2 font-medium">
                                            Hitung cepat kemasan dus/lusin (opsional):
                                        </p>
                                        <div className="grid grid-cols-2 gap-2">
                                            <Input
                                                type="number"
                                                min={0}
                                                placeholder="Isi per kemasan (pcs)"
                                                value={packCount || ''}
                                                onChange={(e) =>
                                                    applyPackConversion(Number(e.target.value), packPrice)
                                                }
                                                className="h-8 bg-background text-xs"
                                            />
                                            <Input
                                                type="number"
                                                min={0}
                                                placeholder="Harga beli per kemasan"
                                                value={packPrice || ''}
                                                onChange={(e) =>
                                                    applyPackConversion(packCount, Number(e.target.value))
                                                }
                                                className="h-8 bg-background text-xs"
                                            />
                                        </div>
                                        {packCount > 0 && packPrice > 0 && (
                                            <p className="mt-1.5 font-medium">
                                                Kemasan dus: isi {packCount} pcs · harga beli {formatRupiah(packPrice)} = HPP{' '}
                                                {formatRupiah(Math.round(packPrice / packCount))}/pcs
                                            </p>
                                        )}
                                    </div>

                                    {hppDiffers && (
                                        <Alert className="border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                                            <AlertTriangle className="h-4 w-4 text-amber-600 dark:text-amber-400" />
                                            <AlertDescription className="text-xs">
                                                HPP beli berbeda dari HPP aktif: HPP produk hanya diubah admin. Harga
                                                beli ini akan dikirim sebagai saran HPP.
                                            </AlertDescription>
                                        </Alert>
                                    )}

                                    <Button
                                        type="submit"
                                        className="w-full"
                                        disabled={!selectedProduct || quickForm.processing}
                                    >
                                        {quickForm.processing ? 'Menyimpan...' : 'Simpan barang masuk'}
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        {/* Right Card: Stock opname cepat (Layar 11) */}
                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between pb-3">
                                <div className="flex items-center gap-2">
                                    <CardTitle className="text-base">Stock opname</CardTitle>
                                    <Badge variant="secondary">
                                        {rackFilter === 'all' ? 'Semua rak' : `Rak ${rackFilter}`}
                                    </Badge>
                                </div>
                                <Select value={rackFilter} onValueChange={applyRackFilter}>
                                    <SelectTrigger className="h-8 w-36 text-xs">
                                        <SelectValue placeholder="Filter rak" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua rak</SelectItem>
                                        {locations.map((loc) => (
                                            <SelectItem key={loc.id} value={loc.code}>
                                                {loc.code}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {opnameError && <ErrorState pattern="validation" message={opnameError} />}

                                {opnameRows.length === 0 ? (
                                    <EmptyState
                                        variant="filter"
                                        title="Tidak ada produk di rak ini"
                                        description="Pilih filter rak lain untuk memulai stock opname."
                                    />
                                ) : (
                                    <div className="max-h-96 overflow-y-auto">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b text-left text-xs text-muted-foreground">
                                                    <th className="py-2 pr-2 font-medium">Produk</th>
                                                    <th className="py-2 pr-2 text-right font-medium">Sistem</th>
                                                    <th className="py-2 pr-2 font-medium">Fisik</th>
                                                    <th className="py-2 pr-2 text-center font-medium">Selisih</th>
                                                    <th className="py-2 font-medium">Alasan</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {opnameRows.map((row, idx) => {
                                                    const diff = row.physical_qty - row.system_qty;
                                                    return (
                                                        <tr
                                                            key={row.product_id}
                                                            className={cn(
                                                                diff !== 0 && 'bg-destructive/10',
                                                            )}
                                                        >
                                                            <td className="py-2 pr-2">
                                                                <p className="font-medium leading-tight">{row.name}</p>
                                                                <p className="text-xs text-muted-foreground">{row.sku}</p>
                                                            </td>
                                                            <td className="py-2 pr-2 text-right font-medium">
                                                                {row.system_qty}
                                                            </td>
                                                            <td className="py-2 pr-2">
                                                                <Input
                                                                    type="number"
                                                                    min={0}
                                                                    value={row.physical_qty}
                                                                    onChange={(e) => {
                                                                        const next = [...opnameRows];
                                                                        next[idx] = {
                                                                            ...next[idx],
                                                                            physical_qty: Math.max(
                                                                                0,
                                                                                Number(e.target.value),
                                                                            ),
                                                                        };
                                                                        setOpnameRows(next);
                                                                    }}
                                                                    className="h-8 w-16 text-center"
                                                                />
                                                            </td>
                                                            <td className="py-2 pr-2 text-center">
                                                                <span
                                                                    className={cn(
                                                                        'inline-flex min-w-7 items-center justify-center rounded-full px-2 py-0.5 text-xs font-semibold',
                                                                        diff === 0
                                                                            ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300'
                                                                            : 'text-destructive',
                                                                    )}
                                                                >
                                                                    {diff > 0 ? `+${diff}` : diff}
                                                                </span>
                                                            </td>
                                                            <td className="py-2">
                                                                {diff !== 0 ? (
                                                                    <Input
                                                                        value={row.reason}
                                                                        onChange={(e) => {
                                                                            const next = [...opnameRows];
                                                                            next[idx] = {
                                                                                ...next[idx],
                                                                                reason: e.target.value,
                                                                            };
                                                                            setOpnameRows(next);
                                                                        }}
                                                                        placeholder="Wajib isi alasan"
                                                                        className="h-8 text-xs"
                                                                    />
                                                                ) : (
                                                                    <span className="text-xs text-muted-foreground">
                                                                        -
                                                                    </span>
                                                                )}
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                )}

                                <p className="text-xs text-muted-foreground">
                                    Selisih wajib beralasan · semua mutasi masuk kartu stok dan audit log.
                                </p>

                                <Button
                                    type="button"
                                    onClick={handleOpnameSubmit}
                                    disabled={opnameRows.length === 0 || opnameSubmitting}
                                >
                                    <ClipboardCheck className="mr-1.5 h-4 w-4" />
                                    {opnameSubmitting ? 'Menyimpan...' : 'Selesaikan opname'}
                                </Button>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Tab 2: Stock opname */}
                {tab === 'stock-opname' && (
                    <div className="space-y-6">
                        <Card>
                            <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <CardTitle className="text-base">Sesi Stock Opname</CardTitle>
                                    <p className="text-xs text-muted-foreground">
                                        Bandingkan stok sistem dan stok fisik per rak. Selisih wajib disertai alasan.
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Input
                                        type="date"
                                        value={opnameDate}
                                        onChange={(e) => setOpnameDate(e.target.value)}
                                        className="h-9 w-40"
                                    />
                                    <Select value={rackFilter} onValueChange={applyRackFilter}>
                                        <SelectTrigger className="h-9 w-40">
                                            <SelectValue placeholder="Filter rak" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">Semua rak</SelectItem>
                                            {locations.map((loc) => (
                                                <SelectItem key={loc.id} value={loc.code}>
                                                    {loc.code}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {opnameError && <ErrorState pattern="validation" message={opnameError} />}
                                {opnameRows.length === 0 ? (
                                    <EmptyState
                                        variant="filter"
                                        title="Tidak ada produk di rak ini"
                                        description="Pilih filter rak lain untuk melanjutkan stock opname."
                                    />
                                ) : (
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b text-left text-xs text-muted-foreground">
                                                    <th className="py-2 pr-4 font-medium">Produk</th>
                                                    <th className="py-2 pr-4 font-medium">Rak</th>
                                                    <th className="py-2 pr-4 text-right font-medium">Sistem</th>
                                                    <th className="py-2 pr-4 font-medium">Fisik</th>
                                                    <th className="py-2 pr-4 text-center font-medium">Selisih</th>
                                                    <th className="py-2 font-medium">Alasan (wajib jika selisih)</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {opnameRows.map((row, idx) => {
                                                    const diff = row.physical_qty - row.system_qty;
                                                    return (
                                                        <tr
                                                            key={row.product_id}
                                                            className={cn(diff !== 0 && 'bg-destructive/10')}
                                                        >
                                                            <td className="py-2.5 pr-4">
                                                                <p className="font-medium">{row.name}</p>
                                                                <p className="text-xs text-muted-foreground">{row.sku}</p>
                                                            </td>
                                                            <td className="py-2.5 pr-4 text-xs text-muted-foreground">
                                                                {row.location_code}
                                                            </td>
                                                            <td className="py-2.5 pr-4 text-right font-medium">
                                                                {row.system_qty}
                                                            </td>
                                                            <td className="py-2.5 pr-4">
                                                                <Input
                                                                    type="number"
                                                                    min={0}
                                                                    value={row.physical_qty}
                                                                    onChange={(e) => {
                                                                        const next = [...opnameRows];
                                                                        next[idx] = {
                                                                            ...next[idx],
                                                                            physical_qty: Math.max(
                                                                                0,
                                                                                Number(e.target.value),
                                                                            ),
                                                                        };
                                                                        setOpnameRows(next);
                                                                    }}
                                                                    className="h-8 w-20 text-center"
                                                                />
                                                            </td>
                                                            <td className="py-2.5 pr-4 text-center font-semibold">
                                                                <span
                                                                    className={cn(
                                                                        diff === 0
                                                                            ? 'text-emerald-600'
                                                                            : 'text-destructive',
                                                                    )}
                                                                >
                                                                    {diff > 0 ? `+${diff}` : diff}
                                                                </span>
                                                            </td>
                                                            <td className="py-2.5">
                                                                <Input
                                                                    value={row.reason}
                                                                    disabled={diff === 0}
                                                                    onChange={(e) => {
                                                                        const next = [...opnameRows];
                                                                        next[idx] = {
                                                                            ...next[idx],
                                                                            reason: e.target.value,
                                                                        };
                                                                        setOpnameRows(next);
                                                                    }}
                                                                    placeholder={
                                                                        diff !== 0
                                                                            ? 'Alasan selisih wajib diisi'
                                                                            : 'Sesuai sistem'
                                                                    }
                                                                    className="h-8 text-xs"
                                                                />
                                                            </td>
                                                        </tr>
                                                    );
                                                })}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                                <Button
                                    type="button"
                                    onClick={handleOpnameSubmit}
                                    disabled={opnameRows.length === 0 || opnameSubmitting}
                                >
                                    <ClipboardCheck className="mr-1.5 h-4 w-4" />
                                    {opnameSubmitting ? 'Menyimpan...' : 'Selesaikan opname'}
                                </Button>
                            </CardContent>
                        </Card>

                        {recentOpnames.length > 0 && (
                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="text-base">Riwayat Stock Opname Terbaru</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b text-left text-xs text-muted-foreground">
                                                    <th className="py-2 pr-4 font-medium">Tanggal</th>
                                                    <th className="py-2 pr-4 font-medium">Produk</th>
                                                    <th className="py-2 pr-4 text-right font-medium">Sistem</th>
                                                    <th className="py-2 pr-4 text-right font-medium">Fisik</th>
                                                    <th className="py-2 pr-4 text-right font-medium">Selisih</th>
                                                    <th className="py-2 font-medium">Petugas · Alasan</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {recentOpnames.map((item) => (
                                                    <tr key={item.id}>
                                                        <td className="py-2 pr-4 text-xs text-muted-foreground">
                                                            {item.opname_date}
                                                        </td>
                                                        <td className="py-2 pr-4">
                                                            <span className="font-medium">{item.product_name}</span>{' '}
                                                            <span className="text-xs text-muted-foreground">
                                                                · {item.sku}
                                                            </span>
                                                        </td>
                                                        <td className="py-2 pr-4 text-right">{item.system_qty}</td>
                                                        <td className="py-2 pr-4 text-right">{item.physical_qty}</td>
                                                        <td
                                                            className={cn(
                                                                'py-2 pr-4 text-right font-semibold',
                                                                item.diff_qty !== 0
                                                                    ? 'text-destructive'
                                                                    : 'text-emerald-600',
                                                            )}
                                                        >
                                                            {item.diff_qty > 0
                                                                ? `+${item.diff_qty}`
                                                                : item.diff_qty}
                                                        </td>
                                                        <td className="py-2 text-xs text-muted-foreground">
                                                            {item.user_name}
                                                            {item.reason ? ` · ${item.reason}` : ''}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </CardContent>
                            </Card>
                        )}
                    </div>
                )}

                {/* Tab 3 & 4: Penyesuaian & Pindah Rak (Wireframe 33) */}
                {(tab === 'penyesuaian' || tab === 'pindah-rak') && (
                    <AdjustmentPanel
                        products={products}
                        locations={locations}
                        recentMovements={recentMovements}
                        focusSection="both"
                    />
                )}

                {/* Tab 5: Kartu stok */}
                {tab === 'kartu-stok' && (
                    <Card>
                        <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <CardTitle className="text-base">Kartu Stok</CardTitle>
                                <p className="text-xs text-muted-foreground">
                                    Catatan seluruh mutasi stok (WIB). Total {movements.total} mutasi.
                                </p>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <form onSubmit={applyCardFilter} className="flex flex-wrap items-center gap-2">
                                    <Input
                                        value={cardSearch}
                                        onChange={(e) => setCardSearch(e.target.value)}
                                        placeholder="Cari produk, SKU, atau catatan..."
                                        className="h-9 w-56"
                                    />
                                    <Select value={cardType} onValueChange={setCardType}>
                                        <SelectTrigger className="h-9 w-40">
                                            <SelectValue placeholder="Semua jenis" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">Semua jenis</SelectItem>
                                            <SelectItem value="in">Barang masuk</SelectItem>
                                            <SelectItem value="adjustment">Penyesuaian</SelectItem>
                                            <SelectItem value="rack_move">Pindah rak</SelectItem>
                                            <SelectItem value="reserved">Dipesan</SelectItem>
                                            <SelectItem value="out">Keluar</SelectItem>
                                            <SelectItem value="released">Batal pesan</SelectItem>
                                            <SelectItem value="return_in">Retur masuk</SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <Button type="submit" size="sm" variant="secondary">
                                        Filter
                                    </Button>
                                </form>
                                <Button variant="outline" size="sm" asChild>
                                    <a
                                        href={`/gudang/stok/kartu-stok/ekspor?search=${encodeURIComponent(cardSearch)}&movement_type=${cardType === 'all' ? '' : cardType}`}
                                    >
                                        <Download className="mr-1.5 h-4 w-4" />
                                        Ekspor CSV
                                    </a>
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            {movements.data.length === 0 ? (
                                <EmptyState
                                    variant={cardSearch || cardType !== 'all' ? 'filter' : 'default'}
                                    title="Tidak ada mutasi stok"
                                    description="Belum ada mutasi stok yang cocok dengan pencarian atau filter Anda."
                                    actionLabel="Reset filter"
                                    onAction={() => {
                                        setCardSearch('');
                                        setCardType('all');
                                        router.get('/gudang/stok', { tab: 'kartu-stok' });
                                    }}
                                />
                            ) : (
                                <div className="space-y-4">
                                    <div className="overflow-x-auto">
                                        <table className="w-full text-sm">
                                            <thead>
                                                <tr className="border-b text-left text-xs text-muted-foreground">
                                                    <th className="py-2 pr-4 font-medium">Waktu (WIB)</th>
                                                    <th className="py-2 pr-4 font-medium">Jenis</th>
                                                    <th className="py-2 pr-4 font-medium">Produk</th>
                                                    <th className="py-2 pr-4 text-right font-medium">Qty</th>
                                                    <th className="py-2 pr-4 text-right font-medium">Saldo fisik</th>
                                                    <th className="py-2 pr-4 text-right font-medium">Dipesan</th>
                                                    <th className="py-2 font-medium">Oleh · alasan</th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {movements.data.map((m) => (
                                                    <tr key={m.id} className="hover:bg-muted/40">
                                                        <td className="py-2.5 pr-4 text-xs whitespace-nowrap text-muted-foreground">
                                                            {m.created_at_wib}
                                                        </td>
                                                        <td className="py-2.5 pr-4 whitespace-nowrap">
                                                            <Badge variant="secondary" className="font-normal">
                                                                {m.type_label}
                                                            </Badge>
                                                        </td>
                                                        <td className="py-2.5 pr-4">
                                                            <span className="font-medium">{m.product_name}</span>{' '}
                                                            <span className="text-xs text-muted-foreground">
                                                                · {m.sku}
                                                            </span>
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
                                                        <td className="py-2.5 pr-4 text-right text-muted-foreground">
                                                            {m.balance_reserved_after}
                                                        </td>
                                                        <td className="py-2.5 text-xs text-muted-foreground">
                                                            {m.user_name} · {m.reason}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>

                                    {movements.last_page > 1 && (
                                        <div className="flex flex-wrap items-center justify-between gap-2 pt-2">
                                            <p className="text-xs text-muted-foreground">
                                                Halaman {movements.current_page} dari {movements.last_page}
                                            </p>
                                            <div className="flex flex-wrap gap-1">
                                                {movements.links.map((link, i) => (
                                                    <Button
                                                        key={i}
                                                        size="sm"
                                                        variant={link.active ? 'default' : 'outline'}
                                                        disabled={!link.url}
                                                        onClick={() => link.url && router.visit(link.url)}
                                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                                    />
                                                ))}
                                            </div>
                                        </div>
                                    )}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>

            <BarcodeScanModal
                open={scanModalOpen}
                onOpenChange={setScanModalOpen}
                onDetected={handleBarcodeDetected}
            />
        </AppLayout>
    );
}
