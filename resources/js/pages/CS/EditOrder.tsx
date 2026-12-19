import { ErrorState } from '@/components/error-state';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
} from '@/pages/CS/types';
import { type BreadcrumbItem } from '@/types';
import { formatDateWIB, formatPercent, formatRupiah } from '@/utils/format';
import { Head, useForm, usePage } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, ScanLine, Search } from 'lucide-react';
import { type FormEvent, useEffect, useMemo, useState } from 'react';

interface EditOrderItemProp {
    product_id: number;
    sku: string;
    name: string;
    location_code: string;
    stock_available: number;
    qty: number;
    original_qty: number;
    harga_jual_per_pcs: number;
    hpp_snapshot: number;
    is_existing: boolean;
    suggested_price: number;
}

interface StatusLogProp {
    id: number;
    track: string;
    old_status: string | null;
    new_status: string;
    reason: string | null;
    user_name: string;
    created_at: string;
}

interface EditOrderProps {
    order: {
        id: number;
        store_id: number;
        store_name: string;
        store_platform: string;
        no_pesanan: string;
        tanggal: string;
        nama_penerima: string;
        courier_id: number;
        no_resi: string;
        catatan: string;
        status_gudang: string;
        status_pesanan: string;
        total_jual: number;
        total_hpp: number;
        platform_fee_pct_snapshot: number;
        platform_fee_amount: number;
        marketplace_fixed_fee_snapshot: number;
        packing_fee_snapshot: number;
        ad_cost_allocated: number;
        is_ad_synced: boolean;
        net_profit: number;
        margin_pct: number;
        warning_type: string;
        cs_warning_reason: string;
        threshold_pct: number;
        items: EditOrderItemProp[];
        status_logs: StatusLogProp[];
    };
    couriers: CourierOption[];
}

export default function EditOrder({ order, couriers }: EditOrderProps) {
    const { props } = usePage<{ flash?: { success?: string; error?: string } }>();
    const flashSuccess = props.flash?.success;
    const flashError = props.flash?.error;

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Penjualan', href: '/penjualan' },
        { title: `Edit Order ${order.no_pesanan}`, href: `/order/${order.id}/edit` },
    ];

    const [items, setItems] = useState<Array<OrderCartItem & { original_qty?: number }>>(
        order.items.map((item) => ({
            product_id: item.product_id,
            sku: item.sku,
            name: item.name,
            photo_path: null,
            location_code: item.location_code,
            stock_available: item.stock_available,
            hpp_snapshot: item.hpp_snapshot,
            qty: item.qty,
            original_qty: item.original_qty,
            harga_jual_per_pcs: item.harga_jual_per_pcs,
            suggested_price: item.suggested_price,
            is_existing: true,
        })),
    );

    const [searchQuery, setSearchQuery] = useState('');
    const [searchResults, setSearchResults] = useState<LookupProduct[]>([]);
    const [scanModalOpen, setScanModalOpen] = useState(false);

    const { data, setData, put, processing, errors } = useForm<{
        nama_penerima: string;
        courier_id: number;
        no_resi: string;
        catatan: string;
        edit_reason: string;
        cs_warning_reason: string;
        items: Array<{ product_id: number; qty: number; harga_jual_per_pcs: number }>;
    }>({
        nama_penerima: order.nama_penerima,
        courier_id: order.courier_id,
        no_resi: order.no_resi,
        catatan: order.catatan,
        edit_reason: '',
        cs_warning_reason: order.cs_warning_reason,
        items: order.items.map((i) => ({
            product_id: i.product_id,
            qty: i.qty,
            harga_jual_per_pcs: i.harga_jual_per_pcs,
        })),
    });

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

    useEffect(() => {
        const term = searchQuery.trim();
        if (term.length < 2) {
            setSearchResults([]);
            return;
        }
        const timer = setTimeout(async () => {
            try {
                const params = new URLSearchParams({
                    q: term,
                    store_id: String(order.store_id),
                });
                const res = await fetch(`/order/cari-produk?${params.toString()}`, {
                    headers: { Accept: 'application/json' },
                });
                const json = await res.json();
                setSearchResults(json.products ?? []);
            } catch {
                setSearchResults([]);
            }
        }, 250);
        return () => clearTimeout(timer);
    }, [searchQuery, order.store_id]);

    const addProduct = (product: LookupProduct) => {
        if (product.stock_available <= 0) {
            return;
        }
        setItems((prev) => {
            const idx = prev.findIndex((i) => i.product_id === product.id);
            if (idx >= 0) {
                const next = [...prev];
                const current = next[idx];
                if (current.qty < current.stock_available) {
                    next[idx] = { ...current, qty: current.qty + 1 };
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
                    // New item uses active product HPP
                    hpp_snapshot: product.hpp,
                    qty: 1,
                    harga_jual_per_pcs: product.suggested_price,
                    suggested_price: product.suggested_price,
                    is_existing: false,
                },
            ];
        });
        setSearchQuery('');
        setSearchResults([]);
    };

    const updateQty = (productId: number, qty: number) => {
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

    const updatePrice = (productId: number, price: number) => {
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

    const afterSummary = useMemo(() => {
        const totalJual = items.reduce(
            (sum, item) => sum + item.harga_jual_per_pcs * item.qty,
            0,
        );
        const totalHpp = items.reduce((sum, item) => sum + item.hpp_snapshot * item.qty, 0);
        const platformFeeAmount = Math.round(totalJual * (order.platform_fee_pct_snapshot / 100));
        const netProfit =
            totalJual -
            totalHpp -
            platformFeeAmount -
            order.marketplace_fixed_fee_snapshot -
            order.packing_fee_snapshot -
            order.ad_cost_allocated;
        const marginPct = totalJual > 0 ? (netProfit / totalJual) * 100 : 0;

        let warningType: 'none' | 'low_margin' | 'negative_profit' = 'none';
        if (netProfit < 0) {
            warningType = 'negative_profit';
        } else if (marginPct < order.threshold_pct) {
            warningType = 'low_margin';
        }

        return {
            totalJual,
            totalHpp,
            platformFeeAmount,
            netProfit,
            marginPct,
            warningType,
        };
    }, [items, order]);

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        put(`/order/${order.id}`, {
            preserveScroll: true,
        });
    };

    const canSubmit =
        !processing &&
        items.length > 0 &&
        data.edit_reason.trim() !== '' &&
        (afterSummary.warningType !== 'negative_profit' || data.cs_warning_reason.trim() !== '');

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit Order ${order.no_pesanan}`} />

            <div className="space-y-5 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">
                        Edit Order {order.no_pesanan}
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Toko {order.store_name} · status Menunggu Packing · edit masih diizinkan
                    </p>
                </div>

                {flashSuccess && (
                    <Alert className="border-emerald-300 bg-emerald-50 text-emerald-900">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                        <AlertTitle>Perubahan tersimpan</AlertTitle>
                        <AlertDescription>{flashSuccess}</AlertDescription>
                    </Alert>
                )}

                {(flashError || Object.keys(errors).length > 0) && (
                    <ErrorState
                        pattern="validation"
                        title="Perubahan belum dapat disimpan"
                        message={
                            flashError ??
                            Object.values(errors)[0] ??
                            'Periksa kembali isian formulir.'
                        }
                    />
                )}

                <Alert className="border-amber-300 bg-amber-50 text-amber-900">
                    <AlertTriangle className="h-4 w-4 text-amber-600" />
                    <AlertTitle>
                        Edit terkunci saat status berubah menjadi Proses Packing.
                    </AlertTitle>
                    <AlertDescription className="text-xs">
                        Setelah itu perubahan hanya lewat Admin (layar 29). Jika order sudah di
                        antrean gudang, gudang menerima pembaruan Rincian Barang.
                    </AlertDescription>
                </Alert>

                <form
                    onSubmit={handleSubmit}
                    className="grid gap-6 lg:grid-cols-[1fr_380px] lg:items-start"
                >
                    <div className="space-y-5">
                        {/* Barang */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Barang</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="overflow-x-auto rounded-md border">
                                    <table className="w-full text-sm">
                                        <thead className="bg-muted/50 text-left text-xs font-medium text-muted-foreground">
                                            <tr>
                                                <th className="px-3 py-2">Produk (SKU)</th>
                                                <th className="px-3 py-2">Harga</th>
                                                <th className="px-3 py-2 text-center">Qty</th>
                                                <th className="px-3 py-2 text-right">Subtotal</th>
                                                <th className="px-3 py-2 text-right">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {items.map((item) => {
                                                const qtyChanged =
                                                    item.original_qty !== undefined &&
                                                    item.original_qty !== item.qty;
                                                return (
                                                    <tr
                                                        key={item.product_id}
                                                        className={qtyChanged ? 'bg-blue-50/60' : ''}
                                                    >
                                                        <td className="px-3 py-2">
                                                            <div className="font-medium">
                                                                {item.name} ({item.sku})
                                                            </div>
                                                            <div className="text-xs text-muted-foreground">
                                                                HPP{' '}
                                                                {item.is_existing
                                                                    ? 'snapshot'
                                                                    : 'aktif'}
                                                                :{' '}
                                                                {formatRupiah(item.hpp_snapshot)} ·
                                                                Maks stok: {item.stock_available}
                                                            </div>
                                                        </td>
                                                        <td className="px-3 py-2">
                                                            <Input
                                                                type="number"
                                                                min={1}
                                                                value={item.harga_jual_per_pcs}
                                                                onChange={(e) =>
                                                                    updatePrice(
                                                                        item.product_id,
                                                                        Number(e.target.value),
                                                                    )
                                                                }
                                                                className="h-8 w-28"
                                                            />
                                                        </td>
                                                        <td className="px-3 py-2 text-center">
                                                            <div className="inline-flex items-center gap-1.5">
                                                                {qtyChanged && (
                                                                    <span className="text-xs text-muted-foreground">
                                                                        {item.original_qty} →
                                                                    </span>
                                                                )}
                                                                <Input
                                                                    type="number"
                                                                    min={1}
                                                                    max={item.stock_available}
                                                                    value={item.qty}
                                                                    onChange={(e) =>
                                                                        updateQty(
                                                                            item.product_id,
                                                                            Number(e.target.value),
                                                                        )
                                                                    }
                                                                    className="h-8 w-16 text-center"
                                                                />
                                                            </div>
                                                        </td>
                                                        <td className="px-3 py-2 text-right font-medium">
                                                            {formatRupiah(
                                                                item.harga_jual_per_pcs * item.qty,
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2 text-right">
                                                            <Button
                                                                type="button"
                                                                variant="ghost"
                                                                size="sm"
                                                                className="h-7 text-xs text-red-600 hover:text-red-700"
                                                                onClick={() =>
                                                                    removeItem(item.product_id)
                                                                }
                                                            >
                                                                Hapus
                                                            </Button>
                                                        </td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>

                                <div className="flex flex-col gap-2 sm:flex-row">
                                    <div className="relative flex-1">
                                        <Search className="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
                                        <Input
                                            value={searchQuery}
                                            onChange={(e) => setSearchQuery(e.target.value)}
                                            placeholder="Cari nama, SKU, atau barcode (+ Scan kamera HP)"
                                            className="pl-9"
                                        />
                                        {searchResults.length > 0 && (
                                            <div className="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-md border bg-popover shadow-md">
                                                {searchResults.map((prod) => (
                                                    <button
                                                        key={prod.id}
                                                        type="button"
                                                        disabled={prod.stock_available <= 0}
                                                        onClick={() => addProduct(prod)}
                                                        className="flex w-full items-center justify-between border-b px-3 py-2 text-left text-sm last:border-b-0 hover:bg-accent disabled:opacity-50"
                                                    >
                                                        <span>
                                                            {prod.name} ({prod.sku}) · Stok{' '}
                                                            {prod.stock_available}
                                                        </span>
                                                        <span className="text-xs text-muted-foreground">
                                                            {formatRupiah(prod.suggested_price)}
                                                        </span>
                                                    </button>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setScanModalOpen(true)}
                                    >
                                        <ScanLine className="mr-1.5 h-4 w-4" />
                                        Tambah barang
                                    </Button>
                                </div>

                                <p className="text-xs text-muted-foreground">
                                    Aturan HPP: item lama tetap memakai HPP snapshot lama (qty atau
                                    harga diubah pun tidak dihitung ulang). Item baru yang
                                    ditambahkan memakai HPP aktif saat ini.
                                </p>
                            </CardContent>
                        </Card>

                        {/* Penerima dan resi */}
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">Penerima dan resi</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid gap-4 sm:grid-cols-3">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="nama_penerima">Nama penerima</Label>
                                        <Input
                                            id="nama_penerima"
                                            value={data.nama_penerima}
                                            onChange={(e) =>
                                                setData('nama_penerima', e.target.value)
                                            }
                                            required
                                        />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="courier_id">Kurir</Label>
                                        <Select
                                            value={String(data.courier_id)}
                                            onValueChange={(val) =>
                                                setData('courier_id', Number(val))
                                            }
                                        >
                                            <SelectTrigger id="courier_id">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {couriers.map((c) => (
                                                    <SelectItem key={c.id} value={String(c.id)}>
                                                        {c.official_name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="no_resi">No. resi / marketplace</Label>
                                        <Input
                                            id="no_resi"
                                            value={data.no_resi}
                                            onChange={(e) => setData('no_resi', e.target.value)}
                                        />
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="catatan">Catatan</Label>
                                    <Input
                                        id="catatan"
                                        maxLength={200}
                                        value={data.catatan}
                                        onChange={(e) => setData('catatan', e.target.value)}
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="edit_reason">
                                        Alasan edit (wajib), tercatat di riwayat status *
                                    </Label>
                                    <Input
                                        id="edit_reason"
                                        value={data.edit_reason}
                                        onChange={(e) => setData('edit_reason', e.target.value)}
                                        placeholder="Contoh: Pembeli minta tambah 1 oli"
                                        required
                                    />
                                    {errors.edit_reason && (
                                        <p className="text-xs text-red-600">{errors.edit_reason}</p>
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    </div>

                    {/* Right Panel */}
                    <div className="space-y-4 lg:sticky lg:top-6">
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="text-base">
                                    Perbandingan laba (sebelum iklan)
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3 text-sm">
                                <div className="grid grid-cols-[1fr_auto_auto] gap-x-4 gap-y-2">
                                    <div />
                                    <div className="text-right text-xs font-medium text-muted-foreground">
                                        Sebelum
                                    </div>
                                    <div className="text-right text-xs font-semibold">Sesudah</div>

                                    <div className="text-muted-foreground">Total jual</div>
                                    <div className="text-right">
                                        {formatRupiah(order.total_jual)}
                                    </div>
                                    <div className="text-right font-semibold">
                                        {formatRupiah(afterSummary.totalJual)}
                                    </div>

                                    <div className="text-muted-foreground">
                                        HPP (item lama = snapshot)
                                    </div>
                                    <div className="text-right">
                                        -{formatRupiah(order.total_hpp)}
                                    </div>
                                    <div className="text-right font-semibold">
                                        -{formatRupiah(afterSummary.totalHpp)}
                                    </div>

                                    <div className="text-muted-foreground">
                                        Potongan platform{' '}
                                        {formatPercent(order.platform_fee_pct_snapshot, 1)}
                                    </div>
                                    <div className="text-right">
                                        -{formatRupiah(order.platform_fee_amount)}
                                    </div>
                                    <div className="text-right font-semibold">
                                        -{formatRupiah(afterSummary.platformFeeAmount)}
                                    </div>

                                    <div className="text-muted-foreground">
                                        Biaya tetap marketplace per pesanan
                                    </div>
                                    <div className="text-right">
                                        -{formatRupiah(order.marketplace_fixed_fee_snapshot)}
                                    </div>
                                    <div className="text-right font-semibold">
                                        -{formatRupiah(order.marketplace_fixed_fee_snapshot)}
                                    </div>

                                    <div className="text-muted-foreground">
                                        Biaya packing per pesanan
                                    </div>
                                    <div className="text-right">
                                        -{formatRupiah(order.packing_fee_snapshot)}
                                    </div>
                                    <div className="text-right font-semibold">
                                        -{formatRupiah(order.packing_fee_snapshot)}
                                    </div>

                                    <div className="border-t pt-2 font-bold">Laba sebelum iklan</div>
                                    <div className="border-t pt-2 text-right">
                                        {formatRupiah(order.net_profit)}
                                    </div>
                                    <div
                                        className={`border-t pt-2 text-right font-bold ${
                                            afterSummary.netProfit < 0 ? 'text-red-600' : ''
                                        }`}
                                    >
                                        {formatRupiah(afterSummary.netProfit)}
                                    </div>

                                    <div className="text-muted-foreground">Persentase margin</div>
                                    <div className="text-right">
                                        {formatPercent(order.margin_pct, 1)}
                                    </div>
                                    <div className="text-right font-semibold">
                                        {formatPercent(afterSummary.marginPct, 1)}
                                    </div>
                                </div>

                                <p className="text-xs text-muted-foreground">
                                    Potongan biaya iklan Rp0 sampai spend iklan pada tanggal order
                                    diinput, lalu proporsional omzet harian toko (tersinkron).
                                </p>
                            </CardContent>
                        </Card>

                        {afterSummary.warningType === 'low_margin' && (
                            <Alert className="border-amber-300 bg-amber-50 text-amber-900">
                                <AlertTriangle className="h-4 w-4 text-amber-600" />
                                <AlertTitle>Margin di bawah ambang</AlertTitle>
                                <AlertDescription className="text-xs">
                                    Margin di bawah {formatPercent(order.threshold_pct, 0)} tetapi
                                    positif. Perubahan tetap bisa disimpan.
                                </AlertDescription>
                            </Alert>
                        )}

                        {afterSummary.warningType === 'negative_profit' && (
                            <Alert
                                variant="destructive"
                                className="border-red-300 bg-red-50 text-red-900"
                            >
                                <AlertTriangle className="h-4 w-4 text-red-600" />
                                <AlertTitle>Laba negatif</AlertTitle>
                                <AlertDescription className="mt-2 space-y-2 text-xs">
                                    <p>Alasan laba negatif wajib diisi:</p>
                                    <Input
                                        value={data.cs_warning_reason}
                                        onChange={(e) =>
                                            setData('cs_warning_reason', e.target.value)
                                        }
                                        placeholder="Alasan..."
                                        className="border-red-300 bg-white text-foreground"
                                        required
                                    />
                                </AlertDescription>
                            </Alert>
                        )}

                        <Card>
                            <CardHeader className="pb-2">
                                <CardTitle className="text-sm">Riwayat status</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2 text-xs text-muted-foreground">
                                {order.status_logs.map((log) => (
                                    <div key={log.id} className="border-b pb-1.5 last:border-b-0">
                                        <span className="font-medium text-foreground">
                                            {formatDateWIB(log.created_at)}
                                        </span>{' '}
                                        · {log.new_status.replaceAll('_', ' ')} ({log.user_name})
                                        {log.reason && <div>Catatan: {log.reason}</div>}
                                    </div>
                                ))}
                            </CardContent>
                        </Card>

                        <div className="flex gap-2">
                            <Button type="submit" className="flex-1" disabled={!canSubmit}>
                                {processing ? 'Menyimpan...' : 'Simpan perubahan'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => window.history.back()}
                            >
                                Batal
                            </Button>
                        </div>
                    </div>
                </form>
            </div>

            <ScanAddProductModal
                open={scanModalOpen}
                onOpenChange={setScanModalOpen}
                storeId={order.store_id}
                onAddProduct={addProduct}
            />
        </AppLayout>
    );
}
