import { BarcodeScanModal } from '@/components/barcode-scan-modal';
import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { formatRupiah } from '@/utils/format';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Camera, CheckCircle2, Printer, Search, Trash2 } from 'lucide-react';
import { type FormEvent, useMemo, useState } from 'react';
import { type StockProduct } from './types';

interface GoodsReceiptProps {
    products: StockProduct[];
    pendingHppCount: number;
    suggestedNoteNo: string;
    todayWib: string;
}

interface ReceiptItemRow {
    product: StockProduct;
    qty: number;
    buy_hpp_per_pcs: number;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Stok', href: '/gudang/stok' },
    { title: 'Barang Masuk', href: '/gudang/stok/barang-masuk' },
];

export default function GoodsReceipt({
    products,
    suggestedNoteNo,
    todayWib,
}: GoodsReceiptProps) {
    const { flash } = usePage<SharedData & { flash?: { received_product_ids?: number[] } }>().props;
    const [searchQuery, setSearchQuery] = useState('');
    const [scanOpen, setScanOpen] = useState(false);
    const [scanError, setScanError] = useState<string | null>(null);
    const [rows, setRows] = useState<ReceiptItemRow[]>([]);

    const form = useForm<{
        supplier: string;
        receipt_date: string;
        reference_note: string;
        items: Array<{ product_id: number; qty: number; buy_hpp_per_pcs: number }>;
    }>({
        supplier: '',
        receipt_date: todayWib,
        reference_note: suggestedNoteNo,
        items: [],
    });

    const matches = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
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
            .slice(0, 10);
    }, [products, searchQuery]);

    const addProductRow = (product: StockProduct) => {
        setScanError(null);
        setSearchQuery('');
        setRows((prev) => {
            const existingIdx = prev.findIndex((r) => r.product.id === product.id);
            if (existingIdx >= 0) {
                const next = [...prev];
                next[existingIdx] = {
                    ...next[existingIdx],
                    qty: next[existingIdx].qty + 1,
                };
                return next;
            }
            return [
                ...prev,
                {
                    product,
                    qty: 1,
                    buy_hpp_per_pcs: product.hpp,
                },
            ];
        });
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
        addProductRow(found);
    };

    const updateRowQty = (idx: number, qty: number) => {
        setRows((prev) => {
            const next = [...prev];
            next[idx] = { ...next[idx], qty };
            return next;
        });
    };

    const updateRowHpp = (idx: number, buyHpp: number) => {
        setRows((prev) => {
            const next = [...prev];
            next[idx] = { ...next[idx], buy_hpp_per_pcs: buyHpp };
            return next;
        });
    };

    const removeRow = (idx: number) => {
        setRows((prev) => prev.filter((_, i) => i !== idx));
    };

    const validRows = rows.filter((r) => r.qty > 0);
    const hasInvalidQty = rows.some((r) => r.qty <= 0);
    const totalQty = validRows.reduce((acc, r) => acc + r.qty, 0);
    const totalValue = validRows.reduce((acc, r) => acc + r.qty * r.buy_hpp_per_pcs, 0);
    const hppSuggestionSkus = validRows
        .filter((r) => Math.round(r.buy_hpp_per_pcs) !== Math.round(r.product.hpp))
        .map((r) => r.product.sku);

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        if (validRows.length === 0 || hasInvalidQty) {
            return;
        }
        form.transform((data) => ({
            ...data,
            items: validRows.map((r) => ({
                product_id: r.product.id,
                qty: r.qty,
                buy_hpp_per_pcs: r.buy_hpp_per_pcs,
            })),
        }));
        form.post('/gudang/stok/barang-masuk', {
            preserveScroll: true,
            onSuccess: () => {
                setRows([]);
            },
        });
    };

    const formErrors = Object.values(form.errors);
    const printIds = rows.map((r) => r.product.id).join(',');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Barang Masuk" />

            <form onSubmit={handleSubmit} className="space-y-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight">Barang Masuk</h1>
                    <p className="text-sm text-muted-foreground">
                        Catat penerimaan dari supplier · menambah stok dan mengusulkan HPP baru (admin yang
                        menerapkan)
                    </p>
                </div>

                {flash?.success && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                        <AlertDescription>{flash.success}</AlertDescription>
                    </Alert>
                )}

                {formErrors.length > 0 && <ErrorState pattern="validation" message={formErrors[0]} />}

                {scanError && (
                    <ErrorState
                        pattern="scan_failed"
                        message={scanError}
                        onRetry={() => setScanError(null)}
                        retryLabel="Tutup"
                    />
                )}

                {/* Top Header Fields (Layar 37) */}
                <Card>
                    <CardContent className="grid gap-4 pt-6 sm:grid-cols-4">
                        <div className="space-y-1.5 sm:col-span-2">
                            <Label htmlFor="gr-supplier">Supplier</Label>
                            <Input
                                id="gr-supplier"
                                value={form.data.supplier}
                                onChange={(e) => form.setData('supplier', e.target.value)}
                                placeholder="Contoh: CV Maju Parts"
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="gr-date">Tanggal</Label>
                            <Input
                                id="gr-date"
                                type="date"
                                value={form.data.receipt_date}
                                onChange={(e) => form.setData('receipt_date', e.target.value)}
                                required
                            />
                        </div>
                        <div className="space-y-1.5">
                            <Label htmlFor="gr-note">No. nota</Label>
                            <Input
                                id="gr-note"
                                value={form.data.reference_note}
                                onChange={(e) => form.setData('reference_note', e.target.value)}
                                required
                            />
                        </div>
                    </CardContent>
                </Card>

                {/* Product Search & Scan Bar */}
                <div className="relative">
                    <div className="flex gap-2">
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
                            <Input
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter' && matches.length > 0) {
                                        e.preventDefault();
                                        addProductRow(matches[0]);
                                    }
                                }}
                                placeholder="Cari nama, SKU, atau barcode"
                                className="pl-9"
                            />
                        </div>
                        <Button type="button" variant="outline" onClick={() => setScanOpen(true)}>
                            <Camera className="mr-1.5 h-4 w-4" />
                            Scan kamera HP
                        </Button>
                    </div>

                    {matches.length > 0 && (
                        <div className="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-md border bg-popover p-1 shadow-md">
                            {matches.map((item) => (
                                <button
                                    key={item.id}
                                    type="button"
                                    onClick={() => addProductRow(item)}
                                    className="flex w-full items-center justify-between rounded-sm px-3 py-2 text-left text-sm hover:bg-accent"
                                >
                                    <div>
                                        <p className="font-medium">{item.name}</p>
                                        <p className="text-xs text-muted-foreground">
                                            {item.sku} · Rak {item.location_code} · Stok fisik {item.stock_physical}
                                        </p>
                                    </div>
                                    <span className="text-xs font-medium">HPP {formatRupiah(item.hpp)}</span>
                                </button>
                            ))}
                        </div>
                    )}
                </div>

                {/* Multi-Item Table (Layar 37) */}
                <Card>
                    <CardContent className="pt-6">
                        {rows.length === 0 ? (
                            <EmptyState
                                variant="default"
                                title="Belum ada barang di nota ini"
                                description="Cari nama, SKU, atau scan barcode di atas untuk menambahkan baris barang masuk."
                            />
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b text-left text-xs text-muted-foreground">
                                            <th className="py-2 pr-4 font-medium">Produk (SKU)</th>
                                            <th className="py-2 pr-4 font-medium">Qty masuk</th>
                                            <th className="py-2 pr-4 font-medium">Harga beli / pcs (saran HPP)</th>
                                            <th className="py-2 pr-4 text-right font-medium">HPP aktif</th>
                                            <th className="py-2 pr-4 font-medium">Rak</th>
                                            <th className="py-2 pr-4 text-right font-medium">Stok setelah</th>
                                            <th className="py-2 text-right font-medium">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {rows.map((row, idx) => {
                                            const isInvalid = row.qty <= 0;
                                            const isSuggestion =
                                                !isInvalid &&
                                                Math.round(row.buy_hpp_per_pcs) !== Math.round(row.product.hpp);

                                            return (
                                                <tr
                                                    key={row.product.id}
                                                    className={cn(
                                                        isInvalid && 'bg-destructive/10',
                                                        isSuggestion && 'bg-amber-50/70 dark:bg-amber-950/25',
                                                    )}
                                                >
                                                    <td className="py-2.5 pr-4">
                                                        <span className="font-medium">{row.product.name}</span>{' '}
                                                        <span className="text-xs text-muted-foreground">
                                                            ({row.product.sku})
                                                        </span>
                                                    </td>
                                                    <td className="py-2.5 pr-4">
                                                        <Input
                                                            type="number"
                                                            min={0}
                                                            value={row.qty}
                                                            onChange={(e) =>
                                                                updateRowQty(idx, Number(e.target.value))
                                                            }
                                                            className="h-8 w-24"
                                                        />
                                                    </td>
                                                    <td className="py-2.5 pr-4">
                                                        <div className="flex items-center gap-2">
                                                            <Input
                                                                type="number"
                                                                min={0}
                                                                value={row.buy_hpp_per_pcs}
                                                                onChange={(e) =>
                                                                    updateRowHpp(idx, Number(e.target.value))
                                                                }
                                                                className="h-8 w-32"
                                                            />
                                                            {isSuggestion && (
                                                                <Badge
                                                                    variant="outline"
                                                                    className="border-amber-400 bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200"
                                                                >
                                                                    Saran
                                                                </Badge>
                                                            )}
                                                        </div>
                                                    </td>
                                                    <td className="py-2.5 pr-4 text-right text-muted-foreground">
                                                        {formatRupiah(row.product.hpp)}
                                                    </td>
                                                    <td className="py-2.5 pr-4 text-xs text-muted-foreground">
                                                        {row.product.location_code}
                                                    </td>
                                                    <td className="py-2.5 pr-4 text-right font-medium">
                                                        {isInvalid ? (
                                                            <span className="text-xs font-semibold text-destructive">
                                                                Qty wajib lebih dari 0
                                                            </span>
                                                        ) : (
                                                            row.product.stock_physical + row.qty
                                                        )}
                                                    </td>
                                                    <td className="py-2.5 text-right">
                                                        <Button
                                                            type="button"
                                                            variant="ghost"
                                                            size="icon"
                                                            onClick={() => removeRow(idx)}
                                                            title="Hapus baris"
                                                        >
                                                            <Trash2 className="h-4 w-4 text-muted-foreground hover:text-destructive" />
                                                        </Button>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Bottom Policy & Summary Row (Layar 37) */}
                <div className="grid gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardContent className="space-y-2 pt-6">
                            <p className="text-sm font-semibold">Kebijakan HPP: harga terakhir (diputuskan)</p>
                            <div className="flex flex-wrap items-center gap-4 text-xs text-muted-foreground">
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-3.5 w-3.5 rounded-full border border-muted-foreground/50" />
                                    Rata-rata tertimbang
                                </span>
                                <span className="inline-flex items-center gap-1.5 font-medium text-foreground">
                                    <span className="flex h-3.5 w-3.5 items-center justify-center rounded-full border-2 border-primary">
                                        <span className="h-1.5 w-1.5 rounded-full bg-primary" />
                                    </span>
                                    Harga terakhir
                                </span>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Barang masuk hanya menyimpan harga beli sebagai <strong>saran HPP</strong>. HPP aktif
                                tidak berubah sampai Admin menekan Terapkan di Ubah Produk. Order lama tidak
                                terpengaruh (snapshot).
                                {hppSuggestionSkus.length > 0 && (
                                    <span className="ml-1 font-medium text-foreground">
                                        {hppSuggestionSkus.length} saran HPP ({hppSuggestionSkus.join(', ')}) masuk
                                        antrean Admin.
                                    </span>
                                )}
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="space-y-1 pt-6">
                            <p className="text-sm font-semibold">Ringkasan nota</p>
                            <p className="text-sm text-muted-foreground">
                                {validRows.length} baris valid · {totalQty.toLocaleString('id-ID')} pcs
                            </p>
                            <p className="text-base font-semibold">
                                Nilai pembelian {formatRupiah(totalValue)}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Footer Action Bar */}
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="submit"
                            disabled={validRows.length === 0 || hasInvalidQty || form.processing}
                        >
                            {form.processing ? 'Menyimpan...' : 'Simpan barang masuk'}
                        </Button>
                        <Button variant="outline" type="button" asChild>
                            <Link
                                href={
                                    printIds
                                        ? `/produk/cetak-label?ids=${encodeURIComponent(printIds)}`
                                        : '/produk/cetak-label'
                                }
                            >
                                <Printer className="mr-1.5 h-4 w-4" />
                                Cetak label barcode baru
                            </Link>
                        </Button>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Kartu stok memakai jenis &quot;Barang masuk&quot;
                    </p>
                </div>
            </form>

            <BarcodeScanModal
                open={scanOpen}
                onOpenChange={setScanOpen}
                onDetected={handleBarcodeDetected}
            />
        </AppLayout>
    );
}
