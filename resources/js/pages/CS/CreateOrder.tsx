import { EmptyState } from '@/components/empty-state';
import { ErrorState } from '@/components/error-state';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { ScanAddProductModal } from '@/pages/CS/components/ScanAddProductModal';
import {
    type CourierOption,
    type LookupProduct,
    type OrderCartItem,
    type StoreWithFees,
} from '@/pages/CS/types';
import { formatPercent, formatRupiah } from '@/utils/format';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Package, ScanLine, Search, Trash2 } from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useState } from 'react';

interface CreateOrderProps {
    stores: StoreWithFees[];
    couriers: CourierOption[];
    is_admin?: boolean;
}

export default function CreateOrder({ stores, couriers, is_admin = false }: CreateOrderProps) {
    const { props } = usePage<{ flash?: { success?: string; error?: string } }>();
    const flashSuccess = props.flash?.success;
    const flashError = props.flash?.error;

    const defaultStoreId = stores.length > 0 ? stores[0].id : 0;
    const defaultCourierId = couriers.length > 0 ? couriers[0].id : 0;

    const [selectedStoreId, setSelectedStoreId] = useState<number>(defaultStoreId);
    const [items, setItems] = useState<OrderCartItem[]>([]);
    const [searchQuery, setSearchQuery] = useState('');
    const [searchResults, setSearchResults] = useState<LookupProduct[]>([]);
    const [searching, setSearching] = useState(false);
    const [scanModalOpen, setScanModalOpen] = useState(false);
    const [duplicateOrder, setDuplicateOrder] = useState<{
        id: number;
        no_pesanan: string;
        tanggal: string;
        status_pesanan: string;
    } | null>(null);

    const { data, setData, post, processing, errors, reset } = useForm<{
        store_id: number;
        no_pesanan: string;
        nama_penerima: string;
        courier_id: number;
        no_resi: string;
        catatan: string;
        cs_warning_reason: string;
        admin_override: boolean;
        override_reason: string;
        items: Array<{ product_id: number; qty: number; harga_jual_per_pcs: number }>;
    }>({
        store_id: defaultStoreId,
        no_pesanan: '',
        nama_penerima: '',
        courier_id: defaultCourierId,
        no_resi: '',
        catatan: '',
        cs_warning_reason: '',
        admin_override: false,
        override_reason: '',
        items: [],
    });

    const activeStore = useMemo(
        () => stores.find((s) => s.id === selectedStoreId) ?? stores[0] ?? null,
        [stores, selectedStoreId],
    );

    useEffect(() => {
        setData('store_id', selectedStoreId);
    }, [selectedStoreId]);

    useEffect(() => {
        setData(
            'items',
            items.map((item) => ({
                product_id: item.product_id,
                qty: item.qty,
                harga_jual_per_pcs: item.harga_jual_per_pcs,
            })),
        );
    }, [items]);

    // Debounced check for duplicate order number
    useEffect(() => {
        const orderNo = data.no_pesanan.trim();
        if (!selectedStoreId || orderNo === '') {
            setDuplicateOrder(null);
            return;
        }
        const timer = setTimeout(async () => {
            try {
                const params = new URLSearchParams({
                    store_id: String(selectedStoreId),
                    no_pesanan: orderNo,
                });
                const res = await fetch(`/order/cek-nomor?${params.toString()}`, {
                    headers: { Accept: 'application/json' },
                });
                const json = await res.json();
                setDuplicateOrder(json.exists ? json.order : null);
            } catch {
                // ignore network error during background check
            }
        }, 350);
        return () => clearTimeout(timer);
    }, [selectedStoreId, data.no_pesanan]);

    // Debounced inline product search
    useEffect(() => {
        const term = searchQuery.trim();
        if (term.length < 2) {
            setSearchResults([]);
            return;
        }
        const timer = setTimeout(async () => {
            setSearching(true);
            try {
                const params = new URLSearchParams({ q: term });
                if (selectedStoreId) {
                    params.set('store_id', String(selectedStoreId));
                }
                const res = await fetch(`/order/cari-produk?${params.toString()}`, {
                    headers: { Accept: 'application/json' },
                });
                const json = await res.json();
                setSearchResults(json.products ?? []);
            } catch {
                setSearchResults([]);
            } finally {
                setSearching(false);
            }
        }, 250);
        return () => clearTimeout(timer);
    }, [searchQuery, selectedStoreId]);

    const addProductToCart = (product: LookupProduct) => {
        if (product.stock_available <= 0) {
            return;
        }
        setItems((prev) => {
            const existingIdx = prev.findIndex((i) => i.product_id === product.id);
            if (existingIdx >= 0) {
                const next = [...prev];
                const current = next[existingIdx];
                if (current.qty < current.stock_available) {
                    next[existingIdx] = { ...current, qty: current.qty + 1 };
                }
                return next;
            }
            return [
                ...prev,
                {
                    product_id: product.id,
                    sku: product.sku,
                    name: product.name,
                    photo_path: product.photo_path,
                    location_code: product.location_code,
                    stock_available: product.stock_available,
                    hpp_snapshot: product.hpp,
                    qty: 1,
                    harga_jual_per_pcs: product.suggested_price,
                    suggested_price: product.suggested_price,
                    is_wholesale: product.is_wholesale,
                    default_min_qty: product.default_min_qty,
                },
            ];
        });
        setSearchQuery('');
        setSearchResults([]);
    };

    const updateItemQty = (productId: number, qty: number) => {
        setItems((prev) =>
            prev.map((item) => {
                if (item.product_id !== productId) {
                    return item;
                }
                const clamped = Math.max(1, Math.min(item.stock_available, Math.floor(qty || 1)));
                return { ...item, qty: clamped };
            }),
        );
    };

    const updateItemPrice = (productId: number, price: number) => {
        setItems((prev) =>
            prev.map((item) =>
                item.product_id === productId
                    ? { ...item, harga_jual_per_pcs: Math.max(0, price || 0) }
                    : item,
            ),
        );
    };

    const removeItem = (productId: number) => {
        setItems((prev) => prev.filter((item) => item.product_id !== productId));
    };

    // Live profit calculation matching ProfitCalculatorService
    const summary = useMemo(() => {
        const fee = activeStore?.fee_setting ?? {
            platform_fee_pct: 22.5,
            marketplace_fixed_fee: 1250,
            packing_fee: 600,
            ad_benchmark_pct: 11,
            return_benchmark_pct: 9,
            target_margin_pct: 13,
        };
        const threshold = activeStore?.thresholds.before_ad_sync ?? 33;

        const totalJual = items.reduce(
            (sum, item) => sum + item.harga_jual_per_pcs * item.qty,
            0,
        );
        const totalHpp = items.reduce((sum, item) => sum + item.hpp_snapshot * item.qty, 0);
        const platformFeeAmount = Math.round(totalJual * (fee.platform_fee_pct / 100));
        const fixedFee = items.length > 0 ? fee.marketplace_fixed_fee : 0;
        const packingFee = items.length > 0 ? fee.packing_fee : 0;
        const netProfit = totalJual - totalHpp - platformFeeAmount - fixedFee - packingFee;
        const marginPct = totalJual > 0 ? (netProfit / totalJual) * 100 : 0;

        let warningType: 'none' | 'low_margin' | 'negative_profit' = 'none';
        if (items.length > 0) {
            if (netProfit < 0) {
                warningType = 'negative_profit';
            } else if (marginPct < threshold) {
                warningType = 'low_margin';
            }
        }

        return {
            totalJual,
            totalHpp,
            platformFeePct: fee.platform_fee_pct,
            platformFeeAmount,
            fixedFee,
            packingFee,
            netProfit,
            marginPct,
            threshold,
            warningType,
        };
    }, [items, activeStore]);

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        post('/order', {
            preserveScroll: true,
            onSuccess: () => {
                setItems([]);
                setDuplicateOrder(null);
                reset('no_pesanan', 'nama_penerima', 'no_resi', 'catatan', 'cs_warning_reason');
            },
        });
    };

    const handleReset = () => {
        setItems([]);
        setDuplicateOrder(null);
        reset('no_pesanan', 'nama_penerima', 'no_resi', 'catatan', 'cs_warning_reason');
    };

    if (stores.length === 0) {
        return (
            <AppLayout>
                <Head title="Buat Order" />
                <div className="p-6">
                    <EmptyState
                        variant="orders"
                        title="Belum ada toko yang ditugaskan"
                        description="Anda belum memiliki toko aktif untuk membuat order. Hubungi Admin untuk menugaskan toko."
                    />
                </div>
            </AppLayout>
        );
    }

    const isApiActive = activeStore?.sync_mode === 'api_active';
    const isApiLockedForUser = isApiActive && (!is_admin || !data.admin_override);

    const canSubmit =
        !processing &&
        !isApiLockedForUser &&
        (!isApiActive || !is_admin || data.override_reason.trim() !== '') &&
        items.length > 0 &&
        duplicateOrder === null &&
        (summary.warningType !== 'negative_profit' || data.cs_warning_reason.trim() !== '');

    return (
        <AppLayout>
            <Head title="Buat Order" />

            <div className="space-y-5 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Buat Order</h1>
                    <p className="text-sm text-muted-foreground">
                        Satu input untuk gudang, stok, dan laba. Nomor pesanan yang sudah ada akan
                        ditolak.
                    </p>
                </div>

                {flashSuccess && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-900">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                        <AlertTitle>Berhasil</AlertTitle>
                        <AlertDescription>{flashSuccess}</AlertDescription>
                    </Alert>
                )}

                {isApiActive && (
                    <Alert className="border-amber-300 bg-amber-50 text-amber-900">
                        <AlertTriangle className="h-4 w-4 text-amber-600" />
                        <AlertTitle>Mode API Aktif — Input Manual Dikunci</AlertTitle>
                        <AlertDescription className="space-y-2 text-xs">
                            <p>
                                Toko <strong>{activeStore?.name}</strong> menerima order otomatis
                                dari Webhook/API. Input manual CS dinonaktifkan untuk mencegah
                                duplikasi.
                            </p>
                            {is_admin && (
                                <div className="space-y-2 rounded border border-amber-300/70 bg-white/70 p-2.5">
                                    <label className="flex cursor-pointer items-center gap-2 font-medium">
                                        <input
                                            type="checkbox"
                                            checked={data.admin_override}
                                            onChange={(e) =>
                                                setData('admin_override', e.target.checked)
                                            }
                                        />
                                        Override Admin (Darurat)
                                    </label>
                                    {data.admin_override && (
                                        <Input
                                            value={data.override_reason}
                                            onChange={(e) =>
                                                setData('override_reason', e.target.value)
                                            }
                                            placeholder="Alasan wajib override Admin (dicatat ke Audit Log)..."
                                            className="bg-white text-foreground"
                                            required
                                        />
                                    )}
                                </div>
                            )}
                        </AlertDescription>
                    </Alert>
                )}

                {(flashError || Object.keys(errors).length > 0) && (
                    <ErrorState
                        pattern="validation"
                        title="Order belum dapat disimpan"
                        message={
                            flashError ??
                            Object.values(errors)[0] ??
                            'Periksa kembali isian formulir.'
                        }
                    />
                )}

                <form
                    onSubmit={handleSubmit}
                    className="grid gap-6 lg:grid-cols-[1fr_360px] lg:items-start"
                >
                    <div className="space-y-5">
                        {/* 1. Pesanan */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">1 · Pesanan</CardTitle>
                            </CardHeader>
                            <CardContent className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="store_id">Toko (milik Anda)</Label>
                                    <Select
                                        value={String(selectedStoreId)}
                                        onValueChange={(val) => setSelectedStoreId(Number(val))}
                                    >
                                        <SelectTrigger id="store_id">
                                            <SelectValue placeholder="Pilih toko" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {stores.map((store) => (
                                                <SelectItem key={store.id} value={String(store.id)}>
                                                    {store.name} ·{' '}
                                                    {store.platform === 'tiktok_shop'
                                                        ? 'TikTok Shop'
                                                        : store.platform === 'shopee'
                                                          ? 'Shopee'
                                                          : store.platform}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="no_pesanan">No. pesanan marketplace *</Label>
                                    <Input
                                        id="no_pesanan"
                                        value={data.no_pesanan}
                                        onChange={(e) => setData('no_pesanan', e.target.value)}
                                        placeholder="Contoh: 2412160001"
                                        required
                                    />
                                    {duplicateOrder && (
                                        <p className="text-xs font-medium text-red-600">
                                            No. pesanan {duplicateOrder.no_pesanan} sudah ada di
                                            toko ini.{' '}
                                            <Link
                                                href={`/order/${duplicateOrder.id}/edit`}
                                                className="underline"
                                            >
                                                Lihat / Edit order lama
                                            </Link>
                                        </p>
                                    )}
                                    {errors.no_pesanan && (
                                        <p className="text-xs text-red-600">{errors.no_pesanan}</p>
                                    )}
                                </div>
                            </CardContent>
                        </Card>

                        {/* 2. Item */}
                        <Card>
                            <CardHeader className="pb-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <CardTitle className="text-base">2 · Item</CardTitle>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => setScanModalOpen(true)}
                                    >
                                        <ScanLine className="mr-1.5 h-4 w-4" />
                                        Scan / Tambah barang
                                    </Button>
                                </div>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="relative">
                                    <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
                                    <Input
                                        value={searchQuery}
                                        onChange={(e) => setSearchQuery(e.target.value)}
                                        placeholder="Cari nama / SKU atau scan barcode"
                                        className="pl-9"
                                    />

                                    {(searching || searchResults.length > 0) && (
                                        <div className="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-md border bg-popover shadow-md">
                                            {searching ? (
                                                <div className="p-3 text-xs text-muted-foreground">
                                                    Mencari produk...
                                                </div>
                                            ) : (
                                                searchResults.map((prod) => {
                                                    const outOfStock = prod.stock_available <= 0;
                                                    return (
                                                        <button
                                                            key={prod.id}
                                                            type="button"
                                                            disabled={outOfStock}
                                                            onClick={() => addProductToCart(prod)}
                                                            className="flex w-full items-center justify-between border-b px-3 py-2 text-left text-sm last:border-b-0 hover:bg-accent disabled:cursor-not-allowed disabled:bg-red-50/70 disabled:text-red-700"
                                                        >
                                                            <div>
                                                                <div className="font-medium">
                                                                    {prod.name}{' '}
                                                                    <span className="text-xs text-muted-foreground">
                                                                        · {prod.sku}
                                                                    </span>
                                                                </div>
                                                                <div className="text-xs text-muted-foreground">
                                                                    Rak {prod.location_code} · HPP{' '}
                                                                    {formatRupiah(prod.hpp)} · Stok{' '}
                                                                    {prod.stock_available}
                                                                </div>
                                                            </div>
                                                            <div className="text-right text-xs font-medium">
                                                                {outOfStock ? (
                                                                    <span className="text-red-600">
                                                                        Habis
                                                                    </span>
                                                                ) : (
                                                                    <span>
                                                                        Saran{' '}
                                                                        {formatRupiah(
                                                                            prod.suggested_price,
                                                                        )}
                                                                    </span>
                                                                )}
                                                            </div>
                                                        </button>
                                                    );
                                                })
                                            )}
                                        </div>
                                    )}
                                </div>

                                {items.length === 0 ? (
                                    <EmptyState
                                        variant="warehouse"
                                        icon={Package}
                                        className="py-8"
                                        title="Belum ada produk di order ini"
                                        description="Cari nama/SKU di atas atau gunakan tombol Scan / Tambah barang."
                                        actionLabel="Buka Scan Barang"
                                        onAction={() => setScanModalOpen(true)}
                                    />
                                ) : (
                                    <div className="overflow-x-auto rounded-md border">
                                        <table className="w-full text-sm">
                                            <thead className="bg-muted/50 text-left text-xs font-medium text-muted-foreground">
                                                <tr>
                                                    <th className="px-3 py-2">Produk</th>
                                                    <th className="px-3 py-2">Rak</th>
                                                    <th className="px-3 py-2 text-right">Stok</th>
                                                    <th className="px-3 py-2 text-center">Qty</th>
                                                    <th className="px-3 py-2">Harga jual/pcs</th>
                                                    <th className="px-3 py-2 text-right">Saran</th>
                                                    <th className="px-2 py-2" />
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {items.map((item) => (
                                                    <tr key={item.product_id}>
                                                        <td className="px-3 py-2">
                                                            <div className="font-medium">
                                                                {item.name}{' '}
                                                                <span className="text-xs text-muted-foreground">
                                                                    · {item.sku}
                                                                </span>
                                                            </div>
                                                            <div className="text-xs text-muted-foreground">
                                                                HPP {formatRupiah(item.hpp_snapshot)}
                                                                {item.is_wholesale &&
                                                                    item.default_min_qty &&
                                                                    item.qty <
                                                                        item.default_min_qty && (
                                                                        <span className="ml-2 text-amber-600">
                                                                            (Grosir min{' '}
                                                                            {item.default_min_qty}{' '}
                                                                            pcs)
                                                                        </span>
                                                                    )}
                                                            </div>
                                                        </td>
                                                        <td className="px-3 py-2 font-mono text-xs">
                                                            {item.location_code}
                                                        </td>
                                                        <td className="px-3 py-2 text-right font-mono">
                                                            {item.stock_available}
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            <Input
                                                                type="number"
                                                                min={1}
                                                                max={item.stock_available}
                                                                value={item.qty}
                                                                onChange={(e) =>
                                                                    updateItemQty(
                                                                        item.product_id,
                                                                        Number(e.target.value),
                                                                    )
                                                                }
                                                                className="h-8 w-16 text-center"
                                                            />
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            <Input
                                                                type="number"
                                                                min={1}
                                                                value={item.harga_jual_per_pcs}
                                                                onChange={(e) =>
                                                                    updateItemPrice(
                                                                        item.product_id,
                                                                        Number(e.target.value),
                                                                    )
                                                                }
                                                                className="h-8 w-28"
                                                            />
                                                        </td>
                                                        <td className="px-3 py-2 text-right whitespace-nowrap">
                                                            <span className="mr-1.5 text-xs text-muted-foreground">
                                                                {formatRupiah(item.suggested_price)}
                                                            </span>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="secondary"
                                                                className="h-6 px-2 text-xs"
                                                                onClick={() =>
                                                                    updateItemPrice(
                                                                        item.product_id,
                                                                        item.suggested_price,
                                                                    )
                                                                }
                                                            >
                                                                Pakai
                                                            </Button>
                                                        </td>
                                                        <td className="px-2 py-2 text-right">
                                                            <Button
                                                                type="button"
                                                                size="icon"
                                                                variant="ghost"
                                                                className="h-7 w-7 text-muted-foreground hover:text-red-600"
                                                                onClick={() =>
                                                                    removeItem(item.product_id)
                                                                }
                                                            >
                                                                <Trash2 className="h-4 w-4" />
                                                            </Button>
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        {/* 3. Pengiriman */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">3 · Pengiriman</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid gap-4 sm:grid-cols-3">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="nama_penerima">Nama penerima *</Label>
                                        <Input
                                            id="nama_penerima"
                                            value={data.nama_penerima}
                                            onChange={(e) =>
                                                setData('nama_penerima', e.target.value)
                                            }
                                            placeholder="Nama pembeli"
                                            required
                                        />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="courier_id">Kurir *</Label>
                                        <Select
                                            value={String(data.courier_id)}
                                            onValueChange={(val) =>
                                                setData('courier_id', Number(val))
                                            }
                                        >
                                            <SelectTrigger id="courier_id">
                                                <SelectValue placeholder="Pilih kurir" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {couriers.map((courier) => (
                                                    <SelectItem
                                                        key={courier.id}
                                                        value={String(courier.id)}
                                                    >
                                                        {courier.official_name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="no_resi">No. resi (opsional)</Label>
                                        <Input
                                            id="no_resi"
                                            value={data.no_resi}
                                            onChange={(e) => setData('no_resi', e.target.value)}
                                            placeholder="Kosongkan jika belum ada"
                                        />
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <div className="flex items-center justify-between">
                                        <Label htmlFor="catatan">Catatan</Label>
                                        <span className="text-xs text-muted-foreground">
                                            {data.catatan.length}/200
                                        </span>
                                    </div>
                                    <Input
                                        id="catatan"
                                        maxLength={200}
                                        value={data.catatan}
                                        onChange={(e) => setData('catatan', e.target.value)}
                                        placeholder="maks 200 karakter"
                                    />
                                </div>
                            </CardContent>
                        </Card>

                        <div className="flex flex-wrap items-center gap-3">
                            <Button type="submit" disabled={!canSubmit}>
                                {processing ? 'Menyimpan...' : 'Simpan order'}
                            </Button>
                            <Button type="button" variant="outline" onClick={handleReset}>
                                Batal
                            </Button>
                            <span className="text-xs text-muted-foreground">
                                Status awal: Menunggu Packing · Sedang Diproses
                            </span>
                        </div>
                    </div>

                    {/* Right Panel: Ringkasan laba (live) */}
                    <div className="space-y-4 lg:sticky lg:top-6">
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Ringkasan laba (live)</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2.5 text-sm">
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">Total jual</span>
                                    <span className="font-semibold">
                                        {formatRupiah(summary.totalJual)}
                                    </span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">HPP (snapshot)</span>
                                    <span className="text-red-600">
                                        {summary.totalHpp > 0
                                            ? `-${formatRupiah(summary.totalHpp)}`
                                            : 'Rp0'}
                                    </span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">
                                        Potongan platform{' '}
                                        {formatPercent(summary.platformFeePct, 1)}
                                    </span>
                                    <span className="text-red-600">
                                        {summary.platformFeeAmount > 0
                                            ? `-${formatRupiah(summary.platformFeeAmount)}`
                                            : 'Rp0'}
                                    </span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">
                                        Biaya tetap marketplace per pesanan
                                    </span>
                                    <span className="text-red-600">
                                        {summary.fixedFee > 0
                                            ? `-${formatRupiah(summary.fixedFee)}`
                                            : 'Rp0'}
                                    </span>
                                </div>
                                <div className="flex justify-between">
                                    <span className="text-muted-foreground">
                                        Biaya packing per pesanan
                                    </span>
                                    <span className="text-red-600">
                                        {summary.packingFee > 0
                                            ? `-${formatRupiah(summary.packingFee)}`
                                            : 'Rp0'}
                                    </span>
                                </div>
                                <div className="flex items-start justify-between gap-2">
                                    <span className="text-muted-foreground">
                                        Potongan biaya iklan
                                    </span>
                                    <span className="text-right text-xs text-muted-foreground">
                                        Rp0 (menunggu input data iklan)
                                    </span>
                                </div>

                                <div className="border-t pt-2.5">
                                    <div className="flex items-center justify-between font-bold">
                                        <span>Laba sebelum iklan</span>
                                        <span
                                            className={
                                                summary.netProfit < 0
                                                    ? 'text-red-600'
                                                    : 'text-foreground'
                                            }
                                        >
                                            {formatRupiah(summary.netProfit)}
                                        </span>
                                    </div>
                                    <div className="mt-2 flex items-center justify-between">
                                        <span className="text-muted-foreground">
                                            Persentase margin
                                        </span>
                                        <Badge
                                            variant="secondary"
                                            className={
                                                summary.warningType === 'negative_profit'
                                                    ? 'bg-red-100 text-red-800'
                                                    : summary.warningType === 'low_margin'
                                                      ? 'bg-amber-100 text-amber-800'
                                                      : 'bg-emerald-100 text-emerald-800'
                                            }
                                        >
                                            {formatPercent(summary.marginPct, 1)} · sebelum iklan
                                        </Badge>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {summary.warningType === 'low_margin' && (
                            <Alert className="border-amber-300 bg-amber-50 text-amber-900">
                                <AlertTriangle className="h-4 w-4 text-amber-600" />
                                <AlertTitle>Peringatan margin rendah</AlertTitle>
                                <AlertDescription className="text-xs">
                                    Margin di bawah ambang ({formatPercent(summary.threshold, 0)}{' '}
                                    sebelum spend iklan diinput) tetapi positif. Order tetap bisa
                                    disimpan.
                                </AlertDescription>
                            </Alert>
                        )}

                        {summary.warningType === 'negative_profit' && (
                            <Alert
                                variant="destructive"
                                className="border-red-300 bg-red-50 text-red-900"
                            >
                                <AlertTriangle className="h-4 w-4 text-red-600" />
                                <AlertTitle>Laba negatif</AlertTitle>
                                <AlertDescription className="mt-2 space-y-2 text-xs">
                                    <p>Alasan wajib diisi sebelum order dapat disimpan:</p>
                                    <Input
                                        value={data.cs_warning_reason}
                                        onChange={(e) =>
                                            setData('cs_warning_reason', e.target.value)
                                        }
                                        placeholder="Alasan..."
                                        className="border-red-300 bg-white text-foreground"
                                        required
                                    />
                                    {errors.cs_warning_reason && (
                                        <p className="text-red-700">{errors.cs_warning_reason}</p>
                                    )}
                                </AlertDescription>
                            </Alert>
                        )}
                    </div>
                </form>
            </div>

            <ScanAddProductModal
                open={scanModalOpen}
                onOpenChange={setScanModalOpen}
                storeId={selectedStoreId || null}
                onAddProduct={addProductToCart}
            />
        </AppLayout>
    );
}
